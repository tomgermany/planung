<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Verwaltet Diensttausch-Angebote. Beide Beschäftigten müssen zustimmen;
 * die Teamleitung setzt einen angenommenen Tausch anschließend nur noch um.
 */
final class ShiftSwapService
{
    public function __construct(private readonly PDO $database) {}

    /** Erstellt ein Tausch-Angebot für zwei konkrete Dienste. */
    public function create(int $teamId, int $actorUserId, int $offeredShiftId, int $recipientShiftId): array
    {
        if ($recipientShiftId < 1 || $offeredShiftId < 1 || $recipientShiftId === $offeredShiftId) {
            throw new RuntimeException('Bitte zwei unterschiedliche Dienste auswählen.');
        }
        Database::beginTransaction($this->database);
        try {
            $query = $this->database->prepare(
                "SELECT s.id,s.employee_user_id,s.date_value,s.start_time,s.end_time,s.type_code,s.type_name,
                        u.display_name,u.email
                 FROM shifts s
                 INNER JOIN users u ON u.id=s.employee_user_id
                 INNER JOIN team_memberships tm ON tm.team_id=s.team_id AND tm.user_id=u.id
                 INNER JOIN teams t ON t.id=s.team_id AND t.is_active=1
                 INNER JOIN user_roles ur
                     ON ur.team_id=s.team_id AND ur.user_id=u.id AND ur.role_key='employee'
                 WHERE s.team_id=:team_id AND s.id IN (:first_id,:second_id)
                   AND tm.is_active=1 AND u.is_active=1
                 ORDER BY s.id" . Database::forUpdateClause($this->database)
            );
            $query->execute(['team_id'=>$teamId,'first_id'=>$offeredShiftId,'second_id'=>$recipientShiftId]);
            $rows=$query->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==2) throw new RuntimeException('Einer der ausgewählten Dienste ist nicht mehr verfügbar.');
            $byId=[];
            foreach($rows as $row) $byId[(int)$row['id']]=$row;
            $own=$byId[$offeredShiftId]??null;
            $other=$byId[$recipientShiftId]??null;
            if (!$own || !$other || (int)$own['employee_user_id']!==$actorUserId) {
                throw new RuntimeException('Der angebotene Dienst muss dir selbst gehören.');
            }
            $recipientId=(int)$other['employee_user_id'];
            if ($recipientId===$actorUserId) throw new RuntimeException('Ein Dienst kann nicht mit dem eigenen Konto getauscht werden.');
            // Beide Beteiligten benötigen eine aktive Beschäftigtenrolle im selben Team.
            $role=$this->database->prepare(
                "SELECT COUNT(DISTINCT user_id) FROM user_roles
                 WHERE team_id=:team_id AND user_id IN (:sender_id,:recipient_id)
                   AND role_key='employee'"
            );
            $role->execute([
                'team_id'=>$teamId,'sender_id'=>$actorUserId,'recipient_id'=>$recipientId,
            ]);
            if ((int)$role->fetchColumn()!==2) {
                throw new RuntimeException('Beide Beteiligten müssen aktive Beschäftigte dieses Teams sein.');
            }

            $duplicate=$this->database->prepare(
                "SELECT id FROM shift_swap_offers
                 WHERE team_id=:team_id AND status IN ('offen','angenommen')
                   AND (offered_shift_id IN (:first_id,:second_id)
                     OR recipient_shift_id IN (:third_id,:fourth_id))
                 LIMIT 1"
            );
            $duplicate->execute([
                'team_id'=>$teamId,'first_id'=>$offeredShiftId,'second_id'=>$recipientShiftId,
                'third_id'=>$offeredShiftId,'fourth_id'=>$recipientShiftId,
            ]);
            if ($duplicate->fetchColumn()!==false) throw new RuntimeException('Für einen der beiden Dienste besteht bereits ein offenes Tausch-Angebot.');

            // Ein Dienst mit offenem Frei-Antrag darf nicht gleichzeitig zum Tausch angeboten werden.
            $freeCheck=$this->database->prepare(
                "SELECT id FROM free_requests WHERE team_id=:team_id AND status='offen'
                 AND shift_id IN (:first_id,:second_id) LIMIT 1"
            );
            $freeCheck->execute(['team_id'=>$teamId,'first_id'=>$offeredShiftId,'second_id'=>$recipientShiftId]);
            if($freeCheck->fetchColumn()!==false) throw new RuntimeException('Für einen der ausgewählten Dienste liegt bereits ein offener Frei-Antrag vor.');

            $insert=$this->database->prepare(
                "INSERT INTO shift_swap_offers
                 (team_id,offered_by_user_id,recipient_user_id,offered_shift_id,recipient_shift_id,
                  offered_employee_name,recipient_employee_name,offered_date,offered_start,offered_end,offered_type_code,
                  recipient_date,recipient_start,recipient_end,recipient_type_code,status)
                 VALUES (:team_id,:sender,:recipient,:offered_shift,:recipient_shift,
                  :sender_name,:recipient_name,:offered_date,:offered_start,:offered_end,:offered_type,
                  :recipient_date,:recipient_start,:recipient_end,:recipient_type,'offen')"
            );
            $insert->execute([
                'team_id'=>$teamId,'sender'=>$actorUserId,'recipient'=>$recipientId,
                'offered_shift'=>$offeredShiftId,'recipient_shift'=>$recipientShiftId,
                'sender_name'=>$own['display_name'],'recipient_name'=>$other['display_name'],
                'offered_date'=>$own['date_value'],'offered_start'=>$own['start_time'],'offered_end'=>$own['end_time'],
                'offered_type'=>$own['type_code'],'recipient_date'=>$other['date_value'],
                'recipient_start'=>$other['start_time'],'recipient_end'=>$other['end_time'],'recipient_type'=>$other['type_code'],
            ]);
            $id=(int)$this->database->lastInsertId();
            $this->audit($teamId,$actorUserId,'shift_swap.created',$id,$recipientId,[
                'offered_shift_id'=>$offeredShiftId,'recipient_shift_id'=>$recipientShiftId
            ]);
            Database::commit($this->database);
            return ['id'=>(string)$id,'status'=>'offen'];
        } catch (\Throwable $e) {
            if(Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $e;
        }
    }

    /** Liefert für Mitarbeiter eingehende Angebote, eigene Vorgänge und Verlauf. */
    public function listForEmployee(int $teamId,int $userId): array
    {
        $q=$this->database->prepare(
            "SELECT * FROM shift_swap_offers
             WHERE team_id=:team_id AND (offered_by_user_id=:sender OR recipient_user_id=:recipient)
             ORDER BY created_at DESC,id DESC"
        );
        $q->execute(['team_id'=>$teamId,'sender'=>$userId,'recipient'=>$userId]);
        return array_map(static function(array $r) use($userId):array {
            $incoming=(int)$r['recipient_user_id']===$userId;
            return [
                'id'=>(string)$r['id'],'incoming'=>$incoming,
                'status'=>(string)$r['status'],
                'senderName'=>(string)$r['offered_employee_name'],
                'recipientName'=>(string)$r['recipient_employee_name'],
                'offered'=>['date'=>(string)$r['offered_date'],'start'=>substr((string)$r['offered_start'],0,5),
                    'end'=>substr((string)$r['offered_end'],0,5),'typeCode'=>(string)($r['offered_type_code']??'')],
                'requested'=>['date'=>(string)$r['recipient_date'],'start'=>substr((string)$r['recipient_start'],0,5),
                    'end'=>substr((string)$r['recipient_end'],0,5),'typeCode'=>(string)($r['recipient_type_code']??'')],
                'createdAt'=>(string)$r['created_at'],'updatedAt'=>(string)$r['updated_at'],
            ];
        },$q->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Offene und angenommene Tauschvorgänge für die administrative Umsetzung. */
    public function listForTeamLead(int $teamId): array
    {
        $q=$this->database->prepare(
            "SELECT * FROM shift_swap_offers WHERE team_id=:team_id AND status IN ('offen','angenommen')
             ORDER BY CASE status WHEN 'angenommen' THEN 0 WHEN 'offen' THEN 1 ELSE 2 END, created_at, id"
        );
        $q->execute(['team_id'=>$teamId]);
        return array_map(static fn(array $r):array=>[
            'id'=>(string)$r['id'],'status'=>(string)$r['status'],
            'senderName'=>(string)$r['offered_employee_name'],'recipientName'=>(string)$r['recipient_employee_name'],
            'offeredDate'=>(string)$r['offered_date'],'offeredStart'=>substr((string)$r['offered_start'],0,5),
            'offeredEnd'=>substr((string)$r['offered_end'],0,5),'offeredType'=>(string)($r['offered_type_code']??''),
            'recipientDate'=>(string)$r['recipient_date'],'recipientStart'=>substr((string)$r['recipient_start'],0,5),
            'recipientEnd'=>substr((string)$r['recipient_end'],0,5),'recipientType'=>(string)($r['recipient_type_code']??''),
            'createdAt'=>(string)$r['created_at']
        ],$q->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Empfänger nimmt an oder lehnt ab; bei Annahme wird noch nichts im Dienstplan geändert. */
    public function respond(int $teamId,int $userId,int $offerId,string $decision): array
    {
        if(!in_array($decision,['angenommen','abgelehnt'],true)) throw new RuntimeException('Ungültige Tauschentscheidung.');
        Database::beginTransaction($this->database);
        try {
            $q=$this->database->prepare('SELECT * FROM shift_swap_offers WHERE id=:id AND team_id=:team_id LIMIT 1' . Database::forUpdateClause($this->database));
            $q->execute(['id'=>$offerId,'team_id'=>$teamId]); $r=$q->fetch(PDO::FETCH_ASSOC);
            if(!$r || (int)$r['recipient_user_id']!==$userId) throw new RuntimeException('Dieses Tauschangebot ist nicht für dein Konto bestimmt.');
            if($r['status']!=='offen') throw new RuntimeException('Dieses Tauschangebot wurde bereits beantwortet.');
            if($decision==='angenommen') $this->assertSwapStillPossible($teamId,$r);
            $u=$this->database->prepare("UPDATE shift_swap_offers SET status=:status WHERE id=:id AND team_id=:team_id AND status='offen'");
            $u->execute(['status'=>$decision,'id'=>$offerId,'team_id'=>$teamId]);
            if($u->rowCount()!==1) throw new RuntimeException('Das Tauschangebot wurde zwischenzeitlich bearbeitet.');
            $this->audit($teamId,$userId,$decision==='angenommen'?'shift_swap.accepted':'shift_swap.rejected',$offerId,(int)$r['offered_by_user_id'],[]);
            Database::commit($this->database);
            return ['id'=>(string)$offerId,'status'=>$decision];
        } catch(\Throwable $e) {
            if(Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $e;
        }
    }

    /** Teamleitung setzt den bereits angenommenen Tausch atomar im Dienstplan um. */
    public function apply(int $teamId,int $actorUserId,int $offerId): array
    {
        Database::beginTransaction($this->database);
        try {
            $q=$this->database->prepare('SELECT * FROM shift_swap_offers WHERE id=:id AND team_id=:team_id LIMIT 1' . Database::forUpdateClause($this->database));
            $q->execute(['id'=>$offerId,'team_id'=>$teamId]); $r=$q->fetch(PDO::FETCH_ASSOC);
            if(!$r || $r['status']!=='angenommen') throw new RuntimeException('Der Tausch ist nicht mehr zur Umsetzung vorgemerkt.');
            $this->assertSwapStillPossible($teamId,$r);
            $first=(int)$r['offered_shift_id']; $second=(int)$r['recipient_shift_id'];
            $shiftQ=$this->database->prepare('SELECT id,employee_user_id,date_value,start_time,end_time,type_code,type_name,is_pool_open FROM shifts WHERE team_id=:team_id AND id IN (:first_id,:second_id) ORDER BY id' . Database::forUpdateClause($this->database));
            $shiftQ->execute(['team_id'=>$teamId,'first_id'=>$first,'second_id'=>$second]);
            $shifts=$shiftQ->fetchAll(PDO::FETCH_ASSOC);
            if(count($shifts)!==2) throw new RuntimeException('Einer der Dienste wurde inzwischen gelöscht. Der Tausch kann nicht umgesetzt werden.');
            $byId=[]; foreach($shifts as $item) $byId[(int)$item['id']]=$item;
            $firstBefore=$byId[$first]; $secondBefore=$byId[$second];
            $a=$this->database->prepare("UPDATE shifts SET employee_user_id=:new_user,employee_id=:new_employee,updated_at=CURRENT_TIMESTAMP WHERE id=:id AND team_id=:team_id");
            $a->execute(['new_user'=>(int)$r['recipient_user_id'],'new_employee'=>'user-'.(int)$r['recipient_user_id'],'id'=>$first,'team_id'=>$teamId]);
            $a->execute(['new_user'=>(int)$r['offered_by_user_id'],'new_employee'=>'user-'.(int)$r['offered_by_user_id'],'id'=>$second,'team_id'=>$teamId]);
            $changeService = new ScheduleChangeService($this->database);
            $changeService->record(
                $teamId, $actorUserId, (string) $firstBefore['date_value'], 'assignment_changed',
                [
                    'date' => (string) $firstBefore['date_value'],
                    'start' => substr((string) $firstBefore['start_time'], 0, 5),
                    'end' => substr((string) $firstBefore['end_time'], 0, 5),
                    'typeCode' => (string) ($firstBefore['type_code'] ?? ''),
                    'typeName' => (string) ($firstBefore['type_name'] ?? ''),
                    'employeeId' => (int) $r['offered_by_user_id'],
                    'employeeName' => (string) $r['offered_employee_name'],
                    'isPoolOpen' => false,
                ],
                [
                    'date' => (string) $firstBefore['date_value'],
                    'start' => substr((string) $firstBefore['start_time'], 0, 5),
                    'end' => substr((string) $firstBefore['end_time'], 0, 5),
                    'typeCode' => (string) ($firstBefore['type_code'] ?? ''),
                    'typeName' => (string) ($firstBefore['type_name'] ?? ''),
                    'employeeId' => (int) $r['recipient_user_id'],
                    'employeeName' => (string) $r['recipient_employee_name'],
                    'isPoolOpen' => false,
                ],
                $first
            );
            $changeService->record(
                $teamId, $actorUserId, (string) $secondBefore['date_value'], 'assignment_changed',
                [
                    'date' => (string) $secondBefore['date_value'],
                    'start' => substr((string) $secondBefore['start_time'], 0, 5),
                    'end' => substr((string) $secondBefore['end_time'], 0, 5),
                    'typeCode' => (string) ($secondBefore['type_code'] ?? ''),
                    'typeName' => (string) ($secondBefore['type_name'] ?? ''),
                    'employeeId' => (int) $r['recipient_user_id'],
                    'employeeName' => (string) $r['recipient_employee_name'],
                    'isPoolOpen' => false,
                ],
                [
                    'date' => (string) $secondBefore['date_value'],
                    'start' => substr((string) $secondBefore['start_time'], 0, 5),
                    'end' => substr((string) $secondBefore['end_time'], 0, 5),
                    'typeCode' => (string) ($secondBefore['type_code'] ?? ''),
                    'typeName' => (string) ($secondBefore['type_name'] ?? ''),
                    'employeeId' => (int) $r['offered_by_user_id'],
                    'employeeName' => (string) $r['offered_employee_name'],
                    'isPoolOpen' => false,
                ],
                $second
            );
            $months=array_unique([substr((string)$r['offered_date'],0,7),substr((string)$r['recipient_date'],0,7)]);
            foreach($months as $month){
                $monthStatusSql = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? "INSERT INTO monthly_plan_statuses(team_id,month_key,status,updated_by)
                       VALUES(:team_id,:month_key,'bearbeitung',:actor_id)
                       ON CONFLICT(team_id,month_key) DO UPDATE SET
                           status='bearbeitung',updated_by=excluded.updated_by"
                    : "INSERT INTO monthly_plan_statuses(team_id,month_key,status,updated_by)
                       VALUES(:team_id,:month_key,'bearbeitung',:actor_id)
                       ON DUPLICATE KEY UPDATE status='bearbeitung',updated_by=VALUES(updated_by)";
                $m=$this->database->prepare($monthStatusSql);
                $m->execute(['team_id'=>$teamId,'month_key'=>$month,'actor_id'=>$actorUserId]);
            }
            $u=$this->database->prepare("UPDATE shift_swap_offers SET status='umgesetzt',applied_by=:actor_id WHERE id=:id AND team_id=:team_id AND status='angenommen'");
            $u->execute(['actor_id'=>$actorUserId,'id'=>$offerId,'team_id'=>$teamId]);
            if($u->rowCount()!==1) throw new RuntimeException('Der Tausch wurde zwischenzeitlich bereits umgesetzt.');
            $this->audit($teamId,$actorUserId,'shift_swap.applied',$offerId,(int)$r['offered_by_user_id'],[
                'offered_shift_id'=>$first,'recipient_shift_id'=>$second,'months'=>$months
            ]);
            Database::commit($this->database);

            // Pro administrativer Umsetzung wird genau eine Benachrichtigung erzeugt.
            $notificationQueued = (new NtfyNotificationService($this->database))->sendSwapApplied(
                $teamId,
                (string) $r['offered_employee_name'],
                (string) $r['recipient_employee_name'],
                (string) $r['offered_date'],
                (string) $r['recipient_date']
            );

            return ['id'=>(string)$offerId,'status'=>'umgesetzt','months'=>$months,'notification_queued'=>$notificationQueued];
        } catch(\Throwable $e) {
            if(Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $e;
        }
    }

    /** Prüft beim Annehmen und unmittelbar vor der Umsetzung alle Überschneidungen erneut. */
    private function assertSwapStillPossible(int $teamId,array $r): void
    {
        $ids=[(int)$r['offered_shift_id'],(int)$r['recipient_shift_id']];
        $q=$this->database->prepare('SELECT id,employee_user_id,date_value,start_time,end_time FROM shifts
            WHERE team_id=:team_id AND id IN (:first_id,:second_id) ORDER BY id' . Database::forUpdateClause($this->database));
        $q->execute(['team_id'=>$teamId,'first_id'=>$ids[0],'second_id'=>$ids[1]]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==2) throw new RuntimeException('Einer der Dienste ist nicht mehr vorhanden.');
        $byId=[]; foreach($rows as $row) $byId[(int)$row['id']]=$row;
        $first=$byId[$ids[0]]; $second=$byId[$ids[1]];
        if((int)$first['employee_user_id']!==(int)$r['offered_by_user_id']
            || (int)$second['employee_user_id']!==(int)$r['recipient_user_id']) {
            throw new RuntimeException('Die Zuordnung eines Dienstes hat sich inzwischen geändert.');
        }
        // Beide Konten und Mitgliedschaften müssen auch zum Zeitpunkt der Umsetzung aktiv sein.
        $active=$this->database->prepare(
            "SELECT COUNT(DISTINCT u.id) FROM users u
             INNER JOIN team_memberships tm ON tm.user_id=u.id AND tm.team_id=:team_id
             INNER JOIN user_roles ur ON ur.user_id=u.id AND ur.team_id=tm.team_id AND ur.role_key='employee'
             WHERE u.id IN (:sender,:recipient) AND u.is_active=1 AND tm.is_active=1"
        );
        $active->execute(['team_id'=>$teamId,'sender'=>(int)$r['offered_by_user_id'],'recipient'=>(int)$r['recipient_user_id']]);
        if((int)$active->fetchColumn()!==2) throw new RuntimeException('Einer der beiden Mitarbeiter ist nicht mehr aktiv. Der Tausch kann nicht umgesetzt werden.');

        foreach([[$first,(int)$r['recipient_user_id']],[$second,(int)$r['offered_by_user_id']]] as [$shift,$targetUser]){
            $start=new DateTimeImmutable($shift['date_value'].' '.substr((string)$shift['start_time'],0,8));
            $end=new DateTimeImmutable($shift['date_value'].' '.substr((string)$shift['end_time'],0,8));
            if($end<=$start) $end=$end->modify('+1 day');
            $q2=$this->database->prepare('SELECT date_value,start_time,end_time FROM shifts
                WHERE team_id=:team_id AND employee_user_id=:user_id
                  AND date_value BETWEEN :from_date AND :until_date
                  AND id NOT IN (:first_id,:second_id)');
            $q2->execute([
                'team_id'=>$teamId,'user_id'=>$targetUser,
                'from_date'=>(new DateTimeImmutable($shift['date_value']))->modify('-1 day')->format('Y-m-d'),
                'until_date'=>(new DateTimeImmutable($shift['date_value']))->modify('+1 day')->format('Y-m-d'),
                'first_id'=>$ids[0],'second_id'=>$ids[1]
            ]);
            foreach($q2->fetchAll(PDO::FETCH_ASSOC) as $existing){
                $es=new DateTimeImmutable($existing['date_value'].' '.substr((string)$existing['start_time'],0,8));
                $ee=new DateTimeImmutable($existing['date_value'].' '.substr((string)$existing['end_time'],0,8));
                if($ee<=$es) $ee=$ee->modify('+1 day');
                if($start<$ee && $end>$es) throw new RuntimeException('Der Tausch würde bei einem Mitarbeiter zu einer zeitlichen Überschneidung führen.');
            }
        }
    }

    /** Schreibt ein Audit-Ereignis mit den Identitäten des handelnden und betroffenen Kontos. */
    private function audit(int $teamId,int $actorId,string $event,int $offerId,int $subjectId,array $metadata): void
    {
        $q=$this->database->prepare('SELECT id,display_name,email FROM users WHERE id IN (:actor,:subject)');
        $q->execute(['actor'=>$actorId,'subject'=>$subjectId]); $users=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $u) $users[(int)$u['id']]=$u;
        $actor=$users[$actorId]??['display_name'=>'Unbekannt','email'=>''];
        $subject=$users[$subjectId]??['display_name'=>'Unbekannt','email'=>''];
        $a=$this->database->prepare('INSERT INTO audit_events
            (team_id,actor_user_id,actor_display_name,actor_email,event_type,object_type,object_id,
             subject_display_name,subject_email,metadata_json)
            VALUES(:team_id,:actor_id,:actor_name,:actor_email,:event,\'shift_swap\',:object_id,:subject_name,:subject_email,:metadata)');
        $a->execute([
            'team_id'=>$teamId,'actor_id'=>$actorId,'actor_name'=>$actor['display_name'],'actor_email'=>$actor['email'],
            'event'=>$event,'object_id'=>(string)$offerId,'subject_name'=>$subject['display_name'],
            'subject_email'=>$subject['email'],'metadata'=>json_encode($metadata,JSON_THROW_ON_ERROR)
        ]);
    }
}
