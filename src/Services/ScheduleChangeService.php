<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Speichert nachvollziehbare Änderungen an bereits veröffentlichten Dienstplänen.
 * Die Historie ist bewusst vom Audit-Protokoll getrennt: Sie dient der fachlichen
 * Information von Beschäftigten und Teamleitungen und enthält nur Dienstangaben.
 */
final class ScheduleChangeService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Legt nur dann einen Änderungseintrag an, wenn der Monat mindestens einmal
     * veröffentlicht wurde. Die Markierung bleibt auch nach dem Wiederöffnen erhalten.
     *
     * @param array<string,mixed>|null $before Vorheriger Dienst-Schnappschuss.
     * @param array<string,mixed>|null $after Neuer Dienst-Schnappschuss.
     */
    public function record(
        int $teamId,
        int $actorUserId,
        string $date,
        string $changeType,
        ?array $before,
        ?array $after,
        ?int $shiftId = null
    ): void {
        $month = substr($date, 0, 7);
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])-[0-3]\d$/D', $date)
            || !in_array($changeType, ['created', 'deleted', 'assignment_changed'], true)) {
            throw new RuntimeException('Die Dienstplanänderung konnte nicht zugeordnet werden.');
        }

        $published = $this->database->prepare(
            'SELECT status, published_at FROM monthly_plan_statuses
             WHERE team_id = :team_id AND month_key = :month_key LIMIT 1'
        );
        $published->execute(['team_id' => $teamId, 'month_key' => $month]);
        $monthStatus = $published->fetch(PDO::FETCH_ASSOC);
        if (!$monthStatus
            || $monthStatus['published_at'] === null
            || !in_array((string) $monthStatus['status'], ['fertig', 'bearbeitung'], true)) {
            // Erst nach der ersten Fertigstellung wird eine fachliche Änderungshistorie
            // geführt. Frei und Tausch bleiben ausschließlich in ihren Vorgangstabellen.
            return;
        }

        $oldEmployee = isset($before['employeeId']) && is_numeric($before['employeeId'])
            ? (int) $before['employeeId'] : null;
        $newEmployee = isset($after['employeeId']) && is_numeric($after['employeeId'])
            ? (int) $after['employeeId'] : null;
        $snapshot = static function (?array $values): ?string {
            if ($values === null) return null;
            $allowed = ['date', 'start', 'end', 'typeCode', 'typeName', 'employeeId', 'employeeName', 'isPoolOpen'];
            $clean = [];
            foreach ($allowed as $key) {
                if (array_key_exists($key, $values)) $clean[$key] = $values[$key];
            }
            return json_encode($clean, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        };

        $insert = $this->database->prepare(
            'INSERT INTO schedule_changes
                (team_id, month_key, shift_id, change_type, old_values_json, new_values_json, changed_by)
             VALUES
                (:team_id, :month_key, :shift_id, :change_type, :old_values, :new_values, :changed_by)'
        );
        $insert->execute([
            'team_id' => $teamId,
            'month_key' => $month,
            'shift_id' => $shiftId,
            'change_type' => $changeType,
            'old_values' => $snapshot($before),
            'new_values' => $snapshot($after),
            'changed_by' => $actorUserId,
        ]);
        $changeId = (int) $this->database->lastInsertId();

        // Bei einer Neuzuordnung werden sowohl bisherige als auch neue Beschäftigte informiert.
        $recipients = array_values(array_unique(array_filter([$oldEmployee, $newEmployee], static fn ($id) => $id !== null && $id > 0)));
        if ($recipients) {
            $recipientInsert = $this->database->prepare(
                'INSERT INTO schedule_change_recipients (change_id, employee_user_id)
                 VALUES (:change_id, :employee_user_id)'
            );
            foreach ($recipients as $recipientId) {
                $recipientInsert->execute(['change_id' => $changeId, 'employee_user_id' => $recipientId]);
            }
        }

        // Die erste tatsächliche Änderung nach Veröffentlichung öffnet den Monat.
        // Da alle Aufrufer innerhalb ihrer Fachtransaktion arbeiten, werden Änderung,
        // Statuswechsel und Audit-Eintrag gemeinsam bestätigt oder zurückgerollt.
        if ((string) $monthStatus['status'] === 'fertig') {
            $reopen = $this->database->prepare(
                "UPDATE monthly_plan_statuses
                 SET status = 'bearbeitung', updated_by = :actor_id
                 WHERE team_id = :team_id AND month_key = :month_key AND status = 'fertig'"
            );
            $reopen->execute([
                'actor_id' => $actorUserId,
                'team_id' => $teamId,
                'month_key' => $month,
            ]);
            if ($reopen->rowCount() === 1) {
                $actorQuery = $this->database->prepare(
                    'SELECT display_name, email FROM users WHERE id = :id LIMIT 1'
                );
                $actorQuery->execute(['id' => $actorUserId]);
                $actor = $actorQuery->fetch(PDO::FETCH_ASSOC) ?: ['display_name' => 'Unbekannt', 'email' => ''];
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
                        'reason' => 'schedule_changed_after_completion',
                    ], JSON_THROW_ON_ERROR),
                ]);
            }
        }
    }

    /** Liefert ausschließlich Änderungen an eigenen Diensten. */
    public function listForEmployee(int $teamId, int $employeeUserId, int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $query = $this->database->prepare(
            'SELECT c.id, c.month_key, c.change_type, c.old_values_json, c.new_values_json,
                    c.changed_at, u.display_name AS actor_name
             FROM schedule_changes c
             INNER JOIN schedule_change_recipients r ON r.change_id = c.id
             LEFT JOIN users u ON u.id = c.changed_by
             WHERE c.team_id = :team_id AND r.employee_user_id = :employee_id
             ORDER BY c.changed_at DESC, c.id DESC
             LIMIT ' . $limit
        );
        $query->execute(['team_id' => $teamId, 'employee_id' => $employeeUserId]);
        return $this->mapRows($query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Liefert die getrennte, teamweite Historie ausschließlich an Teamleitungen. */
    public function listForTeam(int $teamId, int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        $query = $this->database->prepare(
            'SELECT c.id, c.month_key, c.change_type, c.old_values_json, c.new_values_json,
                    c.changed_at, u.display_name AS actor_name,
                    (SELECT GROUP_CONCAT(u2.display_name)
                     FROM schedule_change_recipients r2
                     INNER JOIN users u2 ON u2.id = r2.employee_user_id
                     WHERE r2.change_id = c.id) AS affected_names
             FROM schedule_changes c
             LEFT JOIN users u ON u.id = c.changed_by
             WHERE c.team_id = :team_id
             ORDER BY c.changed_at DESC, c.id DESC
             LIMIT ' . $limit
        );
        $query->execute(['team_id' => $teamId]);
        return $this->mapRows($query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Dekodiert die beiden datensparsamen Dienst-Schnappschüsse. */
    private function mapRows(array $rows): array
    {
        return array_map(static function (array $row): array {
            $old = is_string($row['old_values_json'] ?? null)
                ? json_decode($row['old_values_json'], true) : null;
            $new = is_string($row['new_values_json'] ?? null)
                ? json_decode($row['new_values_json'], true) : null;
            return [
                'id' => (string) $row['id'],
                'month' => (string) $row['month_key'],
                'changeType' => (string) $row['change_type'],
                'old' => is_array($old) ? $old : null,
                'new' => is_array($new) ? $new : null,
                'changedAt' => (string) $row['changed_at'],
                'changedBy' => (string) ($row['actor_name'] ?? 'Unbekannt'),
                'affectedEmployees' => (string) ($row['affected_names'] ?? ''),
            ];
        }, $rows);
    }
}
