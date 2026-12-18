<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

use PDO;
use RuntimeException;

/**
 * Verwaltet den Freigabestatus eines Dienstplans unabhängig für jeden Teammonat.
 */
final class MonthPlanService
{
    private const ALLOWED_STATUSES = ['entwurf', 'bearbeitung', 'fertig'];

    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Liefert den Status eines Monats. Nicht gespeicherte Monate beginnen als Entwurf.
     *
     * @return array{month:string,status:string,updated_at:?string}
     */
    public function getStatus(int $teamId, string $month): array
    {
        $this->validateMonth($month);
        $query = $this->database->prepare(
            'SELECT status, published_at, updated_at FROM monthly_plan_statuses
             WHERE team_id = :team_id AND month_key = :month_key LIMIT 1'
        );
        $query->execute(['team_id' => $teamId, 'month_key' => $month]);
        $row = $query->fetch(PDO::FETCH_ASSOC);

        return [
            'month' => $month,
            'status' => $row ? (string) $row['status'] : 'entwurf',
            'updated_at' => $row ? (string) $row['updated_at'] : null,
            'published_at' => $row && $row['published_at'] !== null ? (string) $row['published_at'] : null,
        ];
    }

    /**
     * Setzt den Monatsstatus und protokolliert tatsächliche Statuswechsel.
     *
     * @return array{month:string,status:string,updated_at:?string,notification_queued:bool}
     */
    public function setStatus(int $teamId, int $actorUserId, string $month, string $status): array
    {
        $this->validateMonth($month);
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new RuntimeException('Der gewählte Planstatus ist ungültig.');
        }

        $changed = false;
        Database::beginTransaction($this->database);
        try {
            $current = $this->getStatus($teamId, $month);
            if ($current['status'] !== $status) {
                $changed = true;
                $actorQuery = $this->database->prepare(
                    'SELECT display_name, email FROM users WHERE id = :id LIMIT 1'
                );
                $actorQuery->execute(['id' => $actorUserId]);
                $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
                if (!$actor) {
                    throw new RuntimeException('Die angemeldete Teamleitung wurde nicht gefunden.');
                }

                // Die Konfliktklausel unterscheidet sich zwischen MySQL/MariaDB und SQLite.
                $saveSql = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? 'INSERT INTO monthly_plan_statuses (team_id, month_key, status, published_at, updated_by)
                       VALUES (:team_id, :month_key, :status, CASE WHEN :status_check = \'fertig\' THEN CURRENT_TIMESTAMP ELSE NULL END, :updated_by)
                       ON CONFLICT(team_id, month_key) DO UPDATE SET
                           status = excluded.status,
                           published_at = CASE WHEN excluded.status = \'fertig\' THEN COALESCE(monthly_plan_statuses.published_at, CURRENT_TIMESTAMP) ELSE monthly_plan_statuses.published_at END,
                           updated_by = excluded.updated_by'
                    : 'INSERT INTO monthly_plan_statuses (team_id, month_key, status, published_at, updated_by)
                       VALUES (:team_id, :month_key, :status, CASE WHEN :status_check = \'fertig\' THEN CURRENT_TIMESTAMP ELSE NULL END, :updated_by)
                       ON DUPLICATE KEY UPDATE
                           published_at = CASE WHEN VALUES(status) = \'fertig\' THEN COALESCE(published_at, CURRENT_TIMESTAMP) ELSE published_at END,
                           status = VALUES(status), updated_by = VALUES(updated_by)';
                $save = $this->database->prepare($saveSql);
                $save->execute([
                    'team_id' => $teamId,
                    'month_key' => $month,
                    'status' => $status,
                    'status_check' => $status,
                    'updated_by' => $actorUserId,
                ]);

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
                    'actor_name' => $actor['display_name'],
                    'actor_email' => $actor['email'],
                    'month_key' => $month,
                    'metadata' => json_encode([
                        'from' => $current['status'],
                        'to' => $status,
                    ], JSON_THROW_ON_ERROR),
                ]);
            }
            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }

        $result = $this->getStatus($teamId, $month);
        $notificationQueued = true;
        if ($changed) {
            // Benachrichtigung erst nach erfolgreichem Commit versenden.
            $notificationQueued = (new NtfyNotificationService($this->database))
                ->sendPlanStatus($teamId, $month, $status);
        }
        $result['notification_queued'] = $notificationQueued;
        return $result;
    }

    /**
     * Öffnet einen veröffentlichten Monat nach einer tatsächlichen Dienständerung.
     * Entwürfe und bereits bearbeitete Monate bleiben unverändert; der Statuswechsel
     * wird genau einmal zentral im Audit-Protokoll festgehalten.
     *
     * Aufrufer führen diese Methode innerhalb ihrer bestehenden Fachtransaktion aus.
     */
    public function reopenAfterChange(int $teamId, int $actorUserId, string $month, string $reason): bool
    {
        $this->validateMonth($month);
        $update = $this->database->prepare(
            "UPDATE monthly_plan_statuses
             SET status = 'bearbeitung', updated_by = :actor_id
             WHERE team_id = :team_id AND month_key = :month_key AND status = 'fertig'"
        );
        $update->execute([
            'actor_id' => $actorUserId,
            'team_id' => $teamId,
            'month_key' => $month,
        ]);
        if ($update->rowCount() !== 1) {
            return false;
        }

        $identity = $this->database->prepare(
            'SELECT display_name, email FROM users WHERE id = :id LIMIT 1'
        );
        $identity->execute(['id' => $actorUserId]);
        $actor = $identity->fetch(PDO::FETCH_ASSOC) ?: ['display_name' => 'Unbekannt', 'email' => ''];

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
            'actor_name' => $actor['display_name'],
            'actor_email' => $actor['email'],
            'month_key' => $month,
            'metadata' => json_encode([
                'from' => 'fertig',
                'to' => 'bearbeitung',
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR),
        ]);
        return true;
    }

    /**
     * Prüft das Format YYYY-MM, damit Statuswerte nicht versehentlich falsch zugeordnet werden.
     */
    private function validateMonth(string $month): void
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new RuntimeException('Der ausgewählte Monat ist ungültig.');
        }
    }
}
