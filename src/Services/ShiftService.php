<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Verwaltet die teambezogenen Dienste dauerhaft in MySQL.
 *
 * Neue Dienste werden über employee_user_id einem aktiven Benutzerkonto desselben
 * Teams zugeordnet. Noch nicht verknüpfte Demo-Dienste können beim ersten Login
 * der Teamleitung automatisch und möglichst gleichmäßig auf aktive Konten verteilt werden.
 */
final class ShiftService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Ein bereits fertiger Monat wird bei einer nachträglichen Dienständerung
     * automatisch auf Bearbeitung zurückgesetzt und der Wechsel protokolliert.
     */
    private function resetFinishedMonthAfterChange(int $teamId, int $actorUserId, string $date): void
    {
        $month = substr($date, 0, 7);
        $reset = $this->database->prepare(
            "UPDATE monthly_plan_statuses
             SET status = 'bearbeitung', updated_by = :actor_id
             WHERE team_id = :team_id AND month_key = :month_key AND status = 'fertig'"
        );
        $reset->execute(['actor_id' => $actorUserId, 'team_id' => $teamId, 'month_key' => $month]);
        if ($reset->rowCount() !== 1) {
            return;
        }

        $actorQuery = $this->database->prepare(
            'SELECT display_name, email FROM users WHERE id = :id LIMIT 1'
        );
        $actorQuery->execute(['id' => $actorUserId]);
        $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
        $audit = $this->database->prepare(
            "INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                 object_type, object_id, metadata_json)
             VALUES
                (:team_id, :actor_id, :actor_name, :actor_email, 'month_plan.status_changed',
                 'month_plan', :month_key, :metadata)"
        );
        $audit->execute([
            'team_id' => $teamId,
            'actor_id' => $actorUserId,
            'actor_name' => $actor['display_name'] ?? 'Unbekannt',
            'actor_email' => $actor['email'] ?? '',
            'month_key' => $month,
            'metadata' => json_encode([
                'from' => 'fertig',
                'to' => 'bearbeitung',
                'reason' => 'shift_changed_after_completion',
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * Lädt alle Dienste eines Monats sowie den Vortag für über Mitternacht laufende Dienste.
     *
     * @param int $teamId Team-ID.
     * @param string $month Monat im Format YYYY-MM.
     * @return list<array<string, mixed>> Dienste für die Kalenderansicht.
     */
    public function listForMonth(int $teamId, string $month): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new RuntimeException('Der ausgewählte Monat ist ungültig.');
        }

        $firstDay = new DateTimeImmutable($month . '-01');
        $from = $firstDay->modify('-1 day')->format('Y-m-d');
        $until = $firstDay->modify('last day of this month')->format('Y-m-d');

        $statement = $this->database->prepare(
            "SELECT s.id, s.date_value, s.employee_id, s.employee_user_id, s.is_pool_open,
                    u.display_name AS employee_name,
                    CASE WHEN tm.calendar_color IS NULL OR UPPER(tm.calendar_color) = '#3971B9'
                         THEN CASE MOD(u.id, 8)
                         WHEN 0 THEN '#3971B9'
                         WHEN 1 THEN '#26856B'
                         WHEN 2 THEN '#9A6B18'
                         WHEN 3 THEN '#8055A3'
                         WHEN 4 THEN '#B65C32'
                         WHEN 5 THEN '#547A34'
                         WHEN 6 THEN '#A04468'
                         ELSE '#4D697D'
                     END
                         ELSE tm.calendar_color END AS employee_color,
                    s.start_time, s.end_time, s.type_code, s.type_name, s.note
             FROM shifts s
             LEFT JOIN users u ON u.id = s.employee_user_id
             LEFT JOIN team_memberships tm ON tm.user_id = s.employee_user_id AND tm.team_id = s.team_id
             WHERE s.team_id = :team_id
               AND s.date_value BETWEEN :from_date AND :until_date
             ORDER BY s.date_value, s.start_time, s.id"
        );
        $statement->execute([
            'team_id' => $teamId,
            'from_date' => $from,
            'until_date' => $until,
        ]);

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'date' => (string) $row['date_value'],
            'employeeId' => $row['employee_user_id'] !== null
                ? (string) $row['employee_user_id']
                : (string) $row['employee_id'],
            'isPoolOpen' => (bool) $row['is_pool_open'],
            'employeeName' => $row['employee_name'] !== null
                ? (string) $row['employee_name']
                : '',
            'employeeColor' => $row['employee_color'] !== null ? (string) $row['employee_color'] : '#3971B9',
            'start' => substr((string) $row['start_time'], 0, 5),
            'end' => substr((string) $row['end_time'], 0, 5),
            'typeCode' => (string) ($row['type_code'] ?? ''),
            'typeName' => in_array((string) ($row['type_code'] ?? ''), ['ND', 'ND-WE', 'N1', 'N2'], true)
                ? (in_array((string) $row['type_code'], ['ND', 'N1'], true) ? 'Nachtdienst' : 'Nachtdienst Wochenende')
                : (string) ($row['type_name'] ?? ''),
            // Alte Rotationshinweise zu Nachtdiensten werden in der Oberfläche nicht mehr ausgegeben.
            'note' => in_array((string) ($row['type_code'] ?? ''), ['ND', 'ND-WE', 'N1', 'N2'], true)
                ? '' : (string) ($row['note'] ?? ''),
        ], $statement->fetchAll());
    }

    /**
     * Prüft Eingaben und speichert einen Dienst inklusive Audit-Ereignis.
     *
     * @param int $teamId Team-ID.
     * @param int $actorUserId ID der angemeldeten Teamleitung.
     * @param array<string, mixed> $input JSON-Eingaben.
     * @return array<string, mixed> Der neu gespeicherte Dienst.
     */
    public function create(int $teamId, int $actorUserId, array $input): array
    {
        $date = is_string($input['date'] ?? null) ? $input['date'] : '';
        $employeeUserId = filter_var($input['employeeId'] ?? null, FILTER_VALIDATE_INT);
        $employeeId = is_int($employeeUserId) && $employeeUserId > 0
            ? 'user-' . $employeeUserId
            : '';
        $start = is_string($input['start'] ?? null) ? $input['start'] : '';
        $end = is_string($input['end'] ?? null) ? $input['end'] : '';
        $typeCode = is_string($input['typeCode'] ?? null) ? trim($input['typeCode']) : '';
        $typeName = is_string($input['typeName'] ?? null) ? trim($input['typeName']) : '';
        $note = is_string($input['note'] ?? null) ? trim($input['note']) : '';

        $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
            throw new RuntimeException('Bitte ein gültiges Dienst-Datum angeben.');
        }
        if ($employeeId === '' || strlen($employeeId) > 40 || !is_int($employeeUserId) || $employeeUserId < 1) {
            throw new RuntimeException('Bitte einen gültigen Mitarbeiter auswählen.');
        }

        // Ein Dienst darf nur einem aktiven Mitglied desselben Teams zugeordnet werden.
        $memberCheck = $this->database->prepare(
            'SELECT 1
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             WHERE tm.team_id = :team_id
               AND tm.user_id = :user_id
               AND tm.is_active = 1
               AND u.is_active = 1
             LIMIT 1'
        );
        $memberCheck->execute(['team_id' => $teamId, 'user_id' => $employeeUserId]);
        if ($memberCheck->fetchColumn() === false) {
            throw new RuntimeException('Der ausgewählte Mitarbeiter gehört nicht mehr zu diesem Team.');
        }
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start)
            || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end)) {
            throw new RuntimeException('Beginn und Ende müssen gültige Uhrzeiten sein.');
        }
        if (strlen($typeCode) > 5 || strlen($typeName) > 60 || strlen($note) > 80) {
            throw new RuntimeException('Die Angaben zur Dienstart oder Notiz sind zu lang.');
        }

        $newStart = new DateTimeImmutable($date . ' ' . $start . ':00');
        $newEnd = new DateTimeImmutable($date . ' ' . $end . ':00');
        if ($newEnd <= $newStart) {
            $newEnd = $newEnd->modify('+1 day');
        }
        $duration = $newEnd->getTimestamp() - $newStart->getTimestamp();
        if ($duration <= 0 || $duration > 86400) {
            throw new RuntimeException('Ein Dienst muss länger als 0 und darf höchstens 24 Stunden dauern.');
        }

        // Vorhandene Dienste des Mitarbeiters im relevanten Zeitraum auf Überschneidungen prüfen.
        $overlapQuery = $this->database->prepare(
            'SELECT date_value, start_time, end_time
             FROM shifts
             WHERE team_id = :team_id
               AND employee_id = :employee_id
               AND date_value BETWEEN :from_date AND :until_date'
        );
        $overlapQuery->execute([
            'team_id' => $teamId,
            'employee_id' => $employeeId,
            'from_date' => $dateObject->modify('-1 day')->format('Y-m-d'),
            'until_date' => $dateObject->modify('+1 day')->format('Y-m-d'),
        ]);

        foreach ($overlapQuery->fetchAll() as $existing) {
            $existingStart = new DateTimeImmutable(
                $existing['date_value'] . ' ' . substr((string) $existing['start_time'], 0, 8)
            );
            $existingEnd = new DateTimeImmutable(
                $existing['date_value'] . ' ' . substr((string) $existing['end_time'], 0, 8)
            );
            if ($existingEnd <= $existingStart) {
                $existingEnd = $existingEnd->modify('+1 day');
            }
            if ($newStart < $existingEnd && $newEnd > $existingStart) {
                throw new RuntimeException('Dieser Mitarbeiter ist zu dieser Zeit bereits eingeteilt.');
            }
        }

        $this->database->beginTransaction();
        try {
            $insert = $this->database->prepare(
                'INSERT INTO shifts
                    (team_id, employee_id, employee_user_id, date_value, start_time, end_time,
                     type_code, type_name, note, created_by)
                 VALUES
                    (:team_id, :employee_id, :employee_user_id, :date_value, :start_time, :end_time,
                     :type_code, :type_name, :note, :created_by)'
            );
            $insert->execute([
                'team_id' => $teamId,
                'employee_id' => $employeeId,
                'employee_user_id' => $employeeUserId,
                'date_value' => $date,
                'start_time' => $start . ':00',
                'end_time' => $end . ':00',
                'type_code' => $typeCode === '' ? null : $typeCode,
                'type_name' => $typeName === '' ? null : $typeName,
                'note' => $note === '' ? null : $note,
                'created_by' => $actorUserId,
            ]);
            $shiftId = (int) $this->database->lastInsertId();

            $this->writeShiftAudit($teamId, $actorUserId, 'shift.created', $shiftId, [
                'date' => $date,
                'employee_id' => $employeeId,
            ], $employeeUserId);
            $this->resetFinishedMonthAfterChange($teamId, $actorUserId, $date);
            $this->database->commit();
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }

        return [
            'id' => (string) $shiftId,
            'date' => $date,
            'employeeId' => (string) $employeeUserId,
            'employeeName' => '',
            'start' => $start,
            'end' => $end,
            'typeCode' => $typeCode,
            'typeName' => $typeName,
            'note' => $note,
        ];
    }


    /**
     * Erzeugt den Rotationsdienstplan 2027 nach der vom Team vorgegebenen Matrix.
     *
     * Die sechs Wochenblöcke laufen in der Reihenfolge N2, FE, N1, FW, SW, SE.
     * Jede der sechs Mitarbeiterpositionen durchläuft diese Blöcke einmal je
     * Sechs-Wochen-Zyklus. Die erste Rotationswoche ist die ISO-Kalenderwoche
     * ab Montag, 28.12.2026; für das Kalenderjahr werden nur die Tage ab
     * Freitag, 01.01.2027, erzeugt. Ab Montag, 04.01.2027, ist die Woche vollständig.
     *
     * N1 umfasst Montag bis Donnerstag, N2 Freitag bis Sonntag. Beide sind
     * Nachtdienste von 22:00 bis 06:00; ihre Anrechnung richtet sich nach der Teamregel.
     * Teamleitungen werden nicht auf die sechs Rotationsplätze verteilt.
     * Bestehende Dienste im Zieljahr verhindern eine erneute Erzeugung.
     *
     * @return array{created:int,employees:array<string,string>,from:string,until:string}
     */
    public function generateRotation2027(int $teamId, int $actorUserId): array
    {
        // Die sechs Rotationsplätze bleiben die Ausgangsbasis der bisherigen Jahresmatrix.
        $names = ['A' => 'TeamA', 'B' => 'TeamB', 'C' => 'TeamC',
            'D' => 'TeamD', 'E' => 'TeamF', 'F' => 'teamG'];

        $memberQuery = $this->database->prepare(
            "SELECT u.id, u.display_name
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             WHERE tm.team_id = :team_id AND tm.is_active = 1 AND u.is_active = 1
               AND NOT EXISTS (
                   SELECT 1 FROM user_roles ur
                   WHERE ur.team_id = tm.team_id AND ur.user_id = u.id AND ur.role_key = 'team_lead'
               )
               AND BINARY u.display_name = BINARY :display_name
             LIMIT 2"
        );
        $members = [];
        $displayNames = [];
        foreach ($names as $slot => $displayName) {
            $memberQuery->execute(['team_id' => $teamId, 'display_name' => $displayName]);
            $matches = $memberQuery->fetchAll(PDO::FETCH_ASSOC);
            if (count($matches) !== 1) {
                throw new RuntimeException(
                    'Für Rotationsplatz ' . $slot . ' muss genau ein aktives Mitarbeiterkonto mit dem Namen '
                    . $displayName . ' vorhanden sein. Bitte Namen und Teamstatus prüfen.'
                );
            }
            $members[$slot] = (int) $matches[0]['id'];
            $displayNames[$members[$slot]] = (string) $matches[0]['display_name'];
        }

        $countQuery = $this->database->prepare(
            'SELECT COUNT(*) FROM shifts
             WHERE team_id = :team_id AND date_value BETWEEN :from_date AND :until_date'
        );
        $countQuery->execute([
            'team_id' => $teamId,
            'from_date' => '2027-01-01',
            'until_date' => '2027-12-31',
        ]);
        if ((int) $countQuery->fetchColumn() > 0) {
            throw new RuntimeException(
                'Im Jahr 2027 sind bereits Dienste vorhanden. Die Rotation wurde nicht erzeugt, damit keine Einträge überschrieben werden.'
            );
        }

        // Verbindliche Matrix aus der Teamvorlage: Zeilen = Wochen 1–6, Spalten = A–F.
        $rotation = [
            /* Wo 1 */ ['ND-WE', 'FD-WE', 'ND',  'FD', 'SD', 'SD-WE'],
            /* Wo 2 */ ['FD-WE', 'ND',    'FD',  'SD', 'SD-WE', 'ND-WE'],
            /* Wo 3 */ ['ND',    'FD',    'SD',  'SD-WE', 'ND-WE', 'FD-WE'],
            /* Wo 4 */ ['FD',    'SD',    'SD-WE', 'ND-WE', 'FD-WE', 'ND'],
            /* Wo 5 */ ['SD',    'SD-WE', 'ND-WE', 'FD-WE', 'ND', 'FD'],
            /* Wo 6 */ ['SD-WE', 'ND-WE', 'FD-WE', 'ND', 'FD', 'SD'],
        ];
        $typeNames = [
            'FD' => 'Frühdienst', 'SD' => 'Spätdienst',
            'FD-WE' => 'Frühdienst Wochenende', 'SD-WE' => 'Spätdienst Wochenende',
            'ND' => 'Nachtdienst', 'ND-WE' => 'Nachtdienst Wochenende',
        ];
        $times = [
            'FD' => ['06:00:00', '14:00:00'], 'SD' => ['14:00:00', '22:00:00'],
            'FD-WE' => ['06:00:00', '14:00:00'], 'SD-WE' => ['14:00:00', '22:00:00'],
            'ND' => ['22:00:00', '06:00:00'], 'ND-WE' => ['22:00:00', '06:00:00'],
        ];

        // Vertragssollstunden werden zunächst nur als relatives Einsatzgewicht genutzt.
        // 40 Wochenstunden bzw. 173,33 Monatsstunden entsprechen vorläufig 100 %.
        $placeholders = [];
        $contractParams = ['team_id' => $teamId];
        foreach (array_values($members) as $index => $employeeId) {
            $key = 'employee_' . $index;
            $placeholders[] = ':' . $key;
            $contractParams[$key] = $employeeId;
        }
        $contractQuery = $this->database->prepare(
            'SELECT employee_user_id, effective_month, weekly_hundredths, monthly_hundredths
             FROM employee_contract_hours
             WHERE team_id = :team_id
               AND employee_user_id IN (' . implode(',', $placeholders) . ')
               AND effective_month <= :last_month
             ORDER BY employee_user_id, effective_month'
        );
        $contractParams['last_month'] = '2027-12';
        $contractQuery->execute($contractParams);
        $contractHistory = [];
        foreach ($contractQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $contractHistory[(int) $row['employee_user_id']][] = $row;
        }

        // Abwesenheiten werden nur intern zur Planung gelesen; Grund und Notiz gelangen nicht in den Dienstplan.
        $absenceQuery = $this->database->prepare(
            'SELECT employee_user_id, start_date, end_date
             FROM team_absences
             WHERE team_id = :team_id
               AND start_date <= :last_day AND end_date >= :first_day'
        );
        $absenceQuery->execute([
            'team_id' => $teamId,
            'first_day' => '2027-01-01',
            'last_day' => '2027-12-31',
        ]);
        $absenceRanges = [];
        foreach ($absenceQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $absenceRanges[(int) $row['employee_user_id']][] = [
                'start' => (string) $row['start_date'],
                'end' => (string) $row['end_date'],
            ];
        }
        $isAbsent = static function (int $employeeId, string $date) use ($absenceRanges): bool {
            foreach ($absenceRanges[$employeeId] ?? [] as $range) {
                if ($date >= $range['start'] && $date <= $range['end']) return true;
            }
            return false;
        };

        // Zunächst werden alle Soll-Dienstplätze der unveränderten Matrix erzeugt.
        $slotsByMonth = [];
        $first = new DateTimeImmutable('2027-01-01');
        $last = new DateTimeImmutable('2027-12-31');
        $firstRotationMonday = new DateTimeImmutable('2026-12-28');
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $monthKey = $day->format('Y-m');
            $daysFromRotationMonday = (int) $firstRotationMonday->diff($day)->format('%a');
            $weekIndex = intdiv($daysFromRotationMonday, 7) % 6;
            $weekday = (int) $day->format('N');

            foreach (array_values($members) as $slotIndex => $employeeId) {
                $code = $rotation[$weekIndex][$slotIndex];
                $isScheduledDay = match ($code) {
                    'FD', 'SD' => $weekday >= 1 && $weekday <= 5,
                    'FD-WE', 'SD-WE' => $weekday >= 6,
                    'ND' => $weekday >= 1 && $weekday <= 4,
                    'ND-WE' => $weekday >= 5,
                    default => false,
                };
                if (!$isScheduledDay) continue;
                [$startTime, $endTime] = $times[$code];
                $family = str_starts_with($code, 'FD') ? 'FD'
                    : (str_starts_with($code, 'SD') ? 'SD' : 'ND');
                $slotsByMonth[$monthKey][] = [
                    'date' => $date, 'base_employee_id' => $employeeId,
                    'code' => $code, 'family' => $family,
                    'type_name' => $typeNames[$code],
                    'start_time' => $startTime, 'end_time' => $endTime,
                ];
            }
        }

        $actorQuery = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id');
        $actorQuery->execute(['id' => $actorUserId]);
        $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
        if (!$actor) throw new RuntimeException('Die angemeldete Teamleitung wurde nicht gefunden.');

        $insert = $this->database->prepare(
            'INSERT INTO shifts
                (team_id, employee_id, employee_user_id, date_value, start_time, end_time,
                 type_code, type_name, note, created_by)
             VALUES
                (:team_id, :employee_id, :employee_user_id, :date_value, :start_time, :end_time,
                 :type_code, :type_name, NULL, :created_by)'
        );

        $assignedByEmployee = [];
        $plannedShifts = [];
        $created = 0;
        $replacementSlots = 0;
        $absenceAffectedSlots = 0;
        $unfilled = [];
        $monthlySummary = [];

        // Die ursprüngliche Folgedienstfolge wird über das ganze Jahr ermittelt.
        // So kann ein Ersatzdienst am Monatsende auch an einen Dienst am Monatsersten
        // anschließen, obwohl die Monatsverteilung getrennt berechnet wird.
        $nextFamilyByEmployee = [];
        foreach ($slotsByMonth as $monthSlots) {
            foreach ($monthSlots as $slot) {
                $previousDate = (new DateTimeImmutable($slot['date']))->modify('-1 day')->format('Y-m-d');
                $nextFamilyByEmployee[$slot['base_employee_id']][$previousDate] = $slot['family'];
            }
        }

        // Monate werden getrennt verteilt, damit die vereinbarte Toleranz von zwei Diensten
        // tatsächlich je Kalendermonat gilt und nicht über das Jahr ausgeglichen wird.
        foreach ($slotsByMonth as $monthKey => $monthSlots) {
            $monthStart = new DateTimeImmutable($monthKey . '-01');
            $daysInMonth = (int) $monthStart->format('t');
            $monthEnd = $monthStart->modify('last day of this month')->format('Y-m-d');

            $weights = [];
            foreach (array_values($members) as $employeeId) {
                $contractWeight = 1.0;
                foreach ($contractHistory[$employeeId] ?? [] as $contract) {
                    if ((string) $contract['effective_month'] > $monthKey) break;
                    $contractWeight = $contract['weekly_hundredths'] !== null
                        ? ((int) $contract['weekly_hundredths'] / 4000)
                        : ((int) $contract['monthly_hundredths'] / 17333.333333);
                }

                $absentDays = 0;
                foreach ($absenceRanges[$employeeId] ?? [] as $range) {
                    $rangeStart = max($monthKey . '-01', $range['start']);
                    $rangeEnd = min($monthEnd, $range['end']);
                    if ($rangeStart > $rangeEnd) continue;
                    $from = new DateTimeImmutable($rangeStart);
                    $to = new DateTimeImmutable($rangeEnd);
                    $absentDays += (int) $from->diff($to)->format('%a') + 1;
                }
                $availableFraction = max(0.0, ($daysInMonth - $absentDays) / $daysInMonth);
                $weights[$employeeId] = max(0.0, $contractWeight) * $availableFraction;
            }

            $weightTotal = array_sum($weights);
            $quotas = array_fill_keys(array_values($members), 0);
            if ($weightTotal > 0) {
                $remainders = [];
                $quotaTotal = 0;
                foreach ($weights as $employeeId => $weight) {
                    $exact = count($monthSlots) * $weight / $weightTotal;
                    $quotas[$employeeId] = (int) floor($exact);
                    $quotaTotal += $quotas[$employeeId];
                    $remainders[$employeeId] = $exact - $quotas[$employeeId];
                }
                arsort($remainders, SORT_NUMERIC);
                foreach (array_keys($remainders) as $employeeId) {
                    if ($quotaTotal >= count($monthSlots)) break;
                    $quotas[$employeeId]++;
                    $quotaTotal++;
                }
            }

            foreach ($monthSlots as $slot) {
                $date = $slot['date'];
                $baseEmployeeId = (int) $slot['base_employee_id'];
                if ($isAbsent($baseEmployeeId, $date)) $absenceAffectedSlots++;
                // Abwesende Mitarbeiter werden bereits vor der Rangfolge ausgeschlossen.
                // Dadurch kann auch die Bevorzugung des ursprünglichen Rotationsplatzes
                // niemals einen abwesenden Mitarbeiter wieder an die erste Stelle setzen.
                $candidates = array_values(array_filter(
                    $members,
                    static fn (int $employeeId): bool => !$isAbsent($employeeId, $date)
                ));

                // Ersatzdienste dürfen nur eine bestehende passende Dienstfolge
                // fortsetzen oder unmittelbar vor einer solchen Folge beginnen.
                // Ein beliebiges Verschieben auf einen Mitarbeiter mit anderer
                // Dienstart würde die Rotationsmatrix unnötig verfälschen.
                $previousDay = (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
                $hasMatchingSequence = static function (int $employeeId) use (
                    $assignedByEmployee, $nextFamilyByEmployee, $previousDay, $date, $slot
                ): bool {
                    foreach ($assignedByEmployee[$employeeId] ?? [] as $previous) {
                        if ($previous['date'] === $previousDay && $previous['family'] === $slot['family']) {
                            return true;
                        }
                    }
                    return ($nextFamilyByEmployee[$employeeId][$date] ?? null) === $slot['family'];
                };

                // Der ursprüngliche Rotationsinhaber bleibt bevorzugt. Jeder andere
                // Mitarbeiter darf einen Dienst nur übernehmen, wenn er damit eine
                // gleichartige Dienstfolge fortsetzt oder unmittelbar früher beginnt.
                $candidates = array_values(array_filter(
                    $candidates,
                    static fn (int $employeeId): bool =>
                        $employeeId === $baseEmployeeId || $hasMatchingSequence($employeeId)
                ));

                usort($candidates, function (int $left, int $right) use (
                    $slot, $date, $monthKey, $assignedByEmployee, $quotas, $nextFamilyByEmployee
                ): int {
                    $sequenceScore = function (int $employeeId) use (
                        $slot, $date, $monthKey, $assignedByEmployee, $nextFamilyByEmployee
                    ): int {
                        $previousDay = (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
                        foreach ($assignedByEmployee[$employeeId] ?? [] as $previous) {
                            if ($previous['date'] === $previousDay && $previous['family'] === $slot['family']) return 0;
                        }
                        return (($nextFamilyByEmployee[$employeeId][$date] ?? null) === $slot['family']) ? 0 : 1;
                    };
                    $loadScore = function (int $employeeId) use ($assignedByEmployee, $quotas, $monthKey): float {
                        $quota = max(1, (int) ($quotas[$employeeId] ?? 0));
                        $monthCount = 0;
                        foreach ($assignedByEmployee[$employeeId] ?? [] as $assigned) {
                            if (substr($assigned['date'], 0, 7) === $monthKey) $monthCount++;
                        }
                        return $monthCount / $quota;
                    };
                    return ($sequenceScore($left) <=> $sequenceScore($right))
                        ?: ($loadScore($left) <=> $loadScore($right))
                        ?: ($left <=> $right);
                });

                // Den ursprünglichen Rotationsmitarbeiter bevorzugen, solange er verfügbar ist
                // und innerhalb seiner anteiligen Monatslast plus zwei Diensten bleibt.
                if (in_array($baseEmployeeId, $candidates, true)) {
                    usort($candidates, static fn (int $a, int $b): int =>
                        ($a === $baseEmployeeId ? -1 : 0) <=> ($b === $baseEmployeeId ? -1 : 0)
                    );
                }

                $slotStart = new DateTimeImmutable($date . ' ' . $slot['start_time']);
                $slotEnd = new DateTimeImmutable($date . ' ' . $slot['end_time']);
                if ($slotEnd <= $slotStart) $slotEnd = $slotEnd->modify('+1 day');
                $selectedEmployeeId = null;

                foreach ($candidates as $candidateId) {
                    // Zusätzliche Schutzprüfung direkt vor der Zuteilung.
                    if ($isAbsent($candidateId, $date)) continue;
                    $currentCount = 0;
                    foreach ($assignedByEmployee[$candidateId] ?? [] as $assigned) {
                        if (substr($assigned['date'], 0, 7) === $monthKey) $currentCount++;
                    }
                    if ($currentCount >= ((int) ($quotas[$candidateId] ?? 0) + 2)) continue;

                    // Keine zwei Dienste am selben Tag und mindestens elf Stunden Ruhezeit
                    // zwischen bereits zugeteilten Diensten desselben Mitarbeiters.
                    $hasRestConflict = false;
                    foreach ($assignedByEmployee[$candidateId] ?? [] as $existing) {
                        if ($slotStart < $existing['end'] && $slotEnd > $existing['start']) {
                            $hasRestConflict = true;
                            break;
                        }
                        $gapBefore = $slotStart->getTimestamp() - $existing['end']->getTimestamp();
                        $gapAfter = $existing['start']->getTimestamp() - $slotEnd->getTimestamp();
                        if (($gapBefore >= 0 && $gapBefore < 11 * 3600)
                            || ($gapAfter >= 0 && $gapAfter < 11 * 3600)) {
                            $hasRestConflict = true;
                            break;
                        }
                    }
                    if ($hasRestConflict) continue;

                    $selectedEmployeeId = $candidateId;
                    break;
                }

                if ($selectedEmployeeId === null) {
                    $unfilled[] = [
                        'date' => $date,
                        'type' => $slot['code'],
                        'reason' => 'Kein Mitarbeiter mit passender Dienstfolge innerhalb der Monats-Toleranz und Ruhezeit gefunden.',
                    ];
                    continue;
                }

                if ($selectedEmployeeId !== $baseEmployeeId && $isAbsent($baseEmployeeId, $date)) {
                    $replacementSlots++;
                }
                $assignedByEmployee[$selectedEmployeeId][] = [
                    'date' => $date, 'family' => $slot['family'],
                    'start' => $slotStart, 'end' => $slotEnd,
                ];
                $plannedShifts[] = [
                    'employee_id' => $selectedEmployeeId,
                    'date' => $date,
                    'start_time' => $slot['start_time'],
                    'end_time' => $slot['end_time'],
                    'code' => $slot['code'],
                    'type_name' => $slot['type_name'],
                ];
                $created++;
            }

            foreach ($quotas as $employeeId => $quota) {
                $monthCount = 0;
                foreach ($assignedByEmployee[$employeeId] ?? [] as $assigned) {
                    if (substr($assigned['date'], 0, 7) === $monthKey) $monthCount++;
                }
                $monthlySummary[$monthKey][$displayNames[$employeeId]] = [
                    'target_shifts' => $quota,
                    'assigned_shifts' => $monthCount,
                    'difference' => $monthCount - $quota,
                ];
            }
        }

        // Harte Abschlussprüfung: Kein abwesender Mitarbeiter darf in den
        // zu speichernden Plan gelangen. Im Fehlerfall wird nichts geschrieben.
        foreach ($plannedShifts as $planned) {
            if ($isAbsent((int) $planned['employee_id'], (string) $planned['date'])) {
                throw new RuntimeException(
                    'Sicherheitsprüfung der Rotation fehlgeschlagen: Ein abwesender Mitarbeiter '
                    . 'wurde für den ' . $planned['date'] . ' eingeplant. Es wurden keine Dienste gespeichert.'
                );
            }
        }

        $this->database->beginTransaction();
        try {
            foreach ($plannedShifts as $planned) {
                $insert->execute([
                    'team_id' => $teamId,
                    'employee_id' => 'user-' . $planned['employee_id'],
                    'employee_user_id' => $planned['employee_id'],
                    'date_value' => $planned['date'],
                    'start_time' => $planned['start_time'],
                    'end_time' => $planned['end_time'],
                    'type_code' => $planned['code'],
                    'type_name' => $planned['type_name'],
                    'created_by' => $actorUserId,
                ]);
            }
            // Die Einfügungen erfolgen erst nach der vollständigen Planung in einer Transaktion.
            // Vorab eingefügte Dienste werden im Fehlerfall vollständig zurückgerollt.
            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, metadata_json)
                 VALUES
                    (:team_id, :actor_id, :actor_name, :actor_email,
                     'rotation.generated', 'rotation', '2027', :metadata)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'metadata' => json_encode([
                    'start' => '2027-01-01', 'end' => '2027-12-31',
                    'cycle_days' => 42, 'week_anchor' => 'Monday',
                    'first_rotation_monday' => '2026-12-28',
                    'employee_slots' => array_combine(array_keys($names), array_values($names)),
                    'created_shifts' => $created,
                    'unfilled_slots' => count($unfilled),
                    'absence_affected_slots' => $absenceAffectedSlots,
                    'absence_replacements' => $replacementSlots,
                    'contract_weighted' => true,
                    'absence_aware' => true,
                    'monthly_tolerance_shifts' => 2,
                    'monthly_distribution' => $monthlySummary,
                ], JSON_THROW_ON_ERROR),
            ]);

            $this->database->commit();
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) $this->database->rollBack();
            throw $exception;
        }

        return [
            'created' => $created,
            'unfilled' => count($unfilled),
            'absenceAffected' => $absenceAffectedSlots,
            'absenceReplacements' => $replacementSlots,
            'conflicts' => array_slice($unfilled, 0, 100),
            'monthlyDistribution' => $monthlySummary,
            'employees' => array_combine(array_keys($names), array_values($names)),
            'from' => '2027-01-01',
            'until' => '2027-12-31',
        ];
    }

    /**
     * Übernimmt alte lokale Browserdienste einmalig in die zentrale Datenbank.
     * Bereits vorhandene oder ungültige Einträge werden übersprungen.
     *
     * @param int $teamId Team-ID.
     * @param int $actorUserId ID der importierenden Teamleitung.
     * @param array<mixed> $legacyShifts Bisherige lokale Dienstobjekte.
     * @return array{imported:int,skipped:int} Anzahl übernommener und übersprungener Einträge.
     */
    public function importLegacy(int $teamId, int $actorUserId, array $legacyShifts): array
    {
        if (count($legacyShifts) > 100) {
            throw new RuntimeException('Es können höchstens 100 lokale Dienste auf einmal übernommen werden.');
        }

        $membersQuery = $this->database->prepare(
            'SELECT u.id FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             WHERE tm.team_id = :team_id AND tm.is_active = 1 AND u.is_active = 1
             ORDER BY u.id'
        );
        $membersQuery->execute(['team_id' => $teamId]);
        $activeMemberIds = array_map('intval', $membersQuery->fetchAll(PDO::FETCH_COLUMN));
        $memberLoad = array_fill_keys($activeMemberIds, 0);

        $imported = 0;
        $skipped = 0;
        foreach ($legacyShifts as $legacyShift) {
            if (!is_array($legacyShift)) {
                $skipped++;
                continue;
            }

            // Alte Browser-Demodienste verwenden Bezeichner wie demo-1 statt echter Benutzer-IDs.
            // Sie werden bei der Übernahme nacheinander den am wenigsten belegten Konten zugeordnet.
            $legacyEmployeeId = filter_var($legacyShift['employeeId'] ?? null, FILTER_VALIDATE_INT);
            if (!is_int($legacyEmployeeId) || $legacyEmployeeId < 1) {
                $assigned = false;
                asort($memberLoad, SORT_NUMERIC);
                foreach (array_keys($memberLoad) as $candidateId) {
                    $candidateShift = $legacyShift;
                    $candidateShift['employeeId'] = (string) $candidateId;
                    try {
                        $this->create($teamId, $actorUserId, $candidateShift);
                        $memberLoad[$candidateId]++;
                        $imported++;
                        $assigned = true;
                        break;
                    } catch (RuntimeException) {
                        // Bei einer Überschneidung wird das nächste aktive Teamkonto versucht.
                    }
                }
                if (!$assigned) $skipped++;
                continue;
            }

            try {
                $this->create($teamId, $actorUserId, $legacyShift);
                $imported++;
            } catch (RuntimeException) {
                // Bereits importierte, zeitlich kollidierende oder ungültige Dienste bleiben unverändert.
                $skipped++;
            }
        }

        return ['imported' => $imported, 'skipped' => $skipped];
    }

    /**
     * Löscht einen Dienst nur innerhalb des angegebenen Teams und protokolliert die Aktion.
     *
     * @param int $teamId Team-ID.
     * @param int $actorUserId ID der angemeldeten Teamleitung.
     * @param int $shiftId Zu löschende Dienst-ID.
     * @return bool True, wenn ein Dienst gelöscht wurde.
     */
    public function delete(int $teamId, int $actorUserId, int $shiftId): bool
    {
        $this->database->beginTransaction();
        try {
            $dateQuery = $this->database->prepare(
                'SELECT date_value FROM shifts WHERE id = :id AND team_id = :team_id LIMIT 1'
            );
            $dateQuery->execute(['id' => $shiftId, 'team_id' => $teamId]);
            $shiftDate = $dateQuery->fetchColumn();
            $delete = $this->database->prepare(
                'DELETE FROM shifts WHERE id = :id AND team_id = :team_id'
            );
            $delete->execute(['id' => $shiftId, 'team_id' => $teamId]);
            if ($delete->rowCount() !== 1) {
                $this->database->rollBack();
                return false;
            }

            $this->writeShiftAudit($teamId, $actorUserId, 'shift.deleted', $shiftId);
            if (is_string($shiftDate)) {
                $this->resetFinishedMonthAfterChange($teamId, $actorUserId, $shiftDate);
            }
            $this->database->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Ordnet bisherige Demo-Dienste gleichmäßig aktiven Teamkonten zu.
     * Die Zuordnung wird nur für Einträge ohne employee_user_id vorgenommen.
     *
     * @return array{assigned:int,skipped:int} Anzahl zugeordneter und nicht zuordenbarer Dienste.
     */
    public function assignLegacyShifts(int $teamId, int $actorUserId): array
    {
        $membersQuery = $this->database->prepare(
            'SELECT u.id FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             WHERE tm.team_id = :team_id AND tm.is_active = 1 AND u.is_active = 1
             ORDER BY u.id'
        );
        $membersQuery->execute(['team_id' => $teamId]);
        $members = array_map('intval', $membersQuery->fetchAll(PDO::FETCH_COLUMN));
        if (!$members) throw new RuntimeException('Es gibt keine aktiven Mitarbeiter für die Zuordnung.');

        $legacyQuery = $this->database->prepare(
            'SELECT id, date_value, start_time, end_time
             FROM shifts
             WHERE team_id = :team_id AND employee_user_id IS NULL
             ORDER BY date_value, start_time, id'
        );
        $legacyQuery->execute(['team_id' => $teamId]);
        $legacyShifts = $legacyQuery->fetchAll();

        $assigned = 0;
        $skipped = 0;
        $load = array_fill_keys($members, 0);
        $this->database->beginTransaction();
        try {
            $update = $this->database->prepare(
                'UPDATE shifts SET employee_user_id = :user_id, employee_id = :legacy_id
                 WHERE id = :shift_id AND team_id = :team_id AND employee_user_id IS NULL'
            );
            foreach ($legacyShifts as $shift) {
                // Bevorzugt wird jeweils das Konto mit der bisher geringsten Anzahl an Demo-Diensten.
                asort($load, SORT_NUMERIC);
                $chosen = null;
                foreach (array_keys($load) as $candidate) {
                    $overlap = $this->database->prepare(
                        'SELECT id FROM shifts
                         WHERE team_id = :team_id AND employee_user_id = :user_id
                           AND date_value BETWEEN :from_date AND :to_date'
                    );
                    $date = (string) $shift['date_value'];
                    $overlap->execute([
                        'team_id' => $teamId,
                        'user_id' => $candidate,
                        'from_date' => (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d'),
                        'to_date' => (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d'),
                    ]);
                    $conflict = false;
                    $newStart = new DateTimeImmutable($date . ' ' . $shift['start_time']);
                    $newEnd = new DateTimeImmutable($date . ' ' . $shift['end_time']);
                    if ($newEnd <= $newStart) $newEnd = $newEnd->modify('+1 day');
                    foreach ($overlap->fetchAll() as $existing) {
                        $existingQuery = $this->database->prepare(
                            'SELECT date_value, start_time, end_time FROM shifts WHERE id = :id'
                        );
                        $existingQuery->execute(['id' => $existing['id']]);
                        $row = $existingQuery->fetch();
                        if (!$row) continue;
                        $oldStart = new DateTimeImmutable($row['date_value'] . ' ' . $row['start_time']);
                        $oldEnd = new DateTimeImmutable($row['date_value'] . ' ' . $row['end_time']);
                        if ($oldEnd <= $oldStart) $oldEnd = $oldEnd->modify('+1 day');
                        if ($newStart < $oldEnd && $newEnd > $oldStart) { $conflict = true; break; }
                    }
                    if (!$conflict) { $chosen = (int) $candidate; break; }
                }
                if ($chosen === null) { $skipped++; continue; }
                $update->execute([
                    'user_id' => $chosen,
                    'legacy_id' => 'user-' . $chosen,
                    'shift_id' => (int) $shift['id'],
                    'team_id' => $teamId,
                ]);
                if ($update->rowCount() === 1) {
                    $assigned++;
                    $load[$chosen]++;
                } else {
                    $skipped++;
                }
            }

            $actorQuery = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id');
            $actorQuery->execute(['id' => $actorUserId]);
            $actor = $actorQuery->fetch() ?: ['display_name' => 'Unbekannt', 'email' => ''];
            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type, object_type, metadata_json)
                 VALUES
                    (:team_id, :actor_id, :actor_name, :actor_email, 'team_member.legacy_shifts_assigned', 'shift', :metadata)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'metadata' => json_encode(['assigned' => $assigned, 'skipped' => $skipped], JSON_THROW_ON_ERROR),
            ]);
            $this->database->commit();
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) $this->database->rollBack();
            throw $exception;
        }

        return ['assigned' => $assigned, 'skipped' => $skipped];
    }


    /** Schreibt ein Audit-Ereignis mit unveränderlichen Personen-Schnappschüssen. */
    private function writeShiftAudit(
        int $teamId,
        int $actorUserId,
        string $eventType,
        int $shiftId,
        array $metadata = [],
        ?int $subjectUserId = null
    ): void {
        $actorQuery = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id');
        $actorQuery->execute(['id' => $actorUserId]);
        $actor = $actorQuery->fetch() ?: ['display_name' => 'Unbekannt', 'email' => ''];

        $subject = ['display_name' => null, 'email' => null];
        if ($subjectUserId !== null) {
            $subjectQuery = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id');
            $subjectQuery->execute(['id' => $subjectUserId]);
            $subject = $subjectQuery->fetch() ?: $subject;
        }

        $audit = $this->database->prepare(
            'INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                 object_type, object_id, subject_display_name, subject_email, metadata_json)
             VALUES
                (:team_id, :actor_id, :actor_name, :actor_email, :event_type,
                 :object_type, :object_id, :subject_name, :subject_email, :metadata)'
        );
        $audit->execute([
            'team_id' => $teamId,
            'actor_id' => $actorUserId,
            'actor_name' => $actor['display_name'],
            'actor_email' => $actor['email'],
            'event_type' => $eventType,
            'object_type' => 'shift',
            'object_id' => (string) $shiftId,
            'subject_name' => $subject['display_name'],
            'subject_email' => $subject['email'],
            'metadata' => $metadata ? json_encode($metadata, JSON_THROW_ON_ERROR) : null,
        ]);
    }

}
