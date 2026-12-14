<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Stellt die Änderungsübersicht aus dem vorhandenen Audit-Protokoll bereit.
 *
 * Es gibt bewusst keine zweite Historientabelle: Frei- und Tauschvorgänge
 * bleiben in ihren jeweiligen Tabellen; tatsächliche Dienständerungen werden
 * als shift.created bzw. shift.deleted in audit_events protokolliert.
 */
final class ScheduleChangeService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Protokolliert einen tatsächlichen Dienstwechsel nur für Monate, die bereits
     * veröffentlicht wurden und sich noch im Status Fertig/Bearbeitung befinden.
     *
     * @param array<string,mixed>|null $before Vorheriger Dienst-Schnappschuss.
     * @param array<string,mixed>|null $after Neuer Dienst-Schnappschuss.
     * @param array<string,mixed> $context Zusätzlicher Vorgangsbezug, z. B. Frei/Tausch-ID.
     */
    public function record(
        int $teamId,
        int $actorUserId,
        string $date,
        string $changeType,
        ?array $before,
        ?array $after,
        ?int $shiftId = null,
        array $context = []
    ): void {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])-[0-3]\d$/D', $date)
            || !in_array($changeType, ['created', 'deleted', 'assignment_changed'], true)) {
            throw new RuntimeException('Die Dienstplanänderung konnte nicht zugeordnet werden.');
        }

        $month = substr($date, 0, 7);
        $statusQuery = $this->database->prepare(
            'SELECT status, published_at FROM monthly_plan_statuses
             WHERE team_id = :team_id AND month_key = :month_key LIMIT 1'
        );
        $statusQuery->execute(['team_id' => $teamId, 'month_key' => $month]);
        $monthStatus = $statusQuery->fetch(PDO::FETCH_ASSOC);
        if (!$monthStatus || $monthStatus['published_at'] === null
            || !in_array((string) $monthStatus['status'], ['fertig', 'bearbeitung'], true)) {
            return;
        }

        $events = [];
        if ($changeType === 'created' && $after !== null) {
            $events[] = ['shift.created', $after];
        } elseif ($changeType === 'deleted' && $before !== null) {
            $events[] = ['shift.deleted', $before];
        } elseif ($changeType === 'assignment_changed') {
            if ($before !== null && !empty($before['employeeId'])) {
                $events[] = ['shift.deleted', $before];
            }
            if ($after !== null && !empty($after['employeeId'])) {
                $events[] = ['shift.created', $after];
            }
        }

        foreach ($events as [$eventType, $snapshot]) {
            $employeeId = isset($snapshot['employeeId']) && is_numeric($snapshot['employeeId'])
                ? (int) $snapshot['employeeId'] : null;
            $subject = ['display_name' => null, 'email' => null];
            if ($employeeId !== null && $employeeId > 0) {
                $subjectQuery = $this->database->prepare(
                    'SELECT display_name, email FROM users WHERE id = :id LIMIT 1'
                );
                $subjectQuery->execute(['id' => $employeeId]);
                $subject = $subjectQuery->fetch(PDO::FETCH_ASSOC) ?: $subject;
            }

            $actorQuery = $this->database->prepare(
                'SELECT display_name, email FROM users WHERE id = :id LIMIT 1'
            );
            $actorQuery->execute(['id' => $actorUserId]);
            $actor = $actorQuery->fetch(PDO::FETCH_ASSOC) ?: ['display_name' => 'Unbekannt', 'email' => ''];

            $metadata = [
                'employee_user_id' => $employeeId,
                'date' => (string) ($snapshot['date'] ?? $date),
                'start' => (string) ($snapshot['start'] ?? ''),
                'end' => (string) ($snapshot['end'] ?? ''),
                'typeCode' => (string) ($snapshot['typeCode'] ?? ''),
                'typeName' => (string) ($snapshot['typeName'] ?? ''),
                'isPoolOpen' => (bool) ($snapshot['isPoolOpen'] ?? false),
            ];
            if ($context) {
                $metadata['context'] = $context;
            }

            $insert = $this->database->prepare(
                'INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, subject_display_name, subject_email, metadata_json)
                 VALUES
                    (:team_id, :actor_id, :actor_name, :actor_email, :event_type,
                     \'shift\', :object_id, :subject_name, :subject_email, :metadata)'
            );
            $insert->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'event_type' => $eventType,
                'object_id' => $shiftId !== null ? (string) $shiftId : null,
                'subject_name' => $subject['display_name'],
                'subject_email' => $subject['email'],
                'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    /** Liefert ausschließlich Änderungen an eigenen Diensten nach der Erstveröffentlichung. */
    public function listForEmployee(int $teamId, int $employeeUserId, int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $employeeExpression = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "CAST(json_extract(a.metadata_json, '$.employee_user_id') AS TEXT)"
            : "JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json, '$.employee_user_id'))";
        $query = $this->database->prepare(
            "SELECT a.id, a.event_type, a.metadata_json, a.occurred_at,
                    a.actor_display_name, a.subject_display_name, m.month_key
             FROM audit_events a
             INNER JOIN monthly_plan_statuses m
                ON m.team_id = a.team_id
               AND m.month_key = SUBSTRING(CAST(JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json, '$.date')) AS CHAR), 1, 7)
             WHERE a.team_id = :team_id
               AND a.event_type IN ('shift.created', 'shift.deleted')
               AND m.published_at IS NOT NULL
               AND a.occurred_at >= m.published_at
               AND {$employeeExpression} = :employee_id
             ORDER BY a.occurred_at DESC, a.id DESC
             LIMIT {$limit}"
        );
        if ($this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $sql = str_replace(
                "SUBSTRING(CAST(JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json, '$.date')) AS CHAR), 1, 7)",
                "substr(CAST(json_extract(a.metadata_json, '$.date') AS TEXT), 1, 7)",
                $query->queryString
            );
            $query = $this->database->prepare($sql);
        }
        $query->execute(['team_id' => $teamId, 'employee_id' => (string) $employeeUserId]);
        return $this->mapRows($query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Liefert die getrennte, teamweite Historie ausschließlich an Teamleitungen. */
    public function listForTeam(int $teamId, int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        $dateExpression = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "substr(CAST(json_extract(a.metadata_json, '$.date') AS TEXT), 1, 7)"
            : "SUBSTRING(CAST(JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json, '$.date')) AS CHAR), 1, 7)";
        $query = $this->database->prepare(
            "SELECT a.id, a.event_type, a.metadata_json, a.occurred_at,
                    a.actor_display_name, a.subject_display_name, m.month_key
             FROM audit_events a
             INNER JOIN monthly_plan_statuses m
                ON m.team_id = a.team_id AND m.month_key = {$dateExpression}
             WHERE a.team_id = :team_id
               AND a.event_type IN ('shift.created', 'shift.deleted')
               AND m.published_at IS NOT NULL
               AND a.occurred_at >= m.published_at
             ORDER BY a.occurred_at DESC, a.id DESC
             LIMIT {$limit}"
        );
        $query->execute(['team_id' => $teamId]);
        return $this->mapRows($query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Wandelt einzelne Audit-Ereignisse in die bisherige Anzeigeform um. */
    private function mapRows(array $rows): array
    {
        return array_map(static function (array $row): array {
            $metadata = is_string($row['metadata_json'] ?? null)
                ? json_decode($row['metadata_json'], true) : null;
            $metadata = is_array($metadata) ? $metadata : [];
            $created = ($row['event_type'] ?? '') === 'shift.created';
            $snapshot = [
                'date' => (string) ($metadata['date'] ?? ''),
                'start' => (string) ($metadata['start'] ?? ''),
                'end' => (string) ($metadata['end'] ?? ''),
                'typeCode' => (string) ($metadata['typeCode'] ?? ''),
                'typeName' => (string) ($metadata['typeName'] ?? ''),
                'employeeId' => isset($metadata['employee_user_id']) ? (int) $metadata['employee_user_id'] : null,
                'employeeName' => (string) ($row['subject_display_name'] ?? ''),
                'isPoolOpen' => (bool) ($metadata['isPoolOpen'] ?? false),
            ];
            return [
                'id' => (string) $row['id'],
                'month' => (string) $row['month_key'],
                'changeType' => $created ? 'created' : 'deleted',
                'old' => $created ? null : $snapshot,
                'new' => $created ? $snapshot : null,
                'changedAt' => (string) $row['occurred_at'],
                'changedBy' => (string) ($row['actor_display_name'] ?? 'Unbekannt'),
                'affectedEmployees' => (string) ($row['subject_display_name'] ?? ''),
            ];
        }, $rows);
    }
}
