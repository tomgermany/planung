<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Verwaltet mehrtägige Abwesenheiten getrennt von den eigentlichen Diensten.
 * Kalenderabfragen liefern absichtlich weder Abwesenheitsgrund noch interne Notiz.
 */
final class AbsenceService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /** Prüft ein Datum streng auf das Format YYYY-MM-DD. */
    private function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /** Prüft die Mitgliedschaft und Aktivität des betroffenen Mitarbeiters. */
    private function requireActiveMember(int $teamId, int $employeeId): string
    {
        $statement = $this->database->prepare(
            "SELECT u.display_name
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id AND u.is_active = 1
             INNER JOIN user_roles ur
                 ON ur.user_id = tm.user_id AND ur.team_id = tm.team_id AND ur.role_key = 'employee'
             INNER JOIN teams t ON t.id = tm.team_id AND t.is_active = 1
             WHERE tm.team_id = :team_id AND tm.user_id = :user_id
               AND tm.is_active = 1
             LIMIT 1"
        );
        $statement->execute(['team_id' => $teamId, 'user_id' => $employeeId]);
        $name = $statement->fetchColumn();
        if (!is_string($name)) {
            throw new RuntimeException('Der ausgewählte Mitarbeiter gehört nicht mehr aktiv zu diesem Team.');
        }
        return $name;
    }

    /**
     * Lädt Abwesenheiten für einen Monat ohne vertrauliche Verwaltungsangaben.
     *
     * @return list<array<string, mixed>>
     */
    public function listForMonth(int $teamId, string $month): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new RuntimeException('Der ausgewählte Monat ist ungültig.');
        }
        $first = new DateTimeImmutable($month . '-01');
        $last = $first->modify('last day of this month')->format('Y-m-d');
        $statement = $this->database->prepare(
            "SELECT a.id, a.employee_user_id, a.start_date, a.end_date,
                    u.display_name AS employee_name,
                    COALESCE(tm.calendar_color, '#3971B9') AS employee_color
             FROM team_absences a
             INNER JOIN users u ON u.id = a.employee_user_id
             INNER JOIN team_memberships tm
                ON tm.team_id = a.team_id AND tm.user_id = a.employee_user_id
             WHERE a.team_id = :team_id
               AND a.start_date <= :last_day AND a.end_date >= :first_day
               AND tm.is_active = 1 AND u.is_active = 1
             ORDER BY a.start_date, u.display_name"
        );
        $statement->execute([
            'team_id' => $teamId,
            'first_day' => $first->format('Y-m-d'),
            'last_day' => $last,
        ]);
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'employeeId' => (string) $row['employee_user_id'],
            'employeeName' => (string) $row['employee_name'],
            'employeeColor' => (string) $row['employee_color'],
            'startDate' => (string) $row['start_date'],
            'endDate' => (string) $row['end_date'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Liefert ausschließlich die eigenen Abwesenheiten des angemeldeten Mitarbeiters.
     * Interne Notizen und Freitextgründe werden bewusst niemals abgefragt oder ausgegeben.
     *
     * @return list<array<string, mixed>>
     */
    public function listForEmployee(int $teamId, int $employeeUserId): array
    {
        $statement = $this->database->prepare(
            "SELECT id, start_date, end_date, absence_category, absence_status
             FROM team_absences
             WHERE team_id = :team_id AND employee_user_id = :employee_id
             ORDER BY start_date DESC, id DESC"
        );
        $statement->execute(['team_id' => $teamId, 'employee_id' => $employeeUserId]);
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'startDate' => (string) $row['start_date'],
            'endDate' => (string) $row['end_date'],
            'absenceCategory' => (string) $row['absence_category'],
            'absenceStatus' => (string) $row['absence_status'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Lädt Mitarbeiter, Zeitraum, Abwesenheitsart und Planungsstatus für die Teamleitungsverwaltung. */
    public function listForManagement(int $teamId, int $actorUserId): array
    {
        $statement = $this->database->prepare(
            "SELECT a.id, a.employee_user_id, u.display_name AS employee_name,
                    a.start_date, a.end_date, a.absence_category, a.absence_status
             FROM team_absences a
             INNER JOIN users u ON u.id = a.employee_user_id
             WHERE a.team_id = :team_id
             ORDER BY a.start_date DESC, u.display_name"
        );
        $statement->execute(['team_id' => $teamId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $this->auditManagementAccess($teamId, $actorUserId, $rows);
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'employeeId' => (string) $row['employee_user_id'],
            'employeeName' => (string) $row['employee_name'],
            'startDate' => (string) $row['start_date'],
            'endDate' => (string) $row['end_date'],
            'absenceCategory' => (string) $row['absence_category'],
            'absenceStatus' => (string) $row['absence_status'],
        ], $rows);
    }

    /** Protokolliert den Zugriff auf vertrauliche Abwesenheitsdetails je betroffenem Datensatz. */
    private function auditManagementAccess(int $teamId, int $actorUserId, array $rows): void
    {
        if ($rows === []) return;
        $actorQuery = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id LIMIT 1');
        $actorQuery->execute(['id' => $actorUserId]);
        $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
        if (!$actor) throw new RuntimeException('Die angemeldete Teamleitung wurde nicht gefunden.');
        $insert = $this->database->prepare(
            "INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                 object_type, object_id, subject_display_name, metadata_json)
             VALUES
                (:team_id, :actor_id, :actor_name, :actor_email, 'absence.details_viewed',
                 'absence', :object_id, :subject_name, :metadata)"
        );
        foreach ($rows as $row) {
            $insert->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'object_id' => (string) $row['id'],
                'subject_name' => (string) $row['employee_name'],
                'metadata' => json_encode([
                    'start_date' => (string) $row['start_date'],
                    'end_date' => (string) $row['end_date'],
                ], JSON_THROW_ON_ERROR),
            ]);
        }
    }

    /** Setzt fertige Monatspläne in allen berührten Monaten auf Bearbeitung zurück. */
    private function reopenAffectedMonths(int $teamId, int $actorUserId, string $startDate, string $endDate): void
    {
        $month = new DateTimeImmutable(substr($startDate, 0, 7) . '-01');
        $lastMonth = substr($endDate, 0, 7);
        $update = $this->database->prepare(
            "UPDATE monthly_plan_statuses
             SET status = 'bearbeitung', updated_by = :actor_id
             WHERE team_id = :team_id AND month_key = :month_key AND status = 'fertig'"
        );
        while ($month->format('Y-m') <= $lastMonth) {
            $update->execute([
                'actor_id' => $actorUserId,
                'team_id' => $teamId,
                'month_key' => $month->format('Y-m'),
            ]);
            $month = $month->modify('+1 month');
        }
    }

    /** Protokolliert die Aktion, ohne Grund oder interne Notiz in Audit-Metadaten abzulegen. */
    private function audit(
        int $teamId,
        int $actorUserId,
        string $eventType,
        int $absenceId,
        string $employeeName,
        string $startDate,
        string $endDate,
        array $details = []
    ): void {
        $actorQuery = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id LIMIT 1');
        $actorQuery->execute(['id' => $actorUserId]);
        $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
        if (!$actor) {
            throw new RuntimeException('Die angemeldete Teamleitung wurde nicht gefunden.');
        }
        $insert = $this->database->prepare(
            "INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                 object_type, object_id, subject_display_name, metadata_json)
             VALUES
                (:team_id, :actor_id, :actor_name, :actor_email, :event_type,
                 'absence', :object_id, :subject_name, :metadata)"
        );
        $insert->execute([
            'team_id' => $teamId,
            'actor_id' => $actorUserId,
            'actor_name' => $actor['display_name'],
            'actor_email' => $actor['email'],
            'event_type' => $eventType,
            'object_id' => (string) $absenceId,
            'subject_name' => $employeeName,
            'metadata' => json_encode(array_merge(['start_date' => $startDate, 'end_date' => $endDate], $details), JSON_THROW_ON_ERROR),
        ]);
    }

    /** Prüft Eingaben und liefert normalisierte Werte. */
    private function validateInput(array $input): array
    {
        $employeeId = filter_var($input['employee_id'] ?? null, FILTER_VALIDATE_INT);
        $start = is_string($input['start_date'] ?? null) ? trim($input['start_date']) : '';
        $end = is_string($input['end_date'] ?? null) ? trim($input['end_date']) : '';
        $category = is_string($input['absence_category'] ?? null) ? $input['absence_category'] : 'sonstiges';
        $status = is_string($input['absence_status'] ?? null) ? $input['absence_status'] : 'fest';
        if (!is_int($employeeId) || $employeeId < 1) throw new RuntimeException('Bitte einen Mitarbeiter auswählen.');
        if (!$this->isValidDate($start) || !$this->isValidDate($end) || $end < $start) {
            throw new RuntimeException('Bitte einen gültigen Zeitraum mit Ende am oder nach dem Startdatum angeben.');
        }
        if (!in_array($category, ['urlaub','fortbildung','freizeit','sonstiges'], true)
            || !in_array($status, ['fest','vorlaeufig'], true)) {
            throw new RuntimeException('Bitte eine gültige Abwesenheitsart und einen gültigen Status auswählen.');
        }
        return [$employeeId, $start, $end, $category, $status];
    }

    /** Verhindert überlappende Abwesenheiten desselben Mitarbeiters. */
    private function assertNoOverlap(int $teamId, int $employeeId, string $start, string $end, ?int $exceptId): void
    {
        $sql = 'SELECT 1 FROM team_absences
                WHERE team_id = :team_id AND employee_user_id = :employee_id
                  AND start_date <= :end_date AND end_date >= :start_date';
        $params = [
            'team_id' => $teamId, 'employee_id' => $employeeId,
            'start_date' => $start, 'end_date' => $end,
        ];
        if ($exceptId !== null) {
            $sql .= ' AND id <> :except_id';
            $params['except_id'] = $exceptId;
        }
        $query = $this->database->prepare($sql . ' LIMIT 1');
        $query->execute($params);
        if ($query->fetchColumn() !== false) {
            throw new RuntimeException('Für diesen Mitarbeiter besteht im ausgewählten Zeitraum bereits eine Abwesenheit.');
        }
    }

    /** Legt eine neue Abwesenheit an und protokolliert die Änderung. */
    public function create(int $teamId, int $actorUserId, array $input): int
    {
        [$employeeId, $start, $end, $category, $status] = $this->validateInput($input);
        $employeeName = $this->requireActiveMember($teamId, $employeeId);
        $this->assertNoOverlap($teamId, $employeeId, $start, $end, null);
        Database::beginTransaction($this->database);
        try {
            $insert = $this->database->prepare(
                'INSERT INTO team_absences
                    (team_id, employee_user_id, start_date, end_date, absence_type, absence_category, absence_status, internal_note, created_by, updated_by)
                 VALUES (:team_id, :employee_id, :start_date, :end_date, :absence_type, :absence_category, :absence_status, :internal_note, :created_by, :updated_by)'
            );
            $insert->execute([
                'team_id' => $teamId, 'employee_id' => $employeeId,
                'start_date' => $start, 'end_date' => $end, 'absence_type' => $category,
                'absence_category' => $category, 'absence_status' => $status,
                'internal_note' => null,
                'created_by' => $actorUserId, 'updated_by' => $actorUserId,
            ]);
            $id = (int) $this->database->lastInsertId();
            $this->reopenAffectedMonths($teamId, $actorUserId, $start, $end);
            $this->audit($teamId, $actorUserId, 'absence.created', $id, $employeeName, $start, $end, ['absence_category' => $category, 'absence_status' => $status]);
            Database::commit($this->database);
            return $id;
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /** Aktualisiert eine vorhandene Abwesenheit nach erneuter Team- und Zeitraumprüfung. */
    public function update(int $teamId, int $actorUserId, int $absenceId, array $input): void
    {
        $oldQuery = $this->database->prepare(
            'SELECT start_date, end_date FROM team_absences WHERE id = :id AND team_id = :team_id LIMIT 1'
        );
        $oldQuery->execute(['id' => $absenceId, 'team_id' => $teamId]);
        $old = $oldQuery->fetch(PDO::FETCH_ASSOC);
        if (!$old) throw new RuntimeException('Die Abwesenheit wurde nicht gefunden.');

        [$employeeId, $start, $end, $type, $note, $category, $status] = $this->validateInput($input);
        $employeeName = $this->requireActiveMember($teamId, $employeeId);
        $this->assertNoOverlap($teamId, $employeeId, $start, $end, $absenceId);
        Database::beginTransaction($this->database);
        try {
            $update = $this->database->prepare(
                'UPDATE team_absences
                 SET employee_user_id = :employee_id, start_date = :start_date, end_date = :end_date,
                     absence_type = :absence_type, absence_category = :absence_category,
                     absence_status = :absence_status, internal_note = :internal_note, updated_by = :actor_id
                 WHERE id = :id AND team_id = :team_id'
            );
            $update->execute([
                'employee_id' => $employeeId, 'start_date' => $start, 'end_date' => $end,
                'absence_type' => $category, 'absence_category' => $category, 'absence_status' => $status,
                'internal_note' => null,
                'actor_id' => $actorUserId, 'id' => $absenceId, 'team_id' => $teamId,
            ]);
            // Nur die tatsächlich alten und neuen Abwesenheitsmonate erneut öffnen.
            // Eine große Spanne zwischen zwei weit auseinanderliegenden Zeiträumen bleibt unberührt.
            $this->reopenAffectedMonths(
                $teamId, $actorUserId, (string) $old['start_date'], (string) $old['end_date']
            );
            $this->reopenAffectedMonths($teamId, $actorUserId, $start, $end);
            $this->audit($teamId, $actorUserId, 'absence.updated', $absenceId, $employeeName, $start, $end, ['absence_category' => $category, 'absence_status' => $status]);
            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /** Löscht eine Abwesenheit ausschließlich innerhalb des angegebenen Teams. */
    public function delete(int $teamId, int $actorUserId, int $absenceId): bool
    {
        Database::beginTransaction($this->database);
        try {
            $query = $this->database->prepare(
                'SELECT a.start_date, a.end_date, a.absence_category, a.absence_status, u.display_name
                 FROM team_absences a INNER JOIN users u ON u.id = a.employee_user_id
                 WHERE a.id = :id AND a.team_id = :team_id LIMIT 1'
            );
            $query->execute(['id' => $absenceId, 'team_id' => $teamId]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                Database::rollBack($this->database);
                return false;
            }
            $delete = $this->database->prepare('DELETE FROM team_absences WHERE id = :id AND team_id = :team_id');
            $delete->execute(['id' => $absenceId, 'team_id' => $teamId]);
            $this->reopenAffectedMonths($teamId, $actorUserId, (string) $row['start_date'], (string) $row['end_date']);
            $this->audit(
                $teamId, $actorUserId, 'absence.deleted', $absenceId, (string) $row['display_name'],
                (string) $row['start_date'], (string) $row['end_date'],
                ['absence_category' => (string) $row['absence_category'], 'absence_status' => (string) $row['absence_status']]
            );
            Database::commit($this->database);
            return true;
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }
}
