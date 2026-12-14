<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Stellt die Änderungsübersicht aus dem vorhandenen Audit-Protokoll bereit.
 *
 * Es gibt bewusst keine zweite Historientabelle. Frei-Anträge und Tauschvorgänge
 * werden aus ihren vorhandenen Abschluss-Auditereignissen abgeleitet.
 */
final class ScheduleChangeService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Protokolliert einzelne Dienständerungen, für die kein bereits vorhandenes
     * fachliches Audit-Ereignis mit ausreichenden Details existiert (z. B. Jahresplan).
     *
     * @param array<string,mixed>|null $before Vorheriger Dienst-Schnappschuss.
     * @param array<string,mixed>|null $after Neuer Dienst-Schnappschuss.
     * @param array<string,mixed> $context Zusätzlicher Vorgangsbezug.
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
            if ($context) $metadata['context'] = $context;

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

    /** Liefert Änderungen an eigenen Diensten und abgeleitete Frei-/Tauschänderungen. */
    public function listForEmployee(int $teamId, int $employeeUserId, int $limit = 100, ?string $month = null): array
    {
        $limit = max(1, min(200, $limit));
        $changes = $this->queryShiftChanges($teamId, $employeeUserId, $limit, $month);
        $changes = array_merge(
            $changes,
            $this->queryApprovedFreeChanges($teamId, $employeeUserId, $limit, $month),
            $this->queryAppliedSwapChanges($teamId, $employeeUserId, $limit, $month)
        );
        return $this->sortAndLimit($changes, $limit);
    }

    /** Liefert die getrennte, teamweite Historie ausschließlich an Teamleitungen. */
    public function listForTeam(int $teamId, int $limit = 200, ?string $month = null): array
    {
        $limit = max(1, min(500, $limit));
        $changes = $this->queryShiftChanges($teamId, null, $limit, $month);
        $changes = array_merge(
            $changes,
            $this->queryApprovedFreeChanges($teamId, null, $limit, $month),
            $this->queryAppliedSwapChanges($teamId, null, $limit, $month)
        );
        return $this->sortAndLimit($changes, $limit);
    }

    /** Liest reguläre Dienständerungen und einzeln protokollierte Planänderungen. */
    private function queryShiftChanges(int $teamId, ?int $employeeUserId, int $limit, ?string $month): array
    {
        $isSqlite = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $dateExpression = $isSqlite
            ? "substr(CAST(json_extract(a.metadata_json, '$.date') AS TEXT), 1, 7)"
            : "SUBSTRING(CAST(JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json, '$.date')) AS CHAR), 1, 7) COLLATE utf8mb4_unicode_ci";
        $sql = "SELECT a.id, a.event_type, a.metadata_json, a.occurred_at,
                       a.actor_display_name, a.subject_display_name, m.month_key
                FROM audit_events a
                INNER JOIN monthly_plan_statuses m
                   ON m.team_id = a.team_id AND m.month_key = {$dateExpression}
                WHERE a.team_id = :team_id
                  AND a.event_type IN ('shift.created', 'shift.deleted')
                  AND m.published_at IS NOT NULL
                  AND m.status IN ('fertig', 'bearbeitung')
                  AND a.occurred_at >= m.published_at";
        $params = ['team_id' => $teamId];
        if ($month !== null) {
            $sql .= " AND m.month_key = :month_key";
            $params['month_key'] = $month;
        }
        if ($employeeUserId !== null) {
            $employeeExpression = $isSqlite
                ? "CAST(json_extract(a.metadata_json, '$.employee_user_id') AS TEXT)"
                : "JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json, '$.employee_user_id'))";
            $sql .= " AND {$employeeExpression} = :employee_id";
            $params['employee_id'] = (string) $employeeUserId;
        }
        $sql .= " ORDER BY a.occurred_at DESC, a.id DESC LIMIT {$limit}";
        $query = $this->database->prepare($sql);
        $query->execute($params);
        return $this->mapShiftRows($query->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Ein genehmigter Frei-Antrag ist genau eine Dienstlöschung. Die bestehende
     * free_request.approved-Auditzeile liefert alle Angaben; es wird kein zweites
     * Audit-Ereignis angelegt.
     */
    private function queryApprovedFreeChanges(int $teamId, ?int $employeeUserId, int $limit, ?string $month): array
    {
        $isSqlite = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $cast = $isSqlite ? 'INTEGER' : 'UNSIGNED';
        $dateExpression = $isSqlite
            ? "substr(CAST(f.shift_date AS TEXT), 1, 7)"
            : "SUBSTRING(CAST(f.shift_date AS CHAR), 1, 7) COLLATE utf8mb4_unicode_ci";
        $sql = "SELECT a.id, a.metadata_json, a.occurred_at, a.actor_display_name,
                       a.subject_display_name, m.month_key,
                       f.employee_user_id, f.shift_date, f.start_time, f.end_time,
                       f.type_code, f.type_name, f.employee_display_name
                FROM audit_events a
                INNER JOIN free_requests f
                   ON f.id = CAST(a.object_id AS {$cast}) AND f.team_id = a.team_id
                INNER JOIN monthly_plan_statuses m
                   ON m.team_id = a.team_id AND m.month_key = {$dateExpression}
                WHERE a.team_id = :team_id
                  AND a.event_type = 'free_request.approved'
                  AND m.published_at IS NOT NULL
                  AND m.status IN ('fertig', 'bearbeitung')
                  AND a.occurred_at >= m.published_at";
        $params = ['team_id' => $teamId];
        if ($month !== null) {
            $sql .= " AND m.month_key = :month_key";
            $params['month_key'] = $month;
        }
        if ($employeeUserId !== null) {
            $sql .= " AND f.employee_user_id = :employee_id";
            $params['employee_id'] = $employeeUserId;
        }
        $sql .= " ORDER BY a.occurred_at DESC, a.id DESC LIMIT {$limit}";
        $query = $this->database->prepare($sql);
        $query->execute($params);

        $changes = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $metadata = $this->decodeMetadata($row['metadata_json'] ?? null);
            if (empty($metadata['shift_deleted'])) continue;
            $employeeId = $row['employee_user_id'] !== null ? (int) $row['employee_user_id'] : null;
            $changes[] = [
                'id' => 'free-' . (string) $row['id'],
                'month' => (string) $row['month_key'],
                'changeType' => 'deleted',
                'old' => [
                    'date' => (string) $row['shift_date'],
                    'start' => substr((string) $row['start_time'], 0, 5),
                    'end' => substr((string) $row['end_time'], 0, 5),
                    'typeCode' => (string) ($row['type_code'] ?? ''),
                    'typeName' => (string) ($row['type_name'] ?? ''),
                    'employeeId' => $employeeId,
                    'employeeName' => (string) ($row['employee_display_name'] ?? $row['subject_display_name'] ?? ''),
                    'isPoolOpen' => false,
                ],
                'new' => null,
                'changedAt' => (string) $row['occurred_at'],
                'changedBy' => (string) ($row['actor_display_name'] ?? 'Unbekannt'),
                'affectedEmployees' => (string) ($row['employee_display_name'] ?? $row['subject_display_name'] ?? ''),
            ];
        }
        return $changes;
    }

    /**
     * Ein umgesetzter Tausch wird aus shift_swap.applied und dem bestehenden
     * shift_swap_offers-Datensatz in die persönlichen Lösch-/Neuanlage-Ereignisse
     * aufgefächert. Es werden keine zusätzlichen Vorgangseinträge gespeichert.
     */
    private function queryAppliedSwapChanges(int $teamId, ?int $employeeUserId, int $limit, ?string $month): array
    {
        $isSqlite = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $cast = $isSqlite ? 'INTEGER' : 'UNSIGNED';
        $query = $this->database->prepare(
            "SELECT a.id AS audit_id, a.occurred_at, a.actor_display_name,
                    s.id AS offer_id, s.offered_by_user_id, s.recipient_user_id,
                    s.offered_shift_id, s.recipient_shift_id,
                    s.offered_employee_name, s.recipient_employee_name,
                    s.offered_date, s.offered_start, s.offered_end, s.offered_type_code,
                    s.recipient_date, s.recipient_start, s.recipient_end, s.recipient_type_code
             FROM audit_events a
             INNER JOIN shift_swap_offers s
                ON s.id = CAST(a.object_id AS {$cast}) AND s.team_id = a.team_id
             WHERE a.team_id = :team_id AND a.event_type = 'shift_swap.applied'
               AND (:month_filter IS NULL OR s.offered_date LIKE :offered_month OR s.recipient_date LIKE :recipient_month)
             ORDER BY a.occurred_at DESC, a.id DESC
             LIMIT {$limit}"
        );
        $query->execute([
            'team_id' => $teamId,
            'month_filter' => $month,
            'offered_month' => $month !== null ? $month . '-%' : null,
            'recipient_month' => $month !== null ? $month . '-%' : null,
        ]);

        $changes = [];
        $monthCache = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $offered = [
                'id' => (string) $row['offered_shift_id'],
                'date' => (string) $row['offered_date'],
                'start' => substr((string) $row['offered_start'], 0, 5),
                'end' => substr((string) $row['offered_end'], 0, 5),
                'typeCode' => (string) ($row['offered_type_code'] ?? ''),
                'typeName' => '',
                'employeeId' => (int) $row['offered_by_user_id'],
                'employeeName' => (string) $row['offered_employee_name'],
                'isPoolOpen' => false,
            ];
            $recipient = [
                'id' => (string) $row['recipient_shift_id'],
                'date' => (string) $row['recipient_date'],
                'start' => substr((string) $row['recipient_start'], 0, 5),
                'end' => substr((string) $row['recipient_end'], 0, 5),
                'typeCode' => (string) ($row['recipient_type_code'] ?? ''),
                'typeName' => '',
                'employeeId' => (int) $row['recipient_user_id'],
                'employeeName' => (string) $row['recipient_employee_name'],
                'isPoolOpen' => false,
            ];

            // Dienst des Anbieters: gelöscht beim Anbieter, neu beim Empfänger.
            $this->appendSwapShiftChanges(
                $changes, $monthCache, $teamId, $employeeUserId, $month, $row, $offered,
                (int) $row['recipient_user_id'], (string) $row['recipient_employee_name'], 'offered'
            );
            // Gegendienst: gelöscht beim Empfänger, neu beim Anbieter.
            $this->appendSwapShiftChanges(
                $changes, $monthCache, $teamId, $employeeUserId, $month, $row, $recipient,
                (int) $row['offered_by_user_id'], (string) $row['offered_employee_name'], 'recipient'
            );
        }
        return $changes;
    }

    /** Ergänzt die beiden persönlichen Auswirkungen eines einzelnen getauschten Dienstes. */
    private function appendSwapShiftChanges(
        array &$changes,
        array &$monthCache,
        int $teamId,
        ?int $employeeUserId,
        ?string $selectedMonth,
        array $auditRow,
        array $before,
        int $newEmployeeId,
        string $newEmployeeName,
        string $side
    ): void {
        $month = substr((string) $before['date'], 0, 7);
        if ($selectedMonth !== null && $month !== $selectedMonth) return;
        if (!array_key_exists($month, $monthCache)) {
            $status = $this->database->prepare(
                'SELECT status, published_at FROM monthly_plan_statuses
                 WHERE team_id = :team_id AND month_key = :month_key LIMIT 1'
            );
            $status->execute(['team_id' => $teamId, 'month_key' => $month]);
            $monthCache[$month] = $status->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $monthStatus = $monthCache[$month];
        if (!$monthStatus || $monthStatus['published_at'] === null
            || !in_array((string) $monthStatus['status'], ['fertig', 'bearbeitung'], true)
            || (string) $auditRow['occurred_at'] < (string) $monthStatus['published_at']) {
            return;
        }

        $oldEmployeeId = (int) $before['employeeId'];
        $changedBy = (string) ($auditRow['actor_display_name'] ?? 'Unbekannt');
        if ($employeeUserId === null || $employeeUserId === $oldEmployeeId) {
            $changes[] = [
                'id' => 'swap-' . $auditRow['audit_id'] . '-' . $side . '-deleted',
                'month' => $month,
                'changeType' => 'deleted',
                'old' => $before,
                'new' => null,
                'changedAt' => (string) $auditRow['occurred_at'],
                'changedBy' => $changedBy,
                'affectedEmployees' => (string) $before['employeeName'],
            ];
        }
        if ($employeeUserId === null || $employeeUserId === $newEmployeeId) {
            $after = $before;
            $after['employeeId'] = $newEmployeeId;
            $after['employeeName'] = $newEmployeeName;
            $changes[] = [
                'id' => 'swap-' . $auditRow['audit_id'] . '-' . $side . '-created',
                'month' => $month,
                'changeType' => 'created',
                'old' => null,
                'new' => $after,
                'changedAt' => (string) $auditRow['occurred_at'],
                'changedBy' => $changedBy,
                'affectedEmployees' => $newEmployeeName,
            ];
        }
    }

    /** Formatiert reguläre Dienst-Auditereignisse in die gemeinsame Anzeigeform. */
    private function mapShiftRows(array $rows): array
    {
        $changes = [];
        foreach ($rows as $row) {
            $metadata = $this->decodeMetadata($row['metadata_json'] ?? null);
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
            $changes[] = [
                'id' => (string) $row['id'],
                'month' => (string) $row['month_key'],
                'changeType' => $created ? 'created' : 'deleted',
                'old' => $created ? null : $snapshot,
                'new' => $created ? $snapshot : null,
                'changedAt' => (string) $row['occurred_at'],
                'changedBy' => (string) ($row['actor_display_name'] ?? 'Unbekannt'),
                'affectedEmployees' => (string) ($row['subject_display_name'] ?? ''),
            ];
        }
        return $changes;
    }

    /** Dekodiert Audit-Metadaten sicher und liefert bei ungültigem JSON ein leeres Array. */
    private function decodeMetadata(mixed $value): array
    {
        if (!is_string($value) || $value === '') return [];
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** Sortiert die zusammengeführten Quellen nach Zeitpunkt und begrenzt die Ausgabe. */
    private function sortAndLimit(array $changes, int $limit): array
    {
        usort($changes, static function (array $a, array $b): int {
            return strcmp((string) ($b['changedAt'] ?? ''), (string) ($a['changedAt'] ?? ''));
        });
        return array_slice($changes, 0, $limit);
    }
}
