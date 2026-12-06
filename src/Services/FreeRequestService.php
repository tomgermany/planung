<?php
declare(strict_types=1);
namespace App\Services;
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
        $this->database->beginTransaction();
        try {
            // Der Dienst muss dem angemeldeten Benutzer im angegebenen Team gehören.
            $q = $this->database->prepare(
                'SELECT s.id, s.date_value, s.start_time, s.end_time, s.type_code, s.type_name,
                        u.display_name, u.email
                 FROM shifts s
                 INNER JOIN users u ON u.id = s.employee_user_id
                 INNER JOIN team_memberships tm ON tm.team_id = s.team_id AND tm.user_id = u.id
                 WHERE s.id = :shift_id AND s.team_id = :team_id
                   AND s.employee_user_id = :employee_id AND tm.is_active = 1 AND u.is_active = 1
                 LIMIT 1 FOR UPDATE'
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
            $this->database->commit();
            return ['id'=>(string)$requestId,'shift_id'=>(string)$shiftId,'status'=>'offen'];
        } catch (\Throwable $e) {
            if ($this->database->inTransaction()) $this->database->rollBack();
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
}
