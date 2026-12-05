<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Verwaltet die teambezogenen Dienste dauerhaft in MySQL.
 *
 * In dieser ersten Datenbankstufe bleiben die bisherigen Demo-Mitarbeiterkennungen
 * erhalten. Die spätere Verknüpfung mit echten Benutzerkonten erfolgt separat.
 */
final class ShiftService
{
    public function __construct(private readonly PDO $database)
    {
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
            'SELECT id, date_value, employee_id, start_time, end_time,
                    type_code, type_name, note
             FROM shifts
             WHERE team_id = :team_id
               AND date_value BETWEEN :from_date AND :until_date
             ORDER BY date_value, start_time, id'
        );
        $statement->execute([
            'team_id' => $teamId,
            'from_date' => $from,
            'until_date' => $until,
        ]);

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'date' => (string) $row['date_value'],
            'employeeId' => (string) $row['employee_id'],
            'start' => substr((string) $row['start_time'], 0, 5),
            'end' => substr((string) $row['end_time'], 0, 5),
            'typeCode' => (string) ($row['type_code'] ?? ''),
            'typeName' => (string) ($row['type_name'] ?? ''),
            'note' => (string) ($row['note'] ?? ''),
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
        $employeeId = is_string($input['employeeId'] ?? null) ? trim($input['employeeId']) : '';
        $start = is_string($input['start'] ?? null) ? $input['start'] : '';
        $end = is_string($input['end'] ?? null) ? $input['end'] : '';
        $typeCode = is_string($input['typeCode'] ?? null) ? trim($input['typeCode']) : '';
        $typeName = is_string($input['typeName'] ?? null) ? trim($input['typeName']) : '';
        $note = is_string($input['note'] ?? null) ? trim($input['note']) : '';

        $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
            throw new RuntimeException('Bitte ein gültiges Dienst-Datum angeben.');
        }
        if ($employeeId === '' || strlen($employeeId) > 40) {
            throw new RuntimeException('Bitte einen Mitarbeiter auswählen.');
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
                    (team_id, employee_id, date_value, start_time, end_time,
                     type_code, type_name, note, created_by)
                 VALUES
                    (:team_id, :employee_id, :date_value, :start_time, :end_time,
                     :type_code, :type_name, :note, :created_by)'
            );
            $insert->execute([
                'team_id' => $teamId,
                'employee_id' => $employeeId,
                'date_value' => $date,
                'start_time' => $start . ':00',
                'end_time' => $end . ':00',
                'type_code' => $typeCode === '' ? null : $typeCode,
                'type_name' => $typeName === '' ? null : $typeName,
                'note' => $note === '' ? null : $note,
                'created_by' => $actorUserId,
            ]);
            $shiftId = (int) $this->database->lastInsertId();

            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, event_type, object_type, object_id, metadata_json)
                 VALUES
                    (:team_id, :actor_id, 'shift.created', 'shift', :object_id, :metadata)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'object_id' => (string) $shiftId,
                'metadata' => json_encode([
                    'date' => $date,
                    'employee_id' => $employeeId,
                ], JSON_THROW_ON_ERROR),
            ]);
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
            'employeeId' => $employeeId,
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

        $imported = 0;
        $skipped = 0;
        foreach ($legacyShifts as $legacyShift) {
            if (!is_array($legacyShift)) {
                $skipped++;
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
            $delete = $this->database->prepare(
                'DELETE FROM shifts WHERE id = :id AND team_id = :team_id'
            );
            $delete->execute(['id' => $shiftId, 'team_id' => $teamId]);
            if ($delete->rowCount() !== 1) {
                $this->database->rollBack();
                return false;
            }

            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, event_type, object_type, object_id)
                 VALUES
                    (:team_id, :actor_id, 'shift.deleted', 'shift', :object_id)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'object_id' => (string) $shiftId,
            ]);
            $this->database->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }
}
