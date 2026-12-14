<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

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
             INNER JOIN users u ON u.id = tm.user_id AND u.is_active = 1
             INNER JOIN user_roles ur
                 ON ur.user_id = tm.user_id AND ur.team_id = tm.team_id AND ur.role_key = \'employee\'
             INNER JOIN teams t ON t.id = tm.team_id AND t.is_active = 1
             WHERE tm.team_id = :team_id
               AND tm.user_id = :user_id
               AND tm.is_active = 1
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

        Database::beginTransaction($this->database);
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
            (new ScheduleChangeService($this->database))->record(
                $teamId,
                $actorUserId,
                $date,
                'created',
                null,
                [
                    'date' => $date,
                    'start' => $start,
                    'end' => $end,
                    'typeCode' => $typeCode,
                    'typeName' => $typeName,
                    'employeeId' => $employeeUserId,
                    'isPoolOpen' => false,
                ],
                $shiftId
            );
            $this->resetFinishedMonthAfterChange($teamId, $actorUserId, $date);
            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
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
            "SELECT u.id FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             INNER JOIN user_roles ur ON ur.user_id = tm.user_id AND ur.team_id = tm.team_id
             WHERE tm.team_id = :team_id AND tm.is_active = 1 AND u.is_active = 1
               AND ur.role_key = 'employee'
             ORDER BY u.id"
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
        Database::beginTransaction($this->database);
        try {
            $dateQuery = $this->database->prepare(
                'SELECT date_value, employee_user_id, start_time, end_time, type_code, type_name, is_pool_open
                 FROM shifts WHERE id = :id AND team_id = :team_id LIMIT 1'
            );
            $dateQuery->execute(['id' => $shiftId, 'team_id' => $teamId]);
            $shiftBefore = $dateQuery->fetch(PDO::FETCH_ASSOC);
            $shiftDate = $shiftBefore['date_value'] ?? null;
            $delete = $this->database->prepare(
                'DELETE FROM shifts WHERE id = :id AND team_id = :team_id'
            );
            $delete->execute(['id' => $shiftId, 'team_id' => $teamId]);
            if ($delete->rowCount() !== 1) {
                Database::rollBack($this->database);
                return false;
            }

            $this->writeShiftAudit($teamId, $actorUserId, 'shift.deleted', $shiftId);
            if (is_array($shiftBefore) && is_string($shiftDate)) {
                (new ScheduleChangeService($this->database))->record(
                    $teamId,
                    $actorUserId,
                    $shiftDate,
                    'deleted',
                    [
                        'date' => $shiftDate,
                        'start' => substr((string) $shiftBefore['start_time'], 0, 5),
                        'end' => substr((string) $shiftBefore['end_time'], 0, 5),
                        'typeCode' => (string) ($shiftBefore['type_code'] ?? ''),
                        'typeName' => (string) ($shiftBefore['type_name'] ?? ''),
                        'employeeId' => $shiftBefore['employee_user_id'] !== null ? (int) $shiftBefore['employee_user_id'] : null,
                        'isPoolOpen' => (bool) $shiftBefore['is_pool_open'],
                    ],
                    null,
                    $shiftId
                );
                $this->resetFinishedMonthAfterChange($teamId, $actorUserId, $shiftDate);
            }
            Database::commit($this->database);
            return true;
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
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
            "SELECT u.id FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             INNER JOIN user_roles ur ON ur.user_id = tm.user_id AND ur.team_id = tm.team_id
             WHERE tm.team_id = :team_id AND tm.is_active = 1 AND u.is_active = 1
               AND ur.role_key = 'employee'
             ORDER BY u.id"
        );
        $membersQuery->execute(['team_id' => $teamId]);
        $members = array_map('intval', $membersQuery->fetchAll(PDO::FETCH_COLUMN));
        if (!$members) throw new RuntimeException('Es gibt keine aktiven Mitarbeiter für die Zuordnung.');

        $legacyQuery = $this->database->prepare(
            'SELECT id, date_value, start_time, end_time, type_code, type_name
             FROM shifts
             WHERE team_id = :team_id AND employee_user_id IS NULL
             ORDER BY date_value, start_time, id'
        );
        $legacyQuery->execute(['team_id' => $teamId]);
        $legacyShifts = $legacyQuery->fetchAll();

        $assigned = 0;
        $skipped = 0;
        $load = array_fill_keys($members, 0);
        Database::beginTransaction($this->database);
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
                            'SELECT date_value, start_time, end_time
                             FROM shifts
                             WHERE id = :id AND team_id = :team_id'
                        );
                        $existingQuery->execute([
                            'id' => $existing['id'],
                            'team_id' => $teamId,
                        ]);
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
                    (new ScheduleChangeService($this->database))->record(
                        $teamId,
                        $actorUserId,
                        $date,
                        'assignment_changed',
                        [
                            'date' => $date,
                            'start' => substr((string) $shift['start_time'], 0, 5),
                            'end' => substr((string) $shift['end_time'], 0, 5),
                            'typeCode' => (string) ($shift['type_code'] ?? ''),
                            'typeName' => (string) ($shift['type_name'] ?? ''),
                            'employeeId' => null,
                            'isPoolOpen' => false,
                        ],
                        [
                            'date' => $date,
                            'start' => substr((string) $shift['start_time'], 0, 5),
                            'end' => substr((string) $shift['end_time'], 0, 5),
                            'typeCode' => (string) ($shift['type_code'] ?? ''),
                            'typeName' => (string) ($shift['type_name'] ?? ''),
                            'employeeId' => $chosen,
                            'isPoolOpen' => false,
                        ],
                        (int) $shift['id']
                    );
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
            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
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
