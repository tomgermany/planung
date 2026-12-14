<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Verwaltet den offenen Dienstpool eines Teams.
 *
 * Die Teamleitung stellt unbesetzte Dienste bereit. Beschäftigte können diese
 * selbst übernehmen. Die Zuteilung wird transaktional gegen parallele Zugriffe
 * und zeitliche Überschneidungen abgesichert.
 */
final class PoolService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Legt einen offenen Dienst mit den verbindlichen Dienstzeiten an.
     *
     * Freitag-Nachtdienste beginnen als regulärer ND; Wochenend-ND beginnen
     * am Samstag oder Sonntag und werden als ND-WE gekennzeichnet.
     *
     * @param int $teamId Team-ID.
     * @param int $actorUserId Teamleitung, die den Pooldienst bereitstellt.
     * @param array<string,mixed> $input Dienstangaben.
     * @return array<string,mixed> Angelegter offener Dienst.
     */
    public function createOpenShift(int $teamId, int $actorUserId, array $input): array
    {
        $date = is_string($input['date'] ?? null) ? $input['date'] : '';
        $code = is_string($input['typeCode'] ?? null) ? trim($input['typeCode']) : '';
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$day || $day->format('Y-m-d') !== $date) {
            throw new RuntimeException('Bitte ein gültiges Dienst-Datum angeben.');
        }

        $weekday = (int) $day->format('N');
        $types = [
            'FD' => ['Frühdienst', '06:00:00', '14:00:00', [1,2,3,4,5]],
            'SD' => ['Spätdienst', '14:00:00', '22:00:00', [1,2,3,4,5]],
            'ND' => ['Nachtdienst', '22:00:00', '06:00:00', [1,2,3,4,5]],
            'FD-WE' => ['Frühdienst Wochenende', '06:00:00', '14:00:00', [6,7]],
            'SD-WE' => ['Spätdienst Wochenende', '14:00:00', '22:00:00', [6,7]],
            'ND-WE' => ['Nachtdienst Wochenende', '22:00:00', '06:00:00', [6,7]],
        ];
        if (!isset($types[$code]) || !in_array($weekday, $types[$code][3], true)) {
            throw new RuntimeException('Die gewählte Dienstart passt nicht zum Wochentag.');
        }

        $exists = $this->database->prepare(
            'SELECT 1 FROM teams WHERE id = :team_id AND schedule_model = \'pool\' AND is_active = 1'
        );
        $exists->execute(['team_id' => $teamId]);
        if ($exists->fetchColumn() === false) {
            throw new RuntimeException('Offene Pooldienste können nur in einem Team mit Poolmodell angelegt werden.');
        }

        [$name, $start, $end] = $types[$code];
        Database::beginTransaction($this->database);
        try {
        $insert = $this->database->prepare(
            'INSERT INTO shifts
                (team_id, employee_id, employee_user_id, is_pool_open, date_value,
                 start_time, end_time, type_code, type_name, created_by)
             VALUES
                (:team_id, \'pool\', NULL, 1, :date_value,
                 :start_time, :end_time, :type_code, :type_name, :created_by)'
        );
        $insert->execute([
            'team_id' => $teamId,
            'date_value' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'type_code' => $code,
            'type_name' => $name,
            'created_by' => $actorUserId,
        ]);
        $id = (int) $this->database->lastInsertId();

        $this->writeAudit($teamId, $actorUserId, 'pool_shift.created', $id, ['date' => $date, 'type' => $code]);
        (new ScheduleChangeService($this->database))->record(
            $teamId, $actorUserId, $date, 'created', null,
            ['date' => $date, 'start' => substr($start, 0, 5), 'end' => substr($end, 0, 5),
             'typeCode' => $code, 'typeName' => $name, 'employeeId' => null, 'isPoolOpen' => true],
            $id
        );
        $this->resetFinishedMonthAfterChange($teamId, $actorUserId, $date);
        Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
        return [
            'id' => (string) $id, 'date' => $date, 'employeeId' => 'pool',
            'employeeName' => '', 'start' => substr($start, 0, 5), 'end' => substr($end, 0, 5),
            'typeCode' => $code, 'typeName' => $name, 'isPoolOpen' => true,
        ];
    }

    /**
     * Erzeugt für ein Kalenderjahr alle sechs täglichen Pooldienste als offene Dienste.
     * Werktage erhalten FD/SD/ND; Samstag und Sonntag erhalten die WE-Varianten.
     * Ein Freitag-Nachtdienst bleibt ND, da er am Freitag beginnt.
     *
     * @return array{created:int,from:string,until:string,year:int}
     */
    public function generateYear(int $teamId, int $actorUserId, int $year): array
    {
        if ($year < 2027 || $year > 2035) {
            throw new RuntimeException('Bitte ein Kalenderjahr zwischen 2027 und 2035 auswählen.');
        }

        $teamCheck = $this->database->prepare(
            "SELECT 1 FROM teams WHERE id = :team_id AND schedule_model = 'pool' AND is_active = 1"
        );
        $teamCheck->execute(['team_id' => $teamId]);
        if ($teamCheck->fetchColumn() === false) {
            throw new RuntimeException('Ein Jahres-Poolplan kann nur für ein aktives Poolteam erzeugt werden.');
        }

        $from = sprintf('%04d-01-01', $year);
        $until = sprintf('%04d-12-31', $year);
        $existing = $this->database->prepare(
            'SELECT COUNT(*) FROM shifts
             WHERE team_id = :team_id AND date_value BETWEEN :from_date AND :until_date'
        );
        $existing->execute(['team_id' => $teamId, 'from_date' => $from, 'until_date' => $until]);
        if ((int) $existing->fetchColumn() > 0) {
            throw new RuntimeException(
                'Im ausgewählten Jahr sind bereits Dienste vorhanden. Der Poolplan wurde nicht erzeugt, damit keine Einträge überschrieben werden.'
            );
        }

        $insert = $this->database->prepare(
            "INSERT INTO shifts
                (team_id, employee_id, employee_user_id, is_pool_open, date_value,
                 start_time, end_time, type_code, type_name, created_by)
             VALUES
                (:team_id, 'pool', NULL, 1, :date_value,
                 :start_time, :end_time, :type_code, :type_name, :created_by)"
        );

        $types = [
            'FD' => ['Frühdienst', '06:00:00', '14:00:00'],
            'SD' => ['Spätdienst', '14:00:00', '22:00:00'],
            'ND' => ['Nachtdienst', '22:00:00', '06:00:00'],
            'FD-WE' => ['Frühdienst Wochenende', '06:00:00', '14:00:00'],
            'SD-WE' => ['Spätdienst Wochenende', '14:00:00', '22:00:00'],
            'ND-WE' => ['Nachtdienst Wochenende', '22:00:00', '06:00:00'],
        ];

        Database::beginTransaction($this->database);
        try {
            $created = 0;
            $firstDay = new DateTimeImmutable($from);
            $lastDay = new DateTimeImmutable($until);
            for ($day = $firstDay; $day <= $lastDay; $day = $day->modify('+1 day')) {
                $weekend = (int) $day->format('N') >= 6;
                $codes = $weekend ? ['FD-WE', 'SD-WE', 'ND-WE'] : ['FD', 'SD', 'ND'];
                foreach ($codes as $code) {
                    [$name, $start, $end] = $types[$code];
                    $insert->execute([
                        'team_id' => $teamId,
                        'date_value' => $day->format('Y-m-d'),
                        'start_time' => $start,
                        'end_time' => $end,
                        'type_code' => $code,
                        'type_name' => $name,
                        'created_by' => $actorUserId,
                    ]);
                    $newShiftId = (int) $this->database->lastInsertId();
                    (new ScheduleChangeService($this->database))->record(
                        $teamId,
                        $actorUserId,
                        $day->format('Y-m-d'),
                        'created',
                        null,
                        [
                            'date' => $day->format('Y-m-d'),
                            'start' => substr($start, 0, 5),
                            'end' => substr($end, 0, 5),
                            'typeCode' => $code,
                            'typeName' => $name,
                            'employeeId' => null,
                            'isPoolOpen' => true,
                        ],
                        $newShiftId
                    );
                    $created++;
                }
            }

            // Ein zusammenfassender Audit-Eintrag dokumentiert die Jahreserzeugung.
            $identity = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id LIMIT 1');
            $identity->execute(['id' => $actorUserId]);
            $actor = $identity->fetch(PDO::FETCH_ASSOC) ?: ['display_name' => 'Unbekannt', 'email' => ''];
            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, metadata_json)
                 VALUES
                    (:team_id, :actor_id, :actor_name, :actor_email, 'pool_plan.generated',
                     'pool_plan', :year, :metadata)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'year' => (string) $year,
                'metadata' => json_encode([
                    'from' => $from,
                    'until' => $until,
                    'created' => $created,
                    'open_shifts' => true,
                ], JSON_THROW_ON_ERROR),
            ]);

            Database::commit($this->database);
            return ['created' => $created, 'from' => $from, 'until' => $until, 'year' => $year];
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /**
     * Übernimmt einen offenen Pooldienst für den angemeldeten Mitarbeiter.
     *
     * SELECT ... FOR UPDATE stellt sicher, dass bei zwei gleichzeitigen Klicks
     * nur eine Person den Dienst erhält.
     */
    public function claimShift(int $teamId, int $employeeUserId, int $shiftId): array
    {
        Database::beginTransaction($this->database);
        try {
            $query = $this->database->prepare(
                'SELECT s.id, s.date_value, s.start_time, s.end_time, s.type_code, s.type_name
                 FROM shifts s
                 INNER JOIN teams t ON t.id = s.team_id AND t.is_active = 1
                 WHERE s.id = :shift_id AND s.team_id = :team_id AND s.is_pool_open = 1
                ' . Database::forUpdateClause($this->database)
            );
            $query->execute(['shift_id' => $shiftId, 'team_id' => $teamId]);
            $shift = $query->fetch(PDO::FETCH_ASSOC);
            if (!$shift) {
                throw new RuntimeException('Dieser Dienst ist nicht mehr offen oder wurde bereits übernommen.');
            }

            $member = $this->database->prepare(
                "SELECT 1 FROM team_memberships tm
                 INNER JOIN users u ON u.id = tm.user_id AND u.is_active = 1
                 INNER JOIN teams t ON t.id = tm.team_id AND t.is_active = 1
                 INNER JOIN user_roles ur
                     ON ur.team_id = tm.team_id AND ur.user_id = tm.user_id
                    AND ur.role_key = 'employee'
                 WHERE tm.team_id = :team_id AND tm.user_id = :user_id
                   AND tm.is_active = 1
                 LIMIT 1"
            );
            $member->execute(['team_id' => $teamId, 'user_id' => $employeeUserId]);
            if ($member->fetchColumn() === false) {
                throw new RuntimeException('Du bist kein aktives Mitglied dieses Teams.');
            }

            $newStart = new DateTimeImmutable($shift['date_value'] . ' ' . $shift['start_time']);
            $newEnd = new DateTimeImmutable($shift['date_value'] . ' ' . $shift['end_time']);
            if ($newEnd <= $newStart) $newEnd = $newEnd->modify('+1 day');

            // Eine Selbstübernahme ist nicht möglich, wenn der Dienstzeitraum
            // einen gespeicherten Abwesenheitstag des Mitarbeiters berührt.
            $absenceCheck = $this->database->prepare(
                'SELECT 1 FROM team_absences
                 WHERE team_id = :team_id AND employee_user_id = :user_id
                   AND start_date <= :end_date AND end_date >= :start_date
                 LIMIT 1'
            );
            $absenceCheck->execute([
                'team_id' => $teamId,
                'user_id' => $employeeUserId,
                'start_date' => $newStart->format('Y-m-d'),
                'end_date' => $newEnd->format('Y-m-d'),
            ]);
            if ($absenceCheck->fetchColumn() !== false) {
                throw new RuntimeException('Du bist in diesem Zeitraum als abwesend eingetragen und kannst den Dienst nicht selbst übernehmen. Bitte wende dich an die Teamleitung.');
            }

            $overlap = $this->database->prepare(
                'SELECT date_value, start_time, end_time
                 FROM shifts
                 WHERE team_id = :team_id AND employee_user_id = :user_id
                   AND date_value BETWEEN :from_date AND :until_date'
            );
            $overlap->execute([
                'team_id' => $teamId, 'user_id' => $employeeUserId,
                'from_date' => (new DateTimeImmutable($shift['date_value']))->modify('-1 day')->format('Y-m-d'),
                'until_date' => (new DateTimeImmutable($shift['date_value']))->modify('+1 day')->format('Y-m-d'),
            ]);
            foreach ($overlap->fetchAll(PDO::FETCH_ASSOC) as $existing) {
                $oldStart = new DateTimeImmutable($existing['date_value'] . ' ' . $existing['start_time']);
                $oldEnd = new DateTimeImmutable($existing['date_value'] . ' ' . $existing['end_time']);
                if ($oldEnd <= $oldStart) $oldEnd = $oldEnd->modify('+1 day');
                if ($newStart < $oldEnd && $newEnd > $oldStart) {
                    throw new RuntimeException('Du hast zu dieser Zeit bereits einen anderen Dienst.');
                }
            }

            $update = $this->database->prepare(
                'UPDATE shifts
                 SET employee_id = :legacy_id, employee_user_id = :user_id, is_pool_open = 0
                 WHERE id = :shift_id AND team_id = :team_id AND is_pool_open = 1'
            );
            $update->execute([
                'legacy_id' => 'user-' . $employeeUserId, 'user_id' => $employeeUserId,
                'shift_id' => $shiftId, 'team_id' => $teamId,
            ]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Der Dienst wurde zwischenzeitlich bereits übernommen.');
            }

            $this->writeAudit($teamId, $employeeUserId, 'pool_shift.claimed', $shiftId, [
                'date' => $shift['date_value'], 'type' => $shift['type_code'],
            ]);
            (new ScheduleChangeService($this->database))->record(
                $teamId, $employeeUserId, (string) $shift['date_value'], 'assignment_changed',
                ['date' => $shift['date_value'], 'start' => substr((string) $shift['start_time'], 0, 5),
                 'end' => substr((string) $shift['end_time'], 0, 5), 'typeCode' => (string) $shift['type_code'],
                 'typeName' => (string) ($shift['type_name'] ?? ''), 'employeeId' => null, 'isPoolOpen' => true],
                ['date' => $shift['date_value'], 'start' => substr((string) $shift['start_time'], 0, 5),
                 'end' => substr((string) $shift['end_time'], 0, 5), 'typeCode' => (string) $shift['type_code'],
                 'typeName' => (string) ($shift['type_name'] ?? ''), 'employeeId' => $employeeUserId, 'isPoolOpen' => false],
                $shiftId
            );
            $this->resetFinishedMonthAfterChange($teamId, $employeeUserId, $shift['date_value']);
            Database::commit($this->database);
            return ['shift_id' => $shiftId, 'employee_id' => $employeeUserId, 'is_pool_open' => false];
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /**
     * Weist einen offenen Pooldienst durch die Teamleitung einem Teammitglied zu.
     * Die Prüfung entspricht der Selbstbelegung, wird aber durch die Teamleitung ausgelöst.
     */
    public function assignOpenShift(int $teamId, int $actorUserId, int $shiftId, int $memberUserId): array
    {
        Database::beginTransaction($this->database);
        try {
            $query = $this->database->prepare(
                'SELECT s.id, s.date_value, s.start_time, s.end_time, s.type_code, s.type_name
                 FROM shifts s
                 INNER JOIN teams t ON t.id = s.team_id AND t.is_active = 1
                 WHERE s.id = :shift_id AND s.team_id = :team_id AND s.is_pool_open = 1
                ' . Database::forUpdateClause($this->database)
            );
            $query->execute(['shift_id' => $shiftId, 'team_id' => $teamId]);
            $shift = $query->fetch(PDO::FETCH_ASSOC);
            if (!$shift) throw new RuntimeException('Dieser Pooldienst ist nicht mehr offen.');

            $member = $this->database->prepare(
                'SELECT 1 FROM team_memberships tm
                 INNER JOIN users u ON u.id = tm.user_id AND u.is_active = 1
                 INNER JOIN teams t ON t.id = tm.team_id AND t.is_active = 1
                 INNER JOIN user_roles ur ON ur.user_id = tm.user_id AND ur.team_id = tm.team_id
                 WHERE tm.team_id = :team_id AND tm.user_id = :user_id
                   AND tm.is_active = 1 AND ur.role_key = \'employee\'
                 LIMIT 1'
            );
            $member->execute(['team_id' => $teamId, 'user_id' => $memberUserId]);
            if ($member->fetchColumn() === false) {
                throw new RuntimeException('Der ausgewählte Mitarbeiter gehört nicht aktiv zu diesem Team.');
            }

            $newStart = new DateTimeImmutable($shift['date_value'] . ' ' . $shift['start_time']);
            $newEnd = new DateTimeImmutable($shift['date_value'] . ' ' . $shift['end_time']);
            if ($newEnd <= $newStart) $newEnd = $newEnd->modify('+1 day');
            $overlap = $this->database->prepare(
                'SELECT date_value, start_time, end_time
                 FROM shifts
                 WHERE team_id = :team_id AND employee_user_id = :user_id
                   AND date_value BETWEEN :from_date AND :until_date'
            );
            $date = new DateTimeImmutable($shift['date_value']);
            $overlap->execute([
                'team_id' => $teamId, 'user_id' => $memberUserId,
                'from_date' => $date->modify('-1 day')->format('Y-m-d'),
                'until_date' => $date->modify('+1 day')->format('Y-m-d'),
            ]);
            foreach ($overlap->fetchAll(PDO::FETCH_ASSOC) as $existing) {
                $oldStart = new DateTimeImmutable($existing['date_value'] . ' ' . $existing['start_time']);
                $oldEnd = new DateTimeImmutable($existing['date_value'] . ' ' . $existing['end_time']);
                if ($oldEnd <= $oldStart) $oldEnd = $oldEnd->modify('+1 day');
                if ($newStart < $oldEnd && $newEnd > $oldStart) {
                    throw new RuntimeException('Der ausgewählte Mitarbeiter ist zu dieser Zeit bereits eingeteilt.');
                }
            }

            $update = $this->database->prepare(
                'UPDATE shifts SET employee_id = :legacy_id, employee_user_id = :user_id, is_pool_open = 0
                 WHERE id = :shift_id AND team_id = :team_id AND is_pool_open = 1'
            );
            $update->execute([
                'legacy_id' => 'user-' . $memberUserId, 'user_id' => $memberUserId,
                'shift_id' => $shiftId, 'team_id' => $teamId,
            ]);
            if ($update->rowCount() !== 1) throw new RuntimeException('Der Dienst konnte nicht zugewiesen werden.');

            $this->writeAudit($teamId, $actorUserId, 'pool_shift.assigned_by_team_lead', $shiftId, [
                'date' => $shift['date_value'], 'type' => $shift['type_code'],
                'employee_user_id' => $memberUserId,
            ]);
            (new ScheduleChangeService($this->database))->record(
                $teamId, $actorUserId, (string) $shift['date_value'], 'assignment_changed',
                ['date' => $shift['date_value'], 'start' => substr((string) $shift['start_time'], 0, 5),
                 'end' => substr((string) $shift['end_time'], 0, 5), 'typeCode' => (string) $shift['type_code'],
                 'typeName' => (string) ($shift['type_name'] ?? ''), 'employeeId' => null, 'isPoolOpen' => true],
                ['date' => $shift['date_value'], 'start' => substr((string) $shift['start_time'], 0, 5),
                 'end' => substr((string) $shift['end_time'], 0, 5), 'typeCode' => (string) $shift['type_code'],
                 'typeName' => (string) ($shift['type_name'] ?? ''), 'employeeId' => $memberUserId, 'isPoolOpen' => false],
                $shiftId
            );
            $this->resetFinishedMonthAfterChange($teamId, $actorUserId, $shift['date_value']);
            Database::commit($this->database);
            return ['shift_id' => $shiftId, 'employee_id' => $memberUserId, 'is_pool_open' => false];
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /**
     * Hebt die Mitarbeiterzuordnung eines bereits übernommenen Pooldienstes auf.
     * Der Dienst bleibt mit Datum und Uhrzeit bestehen und wird wieder offen.
     * Nur Pooldienste des angegebenen Teams können auf diese Weise freigegeben werden.
     *
     * @return array{shift_id:int,previous_employee_id:int,is_pool_open:bool}
     */
    public function releaseAssignedShift(int $teamId, int $actorUserId, int $shiftId): array
    {
        Database::beginTransaction($this->database);
        try {
            // Der Datensatz wird gesperrt, damit eine gleichzeitige Änderung nicht verloren geht.
            $query = $this->database->prepare(
                "SELECT s.id, s.date_value, s.start_time, s.end_time, s.type_code, s.type_name, s.employee_user_id,
                        u.display_name AS employee_name"
                 FROM shifts s
                 INNER JOIN teams t ON t.id = s.team_id
                 LEFT JOIN users u ON u.id = s.employee_user_id
                 WHERE s.id = :shift_id
                   AND s.team_id = :team_id
                   AND t.is_active = 1
                   AND t.schedule_model = 'pool'
                   AND s.is_pool_open = 0
                   AND s.employee_user_id IS NOT NULL
                   AND s.type_code IN ('FD', 'SD', 'ND', 'FD-WE', 'SD-WE', 'ND-WE')
                " . Database::forUpdateClause($this->database)
            );
            $query->execute(['shift_id' => $shiftId, 'team_id' => $teamId]);
            $shift = $query->fetch(PDO::FETCH_ASSOC);
            if (!$shift) {
                throw new RuntimeException('Der Dienst ist nicht mehr einem Mitarbeiter zugeordnet oder gehört nicht zu diesem Poolteam.');
            }

            // Nur die Zuordnung wird entfernt. Der Pooldienst selbst bleibt erhalten.
            $update = $this->database->prepare(
                "UPDATE shifts
                 SET employee_id = 'pool', employee_user_id = NULL, is_pool_open = 1
                 WHERE id = :shift_id AND team_id = :team_id AND is_pool_open = 0"
            );
            $update->execute(['shift_id' => $shiftId, 'team_id' => $teamId]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Die Dienstzuordnung konnte nicht aufgehoben werden.');
            }

            $this->writeAudit($teamId, $actorUserId, 'pool_shift.released_by_team_lead', $shiftId, [
                'date' => $shift['date_value'],
                'type' => $shift['type_code'],
                'previous_employee_user_id' => (int) $shift['employee_user_id'],
                'previous_employee_name' => (string) ($shift['employee_name'] ?? ''),
            ]);
            (new ScheduleChangeService($this->database))->record(
                $teamId, $actorUserId, (string) $shift['date_value'], 'assignment_changed',
                ['date' => $shift['date_value'], 'start' => substr((string) $shift['start_time'], 0, 5),
                 'end' => substr((string) $shift['end_time'], 0, 5), 'typeCode' => (string) $shift['type_code'],
                 'typeName' => (string) ($shift['type_name'] ?? ''), 'employeeId' => (int) $shift['employee_user_id'],
                 'employeeName' => (string) ($shift['employee_name'] ?? ''), 'isPoolOpen' => false],
                ['date' => $shift['date_value'], 'start' => substr((string) $shift['start_time'], 0, 5),
                 'end' => substr((string) $shift['end_time'], 0, 5), 'typeCode' => (string) $shift['type_code'],
                 'typeName' => (string) ($shift['type_name'] ?? ''), 'employeeId' => null, 'isPoolOpen' => true],
                $shiftId
            );
            $this->resetFinishedMonthAfterChange($teamId, $actorUserId, $shift['date_value']);
            Database::commit($this->database);

            return [
                'shift_id' => $shiftId,
                'previous_employee_id' => (int) $shift['employee_user_id'],
                'is_pool_open' => true,
            ];
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /**
     * Setzt einen bereits veröffentlichten Monat nach einer Pooländerung zurück auf Bearbeitung.
     * So bleibt der Monatsstatus auch bei Selbstbelegung und Teamleiter-Eingriff konsistent.
     */
    private function resetFinishedMonthAfterChange(int $teamId, int $actorUserId, string $date): void
    {
        $month = substr($date, 0, 7);
        $update = $this->database->prepare(
            "UPDATE monthly_plan_statuses
             SET status = 'bearbeitung', updated_by = :actor_id
             WHERE team_id = :team_id AND month_key = :month_key AND status = 'fertig'"
        );
        $update->execute(['actor_id' => $actorUserId, 'team_id' => $teamId, 'month_key' => $month]);
        if ($update->rowCount() !== 1) return;

        $identity = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id LIMIT 1');
        $identity->execute(['id' => $actorUserId]);
        $actor = $identity->fetch(PDO::FETCH_ASSOC) ?: ['display_name' => 'Unbekannt', 'email' => ''];
        $audit = $this->database->prepare(
            "INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                 object_type, object_id, metadata_json)
             VALUES (:team_id, :actor_id, :actor_name, :actor_email, 'month_plan.status_changed',
                     'month_plan', :month_key, :metadata)"
        );
        $audit->execute([
            'team_id' => $teamId, 'actor_id' => $actorUserId,
            'actor_name' => $actor['display_name'], 'actor_email' => $actor['email'],
            'month_key' => $month,
            'metadata' => json_encode([
                'from' => 'fertig', 'to' => 'bearbeitung',
                'reason' => 'pool_shift_changed',
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    /** Schreibt den Poolvorgang in das teambezogene Audit-Protokoll. */
    private function writeAudit(int $teamId, int $actorUserId, string $event, int $shiftId, array $metadata): void
    {
        $identity = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id LIMIT 1');
        $identity->execute(['id' => $actorUserId]);
        $actor = $identity->fetch(PDO::FETCH_ASSOC) ?: ['display_name' => 'Unbekannt', 'email' => ''];
        $audit = $this->database->prepare(
            'INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                 object_type, object_id, metadata_json)
             VALUES (:team_id, :actor_id, :actor_name, :actor_email, :event_type,
                     \'shift\', :object_id, :metadata)'
        );
        $audit->execute([
            'team_id' => $teamId, 'actor_id' => $actorUserId,
            'actor_name' => $actor['display_name'], 'actor_email' => $actor['email'],
            'event_type' => $event, 'object_id' => (string) $shiftId,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
        ]);
    }
}
