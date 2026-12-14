<?php
declare(strict_types=1);
namespace App\Services;

use App\Config\Database;
use PDO;
use RuntimeException;

/** Verwaltet Frei-Anträge für konkrete Dienste, ohne den Dienstplan vorab zu verändern. */
final class FreeRequestService
{
    public function __construct(private readonly PDO $database) {}

    /** Legt für einen eigenen, aktiven Teamdienst einen offenen Frei-Antrag an. */
    public function create(int $teamId, int $employeeUserId, int $shiftId): array
    {
        if ($shiftId < 1) throw new RuntimeException('Bitte einen gültigen Dienst auswählen.');
        Database::beginTransaction($this->database);
        try {
            // Der Dienst muss dem angemeldeten Benutzer im angegebenen Team gehören.
            $q = $this->database->prepare(
                "SELECT s.id, s.date_value, s.start_time, s.end_time, s.type_code, s.type_name,
                        u.display_name, u.email
                 FROM shifts s
                 INNER JOIN users u ON u.id = s.employee_user_id
                 INNER JOIN team_memberships tm ON tm.team_id = s.team_id AND tm.user_id = u.id
                 INNER JOIN teams t ON t.id = s.team_id AND t.is_active = 1
                 INNER JOIN user_roles ur
                     ON ur.team_id = s.team_id AND ur.user_id = u.id AND ur.role_key = 'employee'
                 WHERE s.id = :shift_id AND s.team_id = :team_id
                   AND s.employee_user_id = :employee_id AND tm.is_active = 1 AND u.is_active = 1
                 LIMIT 1" . Database::forUpdateClause($this->database)
            );
            $q->execute(['shift_id'=>$shiftId,'team_id'=>$teamId,'employee_id'=>$employeeUserId]);
            $shift = $q->fetch(PDO::FETCH_ASSOC);
            if (!$shift) throw new RuntimeException('Der ausgewählte Dienst gehört nicht zu deinem aktiven Teamkonto.');

            // Ein Dienst darf nicht mehrfach gleichzeitig als Frei beantragt werden.
            $duplicate = $this->database->prepare(
                "SELECT id FROM free_requests WHERE team_id = :team_id AND shift_id = :shift_id AND status = 'offen' LIMIT 1"
            );
            $duplicate->execute(['team_id'=>$teamId,'shift_id'=>$shiftId]);
            if ($duplicate->fetchColumn() !== false) {
                throw new RuntimeException('Für diesen Dienst liegt bereits ein offener Frei-Antrag vor.');
            }

            // Ein Dienst darf nicht gleichzeitig in einem offenen oder angenommenen Tausch gebunden sein.
            $swapCheck = $this->database->prepare(
                "SELECT id FROM shift_swap_offers
                 WHERE team_id = :team_id AND status IN ('offen','angenommen')
                   AND (offered_shift_id = :offered_id OR recipient_shift_id = :recipient_id)
                 LIMIT 1"
            );
            $swapCheck->execute(['team_id' => $teamId, 'offered_id' => $shiftId, 'recipient_id' => $shiftId]);
            if ($swapCheck->fetchColumn() !== false) {
                throw new RuntimeException('Für diesen Dienst besteht bereits ein offenes Tauschangebot.');
            }

            $insert = $this->database->prepare(
                "INSERT INTO free_requests
                 (team_id,shift_id,employee_user_id,employee_display_name,employee_email,
                  shift_date,start_time,end_time,type_code,type_name,status)
                 VALUES (:team_id,:shift_id,:employee_id,:display_name,:email,
                         :shift_date,:start_time,:end_time,:type_code,:type_name,'offen')"
            );
            $insert->execute([
                'team_id'=>$teamId,'shift_id'=>$shiftId,'employee_id'=>$employeeUserId,
                'display_name'=>$shift['display_name'],'email'=>$shift['email'],
                'shift_date'=>$shift['date_value'],'start_time'=>$shift['start_time'],
                'end_time'=>$shift['end_time'],'type_code'=>$shift['type_code'],'type_name'=>$shift['type_name'],
            ]);
            $requestId = (int)$this->database->lastInsertId();

            // Der Antrag wird mit Mitarbeiter-Schnappschuss im Audit protokolliert.
            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                 (team_id,actor_user_id,actor_display_name,actor_email,event_type,object_type,object_id,
                  subject_display_name,subject_email,metadata_json)
                 VALUES (:team_id,:actor_id,:actor_name,:actor_email,'free_request.created',
                         'free_request',:object_id,:subject_name,:subject_email,:metadata)"
            );
            $audit->execute([
                'team_id'=>$teamId,'actor_id'=>$employeeUserId,'actor_name'=>$shift['display_name'],
                'actor_email'=>$shift['email'],'object_id'=>(string)$requestId,
                'subject_name'=>$shift['display_name'],'subject_email'=>$shift['email'],
                'metadata'=>json_encode([
                    'shift_id'=>$shiftId,'date'=>$shift['date_value'],
                    'start'=>substr((string)$shift['start_time'],0,5),
                    'end'=>substr((string)$shift['end_time'],0,5),'type_code'=>$shift['type_code'],
                ],JSON_THROW_ON_ERROR),
            ]);
            Database::commit($this->database);
            return ['id'=>(string)$requestId,'shift_id'=>(string)$shiftId,'status'=>'offen'];
        } catch (\Throwable $e) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $e;
        }
    }

    /** @return list<array<string,mixed>> Offene Anträge aller Monate für die Teamleitung. */
    public function listOpenForTeam(int $teamId): array
    {
        $q=$this->database->prepare(
            "SELECT id,employee_display_name,shift_date,start_time,end_time,type_code,type_name,created_at
             FROM free_requests WHERE team_id=:team_id AND status='offen'
             ORDER BY shift_date,start_time,created_at,id"
        );
        $q->execute(['team_id'=>$teamId]);
        return array_map(static fn(array $r):array=>[
            'id'=>(string)$r['id'],'employeeName'=>(string)$r['employee_display_name'],
            'date'=>(string)$r['shift_date'],'start'=>substr((string)$r['start_time'],0,5),
            'end'=>substr((string)$r['end_time'],0,5),'typeCode'=>(string)($r['type_code']??''),
            'typeName'=>(string)($r['type_name']??''),'createdAt'=>(string)$r['created_at'],
        ],$q->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Liefert den vollständigen Frei-Antragsverlauf ausschließlich für das eigene Konto.
     *
     * @return list<array<string,mixed>>
     */
    public function listForEmployee(int $teamId, int $employeeUserId): array
    {
        $query = $this->database->prepare(
            "SELECT id, shift_id, shift_date, start_time, end_time, type_code, type_name,
                    status, created_at, updated_at
             FROM free_requests
             WHERE team_id = :team_id AND employee_user_id = :employee_id
             ORDER BY created_at DESC, id DESC"
        );
        $query->execute(['team_id' => $teamId, 'employee_id' => $employeeUserId]);
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'shiftId' => (string) $row['shift_id'],
            'date' => (string) $row['shift_date'],
            'start' => substr((string) $row['start_time'], 0, 5),
            'end' => substr((string) $row['end_time'], 0, 5),
            'typeCode' => (string) ($row['type_code'] ?? ''),
            'typeName' => (string) ($row['type_name'] ?? ''),
            'status' => (string) $row['status'],
            'requestedAt' => (string) $row['created_at'],
            'updatedAt' => (string) $row['updated_at'],
        ], $query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<string> Dienst-IDs, für die der Mitarbeiter einen offenen Antrag gestellt hat. */
    public function listOpenShiftIdsForEmployee(int $teamId,int $employeeUserId): array
    {
        $q=$this->database->prepare(
            "SELECT shift_id FROM free_requests
             WHERE team_id=:team_id AND employee_user_id=:employee_id AND status='offen'"
        );
        $q->execute(['team_id'=>$teamId,'employee_id'=>$employeeUserId]);
        return array_map('strval',$q->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Liefert alle abgelehnten Anträge des angemeldeten Mitarbeiters als Verlauf.
     * updated_at enthält den Zeitpunkt der letzten Statusentscheidung.
     *
     * @return list<array<string,mixed>>
     */
    public function listRejectedForEmployee(int $teamId, int $employeeUserId): array
    {
        $query = $this->database->prepare(
            "SELECT id, shift_id, shift_date, start_time, end_time, type_code, type_name,
                    created_at, updated_at
             FROM free_requests
             WHERE team_id = :team_id
               AND employee_user_id = :employee_id
               AND status = 'abgelehnt'
             ORDER BY updated_at DESC, id DESC"
        );
        $query->execute(['team_id' => $teamId, 'employee_id' => $employeeUserId]);

        return array_map(static fn(array $row): array => [
            'id' => (string) $row['id'],
            'shiftId' => (string) $row['shift_id'],
            'date' => (string) $row['shift_date'],
            'start' => substr((string) $row['start_time'], 0, 5),
            'end' => substr((string) $row['end_time'], 0, 5),
            'typeCode' => (string) ($row['type_code'] ?? ''),
            'typeName' => (string) ($row['type_name'] ?? ''),
            'requestedAt' => (string) $row['created_at'],
            'decidedAt' => (string) $row['updated_at'],
        ], $query->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Entscheidet einen offenen Frei-Antrag atomar.
     *
     * Bei Genehmigung wird der konkrete Dienst entfernt und der betroffene
     * Monatsplan auf "bearbeitung" gesetzt. Bei Ablehnung bleibt der Dienst bestehen.
     * Entscheidung, Dienständerung und Statuswechsel werden gemeinsam protokolliert.
     *
     * @return array{id:string,status:string,month:string,shift_deleted:bool,notification_queued:bool}
     */
    public function decide(int $teamId, int $actorUserId, int $requestId, string $decision): array
    {
        if ($requestId < 1 || !in_array($decision, ['genehmigt', 'abgelehnt'], true)) {
            throw new RuntimeException('Bitte eine gültige Entscheidung auswählen.');
        }

        Database::beginTransaction($this->database);
        try {
            // Der Antrag wird gesperrt, damit zwei Teamleitungen ihn nicht gleichzeitig entscheiden.
            $requestQuery = $this->database->prepare(
                'SELECT id, shift_id, employee_display_name, employee_email, shift_date,
                        start_time, end_time, type_code, status
                 FROM free_requests
                 WHERE id = :request_id AND team_id = :team_id
                 LIMIT 1' . Database::forUpdateClause($this->database)
            );
            $requestQuery->execute(['request_id' => $requestId, 'team_id' => $teamId]);
            $request = $requestQuery->fetch(PDO::FETCH_ASSOC);
            if (!$request) {
                throw new RuntimeException('Der Frei-Antrag wurde nicht gefunden.');
            }
            if ($request['status'] !== 'offen') {
                throw new RuntimeException('Dieser Antrag wurde bereits bearbeitet.');
            }

            $month = substr((string) $request['shift_date'], 0, 7);
            $shiftDeleted = false;

            if ($decision === 'genehmigt') {
                // Nur wenn der ursprüngliche Dienst noch existiert, darf der Antrag genehmigt werden.
                $shiftQuery = $this->database->prepare(
                    'SELECT id, date_value, employee_user_id, start_time, end_time,
                            type_code, type_name, is_pool_open
                     FROM shifts
                     WHERE id = :shift_id AND team_id = :team_id
                     LIMIT 1' . Database::forUpdateClause($this->database)
                );
                $shiftQuery->execute([
                    'shift_id' => (int) $request['shift_id'],
                    'team_id' => $teamId,
                ]);
                $shiftBefore = $shiftQuery->fetch(PDO::FETCH_ASSOC);
                if (!$shiftBefore) {
                    throw new RuntimeException('Der zugehörige Dienst ist nicht mehr im Dienstplan vorhanden. Der Antrag kann daher nicht genehmigt werden.');
                }

                $deleteShift = $this->database->prepare(
                    'DELETE FROM shifts WHERE id = :shift_id AND team_id = :team_id'
                );
                $deleteShift->execute([
                    'shift_id' => (int) $request['shift_id'],
                    'team_id' => $teamId,
                ]);
                $shiftDeleted = $deleteShift->rowCount() === 1;
                if ($shiftDeleted) {
                    (new ScheduleChangeService($this->database))->record(
                        $teamId,
                        $actorUserId,
                        (string) $shiftBefore['date_value'],
                        'deleted',
                        [
                            'date' => (string) $shiftBefore['date_value'],
                            'start' => substr((string) $shiftBefore['start_time'], 0, 5),
                            'end' => substr((string) $shiftBefore['end_time'], 0, 5),
                            'typeCode' => (string) ($shiftBefore['type_code'] ?? ''),
                            'typeName' => (string) ($shiftBefore['type_name'] ?? ''),
                            'employeeId' => $shiftBefore['employee_user_id'] !== null ? (int) $shiftBefore['employee_user_id'] : null,
                            'isPoolOpen' => (bool) $shiftBefore['is_pool_open'],
                        ],
                        null,
                        (int) $request['shift_id']
                    );
                }

                // Der Monat wird auch dann auf Bearbeitung gesetzt, wenn er zuvor Entwurf war.
                $monthStatusQuery = $this->database->prepare(
                    'SELECT status FROM monthly_plan_statuses
                     WHERE team_id = :team_id AND month_key = :month_key
                     LIMIT 1' . Database::forUpdateClause($this->database)
                );
                $monthStatusQuery->execute(['team_id' => $teamId, 'month_key' => $month]);
                $previousMonthStatus = $monthStatusQuery->fetchColumn();
                $previousMonthStatus = $previousMonthStatus === false ? 'entwurf' : (string) $previousMonthStatus;

                $saveMonthStatusSql = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? "INSERT INTO monthly_plan_statuses (team_id, month_key, status, updated_by)
                       VALUES (:team_id, :month_key, 'bearbeitung', :actor_id)
                       ON CONFLICT(team_id, month_key) DO UPDATE SET
                           status = 'bearbeitung', updated_by = excluded.updated_by"
                    : "INSERT INTO monthly_plan_statuses (team_id, month_key, status, updated_by)
                       VALUES (:team_id, :month_key, 'bearbeitung', :actor_id)
                       ON DUPLICATE KEY UPDATE status = 'bearbeitung', updated_by = VALUES(updated_by)";
                $saveMonthStatus = $this->database->prepare($saveMonthStatusSql);
                $saveMonthStatus->execute([
                    'team_id' => $teamId,
                    'month_key' => $month,
                    'actor_id' => $actorUserId,
                ]);
            } else {
                $previousMonthStatus = null;
            }

            // Der Antrag erhält den endgültigen Status.
            $updateRequest = $this->database->prepare(
                'UPDATE free_requests SET status = :status
                 WHERE id = :request_id AND team_id = :team_id AND status = \'offen\''
            );
            $updateRequest->execute([
                'status' => $decision,
                'request_id' => $requestId,
                'team_id' => $teamId,
            ]);
            if ($updateRequest->rowCount() !== 1) {
                throw new RuntimeException('Der Antrag wurde zwischenzeitlich bereits bearbeitet. Bitte die Liste neu laden.');
            }

            // Die Identität der entscheidenden Teamleitung wird im Audit-Schnappschuss festgehalten.
            $actorQuery = $this->database->prepare(
                'SELECT display_name, email FROM users WHERE id = :id LIMIT 1'
            );
            $actorQuery->execute(['id' => $actorUserId]);
            $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
            if (!$actor) {
                throw new RuntimeException('Die angemeldete Teamleitung wurde nicht gefunden.');
            }

            $audit = $this->database->prepare(
                'INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, subject_display_name, subject_email, metadata_json)
                 VALUES
                    (:team_id, :actor_id, :actor_name, :actor_email, :event_type,
                     \'free_request\', :object_id, :subject_name, :subject_email, :metadata)'
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'event_type' => $decision === 'genehmigt' ? 'free_request.approved' : 'free_request.rejected',
                'object_id' => (string) $requestId,
                'subject_name' => $request['employee_display_name'],
                'subject_email' => $request['employee_email'],
                'metadata' => json_encode([
                    'shift_id' => (int) $request['shift_id'],
                    'date' => (string) $request['shift_date'],
                    'month' => $month,
                    'start' => substr((string) $request['start_time'], 0, 5),
                    'end' => substr((string) $request['end_time'], 0, 5),
                    'decision' => $decision,
                    'shift_deleted' => $shiftDeleted,
                ], JSON_THROW_ON_ERROR),
            ]);

            if ($decision === 'genehmigt' && $previousMonthStatus !== 'bearbeitung') {
                $monthAudit = $this->database->prepare(
                    "INSERT INTO audit_events
                        (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                         object_type, object_id, metadata_json)
                     VALUES
                        (:team_id, :actor_id, :actor_name, :actor_email, 'month_plan.status_changed',
                         'month_plan', :month_key, :metadata)"
                );
                $monthAudit->execute([
                    'team_id' => $teamId,
                    'actor_id' => $actorUserId,
                    'actor_name' => $actor['display_name'],
                    'actor_email' => $actor['email'],
                    'month_key' => $month,
                    'metadata' => json_encode([
                        'from' => $previousMonthStatus,
                        'to' => 'bearbeitung',
                        'reason' => 'free_request_approved',
                        'free_request_id' => $requestId,
                    ], JSON_THROW_ON_ERROR),
                ]);
            }

            Database::commit($this->database);

            // Pro Frei-Entscheidung wird genau eine Benachrichtigung erzeugt.
            $notificationQueued = (new NtfyNotificationService($this->database))->sendFreeDecision(
                $teamId,
                (string) $request['employee_display_name'],
                (string) $request['shift_date'],
                $decision
            );

            return [
                'id' => (string) $requestId,
                'status' => $decision,
                'month' => $month,
                'shift_deleted' => $shiftDeleted,
                'notification_queued' => $notificationQueued,
            ];
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }
    }

}
