<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Versionierte, teambezogene Sicherungen fertiger Monatsdienstpläne.
 *
 * Sicherungen werden niemals aktualisiert oder überschrieben. Ein geänderter,
 * erneut fertiggestellter Monat erhält eine neue Versionsnummer.
 */
final class PlanBackupService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Erstellt fehlende bzw. geänderte Sicherungsversionen aller fertigen Monate eines Jahres.
     *
     * @return array{created:int,unchanged:int,backups:array<int,array<string,mixed>>}
     */
    public function createYearBackups(int $teamId, int $actorUserId, int $year): array
    {
        $this->validateYear($year);
        $actor = $this->loadActor($actorUserId);
        $created = 0;
        $unchanged = 0;
        $createdRows = [];

        $this->database->beginTransaction();
        try {
            $statuses = $this->database->prepare(
                "SELECT month_key FROM monthly_plan_statuses
                 WHERE team_id = :team_id AND month_key >= :year_start
                   AND month_key <= :year_end AND status = 'fertig'
                 ORDER BY month_key"
            );
            $statuses->execute([
                'team_id' => $teamId,
                'year_start' => sprintf('%04d-01', $year),
                'year_end' => sprintf('%04d-12', $year),
            ]);

            foreach ($statuses->fetchAll(PDO::FETCH_COLUMN) as $monthValue) {
                $month = (string) $monthValue;
                $payload = $this->captureMonth($teamId, $month);
                $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                $hash = hash('sha256', $json);

                $latest = $this->database->prepare(
                    'SELECT version_no, snapshot_sha256 FROM plan_backups
                     WHERE team_id = :team_id AND month_key = :month_key
                     ORDER BY version_no DESC LIMIT 1'
                );
                $latest->execute(['team_id' => $teamId, 'month_key' => $month]);
                $previous = $latest->fetch(PDO::FETCH_ASSOC);
                if ($previous && hash_equals((string) $previous['snapshot_sha256'], $hash)) {
                    $unchanged++;
                    continue;
                }

                $version = $previous ? ((int) $previous['version_no'] + 1) : 1;
                $insert = $this->database->prepare(
                    'INSERT INTO plan_backups
                        (team_id, month_key, version_no, snapshot_json, snapshot_sha256,
                         created_by, actor_display_name, actor_email)
                     VALUES
                        (:team_id, :month_key, :version_no, :snapshot_json, :snapshot_sha256,
                         :created_by, :actor_display_name, :actor_email)'
                );
                $insert->execute([
                    'team_id' => $teamId,
                    'month_key' => $month,
                    'version_no' => $version,
                    'snapshot_json' => $json,
                    'snapshot_sha256' => $hash,
                    'created_by' => $actorUserId,
                    'actor_display_name' => $actor['display_name'],
                    'actor_email' => $actor['email'],
                ]);
                $backupId = (int) $this->database->lastInsertId();

                $this->writeAuditEvent($teamId, $actorUserId, $actor, 'Gesichert', $backupId, [
                    'month' => $month,
                    'version' => $version,
                    'snapshot_sha256' => $hash,
                    'shift_count' => count($payload['shifts']),
                    'actor_role' => 'Teamleitung',
                    'role_key' => 'team_lead',
                ]);

                $created++;
                $createdRows[] = [
                    'id' => $backupId,
                    'month' => $month,
                    'version' => $version,
                    'snapshot_sha256' => $hash,
                    'shift_count' => count($payload['shifts']),
                ];
            }

            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }

        return ['created' => $created, 'unchanged' => $unchanged, 'backups' => $createdRows];
    }

    /**
     * Liefert die Sicherungshistorie eines Teams und Jahres, ohne die Nutzdaten offenzulegen.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listYearBackups(int $teamId, int $year): array
    {
        $this->validateYear($year);
        $query = $this->database->prepare(
            'SELECT id, month_key, version_no, snapshot_sha256, created_by,
                    actor_display_name, actor_email, created_at
             FROM plan_backups
             WHERE team_id = :team_id AND month_key >= :year_start AND month_key <= :year_end
             ORDER BY month_key DESC, version_no DESC'
        );
        $query->execute([
            'team_id' => $teamId,
            'year_start' => sprintf('%04d-01', $year),
            'year_end' => sprintf('%04d-12', $year),
        ]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Stellt eine oder mehrere ausdrücklich ausgewählte Sicherungsversionen atomar wieder her.
     * Das Audit protokolliert die Aktion und den Zeitraum, nicht die wiederhergestellten Dienstdaten.
     *
     * @param list<int> $backupIds
     * @return array{months:list<string>,versions:list<int>,shift_count:int}
     */
    public function restoreMany(int $teamId, int $actorUserId, array $backupIds): array
    {
        if ($backupIds === [] || count($backupIds) > 12) {
            throw new RuntimeException('Bitte wähle mindestens eine und höchstens zwölf Sicherungen aus.');
        }
        $normalizedIds = [];
        foreach ($backupIds as $backupId) {
            if (!is_int($backupId) || $backupId < 1) {
                throw new RuntimeException('Die Auswahl enthält eine ungültige Sicherungs-ID.');
            }
            $normalizedIds[$backupId] = $backupId;
        }
        $backupIds = array_values($normalizedIds);

        $actor = $this->loadActor($actorUserId);
        $driver = (string) $this->database->getAttribute(PDO::ATTR_DRIVER_NAME);
        $restoredMonths = [];
        $versions = [];
        $totalShifts = 0;
        $seenMonths = [];
        $restoreYear = null;
        $backupDetails = [];

        $this->database->beginTransaction();
        try {
            $statusSql = $driver === 'sqlite'
                ? "INSERT INTO monthly_plan_statuses (team_id, month_key, status, published_at, updated_by)
                   VALUES (:team_id, :month_key, 'fertig', COALESCE(:published_at, CURRENT_TIMESTAMP), :updated_by)
                   ON CONFLICT(team_id, month_key) DO UPDATE SET
                     status = 'fertig', published_at = excluded.published_at, updated_by = excluded.updated_by"
                : "INSERT INTO monthly_plan_statuses (team_id, month_key, status, published_at, updated_by)
                   VALUES (:team_id, :month_key, 'fertig', COALESCE(:published_at, CURRENT_TIMESTAMP), :updated_by)
                   ON DUPLICATE KEY UPDATE status = 'fertig', published_at = VALUES(published_at), updated_by = VALUES(updated_by)";
            $statusStatement = $this->database->prepare($statusSql);

            foreach ($backupIds as $backupId) {
                $query = $this->database->prepare(
                    'SELECT id, team_id, month_key, version_no, snapshot_json, snapshot_sha256
                     FROM plan_backups WHERE id = :id AND team_id = :team_id LIMIT 1'
                );
                $query->execute(['id' => $backupId, 'team_id' => $teamId]);
                $backup = $query->fetch(PDO::FETCH_ASSOC);
                if (!$backup) {
                    throw new RuntimeException('Mindestens eine ausgewählte Sicherung wurde nicht gefunden oder gehört nicht zu diesem Team.');
                }

                $json = (string) $backup['snapshot_json'];
                $actualHash = hash('sha256', $json);
                if (!hash_equals((string) $backup['snapshot_sha256'], $actualHash)) {
                    throw new RuntimeException('Eine ausgewählte Sicherung ist beschädigt oder wurde nachträglich verändert. Die gesamte Wiederherstellung wurde abgebrochen.');
                }

                try {
                    $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    throw new RuntimeException('Eine ausgewählte Sicherung enthält unlesbare Daten. Die gesamte Wiederherstellung wurde abgebrochen.');
                }

                $month = (string) $backup['month_key'];
                if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)
                    || !is_array($payload)
                    || !is_array($payload['shifts'] ?? null)) {
                    throw new RuntimeException('Eine ausgewählte Sicherung hat ein ungültiges Format.');
                }
                if (isset($seenMonths[$month])) {
                    throw new RuntimeException('Pro Monat darf nur eine Sicherungsversion ausgewählt werden.');
                }
                $monthYear = substr($month, 0, 4);
                if ($restoreYear !== null && $restoreYear !== $monthYear) {
                    throw new RuntimeException('Eine gemeinsame Wiederherstellung ist nur innerhalb eines Kalenderjahres möglich.');
                }
                $restoreYear = $monthYear;
                $seenMonths[$month] = true;

                $startDate = $month . '-01';
                $endDate = (new \DateTimeImmutable($startDate))->modify('+1 month')->format('Y-m-d');

                // Offene Anträge und noch nicht umgesetzte Tausche verweisen auf konkrete Dienst-IDs.
                // Sie werden nicht Teil einer Planwiederherstellung und müssen vorher entschieden sein.
                $pendingFree = $this->database->prepare(
                    "SELECT COUNT(*) FROM free_requests
                     WHERE team_id = :team_id AND shift_date >= :start_date AND shift_date < :end_date
                       AND status = 'offen'"
                );
                $pendingFree->execute(['team_id' => $teamId, 'start_date' => $startDate, 'end_date' => $endDate]);
                $pendingSwaps = $this->database->prepare(
                    "SELECT COUNT(*) FROM shift_swap_offers
                     WHERE team_id = :team_id AND status IN ('offen', 'angenommen')
                       AND (
                         (offered_date >= :offered_start AND offered_date < :offered_end)
                         OR (recipient_date >= :recipient_start AND recipient_date < :recipient_end)
                       )"
                );
                $pendingSwaps->execute([
                    'team_id' => $teamId,
                    'offered_start' => $startDate,
                    'offered_end' => $endDate,
                    'recipient_start' => $startDate,
                    'recipient_end' => $endDate,
                ]);
                if ((int) $pendingFree->fetchColumn() > 0 || (int) $pendingSwaps->fetchColumn() > 0) {
                    throw new RuntimeException(
                        'Für mindestens einen ausgewählten Monat gibt es noch offene Frei-Anträge oder nicht umgesetzte Tauschangebote. Bitte entscheide diese Vorgänge zuerst und starte die Wiederherstellung danach erneut.'
                    );
                }

                $delete = $this->database->prepare(
                    'DELETE FROM shifts WHERE team_id = :team_id AND date_value >= :start_date AND date_value < :end_date'
                );
                $delete->execute(['team_id' => $teamId, 'start_date' => $startDate, 'end_date' => $endDate]);

                $insert = $this->database->prepare(
                    'INSERT INTO shifts
                        (id, team_id, employee_id, employee_user_id, is_pool_open, date_value,
                         start_time, end_time, type_code, type_name, note, created_by, created_at, updated_at)
                     VALUES
                        (:id, :team_id, :employee_id, :employee_user_id, :is_pool_open, :date_value,
                         :start_time, :end_time, :type_code, :type_name, :note, :created_by, :created_at, :updated_at)'
                );

                foreach ($payload['shifts'] as $shift) {
                    if (!is_array($shift)
                        || !isset($shift['id'], $shift['date_value'], $shift['employee_id'])
                        || !str_starts_with((string) $shift['date_value'], $month . '-')
                        || (int) ($shift['team_id'] ?? 0) !== $teamId) {
                        throw new RuntimeException('Eine Sicherung enthält einen ungültigen oder teamfremden Dienst.');
                    }
                    $insert->execute([
                        'id' => (int) $shift['id'],
                        'team_id' => $teamId,
                        'employee_id' => (string) $shift['employee_id'],
                        'employee_user_id' => ($shift['employee_user_id'] ?? null) !== null ? (int) $shift['employee_user_id'] : null,
                        'is_pool_open' => (int) ($shift['is_pool_open'] ?? 0),
                        'date_value' => (string) $shift['date_value'],
                        'start_time' => (string) $shift['start_time'],
                        'end_time' => (string) $shift['end_time'],
                        'type_code' => $shift['type_code'] ?? null,
                        'type_name' => $shift['type_name'] ?? null,
                        'note' => $shift['note'] ?? null,
                        'created_by' => ($shift['created_by'] ?? null) !== null ? (int) $shift['created_by'] : null,
                        'created_at' => (string) $shift['created_at'],
                        'updated_at' => (string) $shift['updated_at'],
                    ]);
                }

                $statusStatement->execute([
                    'team_id' => $teamId,
                    'month_key' => $month,
                    'published_at' => $payload['published_at'] ?? null,
                    'updated_by' => $actorUserId,
                ]);

                $backupDetails[] = [
                    'month' => $month,
                    'version' => (int) $backup['version_no'],
                    'backup_id' => $backupId,
                ];
                $totalShifts += count($payload['shifts']);
            }

            usort($backupDetails, static fn (array $a, array $b): int => strcmp($a['month'], $b['month']));
            $restoredMonths = array_column($backupDetails, 'month');
            $versions = array_column($backupDetails, 'version');
            $period = count($restoredMonths) === 1
                ? $restoredMonths[0]
                : $restoredMonths[0] . ' bis ' . $restoredMonths[count($restoredMonths) - 1];

            $this->writeAuditEvent($teamId, $actorUserId, $actor, 'Wiederhergestellt', $backupIds[0], [
                'period' => $period,
                'months' => $restoredMonths,
                'backup_versions' => $backupDetails,
                'actor_role' => 'Teamleitung',
                    'role_key' => 'team_lead',
            ]);

            $this->database->commit();
            return ['months' => $restoredMonths, 'versions' => $versions, 'shift_count' => $totalShifts];
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    /** Kompatibilitätsmethode für die Wiederherstellung einer einzelnen Sicherung. */
    public function restore(int $teamId, int $actorUserId, int $backupId): array
    {
        $result = $this->restoreMany($teamId, $actorUserId, [$backupId]);
        return [
            'month' => $result['months'][0],
            'version' => $result['versions'][0],
            'shift_count' => $result['shift_count'],
        ];
    }

    /** @return array{shifts:array<int,array<string,mixed>>,published_at:?string} */
    private function captureMonth(int $teamId, string $month): array
    {
        $statusQuery = $this->database->prepare(
            'SELECT published_at FROM monthly_plan_statuses WHERE team_id = :team_id AND month_key = :month_key LIMIT 1'
        );
        $statusQuery->execute(['team_id' => $teamId, 'month_key' => $month]);
        $publishedAt = $statusQuery->fetchColumn();
        $startDate = $month . '-01';
        $endDate = (new \DateTimeImmutable($startDate))->modify('+1 month')->format('Y-m-d');
        $query = $this->database->prepare(
            'SELECT id, team_id, employee_id, employee_user_id, is_pool_open, date_value,
                    start_time, end_time, type_code, type_name, note, created_by, created_at, updated_at
             FROM shifts
             WHERE team_id = :team_id AND date_value >= :start_date AND date_value < :end_date
             ORDER BY date_value, start_time, id'
        );
        $query->execute(['team_id' => $teamId, 'start_date' => $startDate, 'end_date' => $endDate]);
        return [
            'shifts' => $query->fetchAll(PDO::FETCH_ASSOC),
            'published_at' => $publishedAt === false || $publishedAt === null ? null : (string) $publishedAt,
        ];
    }

    private function currentMonthHash(int $teamId, string $month): string
    {
        $payload = $this->captureMonth($teamId, $month);
        return hash('sha256', json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }

    /** @return array{display_name:string,email:string} */
    private function loadActor(int $actorUserId): array
    {
        $query = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id LIMIT 1');
        $query->execute(['id' => $actorUserId]);
        $actor = $query->fetch(PDO::FETCH_ASSOC);
        if (!$actor) {
            throw new RuntimeException('Die angemeldete Teamleitung wurde nicht gefunden.');
        }
        return ['display_name' => (string) $actor['display_name'], 'email' => (string) $actor['email']];
    }

    /** @param array{display_name:string,email:string} $actor
     *  @param array<string,mixed> $metadata
     */
    private function writeAuditEvent(
        int $teamId,
        int $actorUserId,
        array $actor,
        string $eventType,
        int $backupId,
        array $metadata
    ): void {
        $query = $this->database->prepare(
            'INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                 object_type, object_id, metadata_json)
             VALUES
                (:team_id, :actor_id, :actor_name, :actor_email, :event_type,
                 :object_type, :object_id, :metadata)'
        );
        $query->execute([
            'team_id' => $teamId,
            'actor_id' => $actorUserId,
            'actor_name' => $actor['display_name'],
            'actor_email' => $actor['email'],
            'event_type' => $eventType,
            'object_type' => 'plan_backup',
            'object_id' => (string) $backupId,
            'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
    }

    private function validateYear(int $year): void
    {
        if ($year < 2000 || $year > 2200) {
            throw new RuntimeException('Das ausgewählte Kalenderjahr ist ungültig.');
        }
    }
}
