<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Unverbindliche Jahresplanung für Rotationsteams.
 *
 * Die Vorschau verändert niemals die Dienstplantabellen. Erst commit() schreibt
 * nach erneuter Konfliktprüfung die bestätigte Variante in einer Transaktion.
 */
final class YearPlanningService
{
    private const MATRIX = [
        ['ND-WE', 'FD-WE', 'ND', 'FD', 'SD', 'SD-WE'],
        ['FD-WE', 'ND', 'FD', 'SD', 'SD-WE', 'ND-WE'],
        ['ND', 'FD', 'SD', 'SD-WE', 'ND-WE', 'FD-WE'],
        ['FD', 'SD', 'SD-WE', 'ND-WE', 'FD-WE', 'ND'],
        ['SD', 'SD-WE', 'ND-WE', 'FD-WE', 'ND', 'FD'],
        ['SD-WE', 'ND-WE', 'FD-WE', 'ND', 'FD', 'SD'],
    ];

    private const TYPES = [
        'FD' => ['Frühdienst', '06:00:00', '14:00:00', 480, 'FD'],
        'SD' => ['Spätdienst', '14:00:00', '22:00:00', 480, 'SD'],
        'ND' => ['Nachtdienst', '22:00:00', '06:00:00', 60, 'ND'],
        'FD-WE' => ['Frühdienst Wochenende', '06:00:00', '14:00:00', 480, 'FD'],
        'SD-WE' => ['Spätdienst Wochenende', '14:00:00', '22:00:00', 480, 'SD'],
        'ND-WE' => ['Nachtdienst Wochenende', '22:00:00', '06:00:00', 60, 'ND'],
    ];

    public function __construct(private readonly PDO $db) {}

    /** Liefert aktive Mitarbeiter ohne Teamleitungsrolle als verfügbare Rotationsplätze. */
    public function members(int $teamId): array
    {
        $q = $this->db->prepare(
            "SELECT u.id, u.display_name, COALESCE(ch.weekly_hundredths, 0) weekly_hundredths
             FROM team_memberships tm JOIN users u ON u.id=tm.user_id
             LEFT JOIN user_roles ur ON ur.team_id=tm.team_id AND ur.user_id=tm.user_id AND ur.role_key='team_lead'
             LEFT JOIN (
               SELECT c.employee_user_id, c.weekly_hundredths
               FROM employee_contract_hours c
               JOIN (SELECT employee_user_id, MAX(effective_month) em FROM employee_contract_hours
                     WHERE team_id=:cteam AND effective_month<=:last_month GROUP BY employee_user_id) latest
                 ON latest.employee_user_id=c.employee_user_id AND latest.em=c.effective_month
               WHERE c.team_id=:cteam2
             ) ch ON ch.employee_user_id=u.id
             WHERE tm.team_id=:team_id AND tm.is_active=1 AND u.is_active=1 AND ur.user_id IS NULL
             ORDER BY u.created_at, u.id"
        );
        $year = (int) date('Y') + 1;
        $q->execute(['cteam'=>$teamId,'last_month'=>sprintf('%04d-12',$year),'cteam2'=>$teamId,'team_id'=>$teamId]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Gibt die sechs konfigurierten Rotationsplätze zurück. */
    public function slots(int $teamId): array
    {
        $q=$this->db->prepare(
            "SELECT rs.slot_no, rs.employee_user_id, u.display_name
             FROM rotation_slots rs LEFT JOIN users u ON u.id=rs.employee_user_id
             WHERE rs.team_id=:team ORDER BY rs.slot_no"
        );
        $q->execute(['team'=>$teamId]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Speichert die Teamzuordnung zu den sechs nummerierten Rotationsplätzen. */
    public function saveSlots(int $teamId, array $slotIds, int $actorId): void
    {
        if (count($slotIds)!==6 || count(array_unique(array_map('intval',$slotIds)))!==6) {
            throw new RuntimeException('Bitte ordne genau sechs unterschiedliche Mitarbeiter den sechs Rotationsplätzen zu.');
        }
        $this->db->beginTransaction();
        try {
            $valid=$this->db->prepare(
                "SELECT COUNT(*) FROM team_memberships tm JOIN users u ON u.id=tm.user_id
                 WHERE tm.team_id=:team AND tm.is_active=1 AND u.is_active=1 AND tm.user_id=:user
                 AND NOT EXISTS (SELECT 1 FROM user_roles ur WHERE ur.team_id=tm.team_id
                   AND ur.user_id=tm.user_id AND ur.role_key='team_lead')"
            );
            $upsert=$this->db->prepare(
                "INSERT INTO rotation_slots(team_id,slot_no,employee_user_id,updated_by)
                 VALUES(:team,:slot,:employee,:actor)
                 ON DUPLICATE KEY UPDATE employee_user_id=VALUES(employee_user_id),updated_by=VALUES(updated_by)"
            );
            foreach(array_values($slotIds) as $index=>$id) {
                $id=(int)$id; $valid->execute(['team'=>$teamId,'user'=>$id]);
                if((int)$valid->fetchColumn()!==1) throw new RuntimeException('Ein ausgewählter Mitarbeiter ist kein aktives Teammitglied ohne Teamleitungsrolle.');
                $upsert->execute(['team'=>$teamId,'slot'=>$index+1,'employee'=>$id,'actor'=>$actorId]);
            }
            $this->db->commit();
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    /** Berechnet eine Jahresvorschau ohne Datenbankänderungen. */
    public function preview(int $teamId, int $year, bool $includeProvisional=false): array
    {
        if($year<2027 || $year>2035) throw new RuntimeException('Bitte ein Kalenderjahr zwischen 2027 und 2035 auswählen.');
        $slots=$this->slots($teamId);
        if(count($slots)!==6 || count(array_filter($slots,fn($s)=>$s['employee_user_id']!==null))!==6) {
            throw new RuntimeException('Bitte zuerst alle sechs Rotationsplätze in der Jahresplanung zuordnen.');
        }
        $people=[];
        foreach($slots as $s) $people[(int)$s['employee_user_id']]=[
            'id'=>(int)$s['employee_user_id'],'name'=>(string)$s['display_name'],
            'weekly'=>0,'credited'=>0,'assignments'=>0,'weekendDays'=>[],
            'blocks'=>0,'lastEnd'=>null,'lastFamily'=>null,'lastDate'=>null,
        ];
        $ids=array_keys($people);
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        $contracts=$this->db->prepare(
            "SELECT employee_user_id,effective_month,weekly_hundredths FROM employee_contract_hours
             WHERE team_id=? AND employee_user_id IN ($placeholders) AND effective_month<=?
             ORDER BY employee_user_id,effective_month"
        );
        $contracts->execute(array_merge([$teamId],$ids,[sprintf('%04d-12',$year)]));
        $history=[];
        foreach($contracts->fetchAll(PDO::FETCH_ASSOC) as $r) $history[(int)$r['employee_user_id']][]=$r;
        foreach($people as $id=>&$p) {
            $valid=array_values(array_filter($history[$id]??[],fn($r)=>$r['effective_month']<=sprintf('%04d-01',$year)));
            if($valid) $p['weekly']=(int)end($valid)['weekly_hundredths']/100;
        } unset($p);

        $abs=$this->db->prepare(
            "SELECT employee_user_id,start_date,end_date,COALESCE(absence_status,'fest') absence_status,
                    COALESCE(absence_category,'sonstiges') absence_category
             FROM team_absences WHERE team_id=? AND start_date<=? AND end_date>=?"
        );
        $abs->execute([$teamId,sprintf('%04d-12-31',$year),sprintf('%04d-01-01',$year)]);
        $ranges=$abs->fetchAll(PDO::FETCH_ASSOC);
        $isAbsent=static function(int $id,string $date,string $status='fest') use($ranges): bool {
            foreach($ranges as $a) if((int)$a['employee_user_id']===$id && $date>=$a['start_date'] && $date<=$a['end_date']
                && ($a['absence_status']==='fest' || $status==='vorlaeufig')) return true;
            return false;
        };

        $anchor=new DateTimeImmutable('2026-12-28');
        $start=new DateTimeImmutable(sprintf('%04d-01-01',$year));
        $end=new DateTimeImmutable(sprintf('%04d-12-31',$year));
        $days=[]; $conflicts=[]; $warnings=[]; $lastByPerson=[];
        $creditQuery=$this->db->prepare('SELECT night_shift_credit_percent FROM team_settings WHERE team_id=?');
        $creditQuery->execute([$teamId]); $nightPercent=$creditQuery->fetchColumn();
        $nightCredit=(int)round(480*(is_numeric($nightPercent)?(float)$nightPercent:12.5)/100);

        for($date=$start;$date<=$end;$date=$date->modify('+1 day')) {
            $key=$date->format('Y-m-d'); $weekday=(int)$date->format('N');
            $weekIndex=intdiv((int)$anchor->diff($date)->format('%a'),7)%6;
            foreach($slots as $slotIndex=>$slot) {
                $baseId=(int)$slot['employee_user_id']; $code=self::MATRIX[$weekIndex][$slotIndex];
                $scheduled=match($code) {
                    'FD','SD'=>$weekday<=5,
                    'FD-WE','SD-WE'=>$weekday>=6,
                    'ND'=>$weekday<=4,
                    'ND-WE'=>$weekday===7,
                    default=>false
                };
                if(!$scheduled) continue;
                [$name,$from,$to,$credit,$family]=self::TYPES[$code];
                $credit=$family==='ND'?$nightCredit:$credit;
                $startAt=new DateTimeImmutable($key.' '.$from);
                $endAt=new DateTimeImmutable($key.' '.$to);
                if($endAt<=$startAt) $endAt=$endAt->modify('+1 day');
                $candidates=[];
                foreach($people as $id=>$p) {
                    if($isAbsent((int)$id,$key,'fest')) continue;
                    if(!$includeProvisional && $isAbsent((int)$id,$key,'vorlaeufig')) {
                        // Vorläufige Abwesenheiten blockieren nicht automatisch, werden aber im Bericht markiert.
                    }
                    $prev=$lastByPerson[$id]??null;
                    if($prev && $startAt < $prev['end']->modify('+14 hours')) continue;
                    $sameDay=false;
                    foreach($days as $existing) if($existing['employee_id']==$id && $existing['date']===$key) {$sameDay=true;break;}
                    if($sameDay) continue;
                    $score=($id===$baseId?0:30);
                    $target=max(1,$p['weekly']*52);
                    $projected=$p['credited']+$credit;
                    $progress=(int)$start->diff($date)->format('%a')+1;
                    $expected=$target*$progress/365;
                    $score+=max(-12,min(30,($projected-$expected)/max(1,$target)*100));
                    if($weekday>=6) $score+=count($p['weekendDays'])*1.8;
                    if($prev && $prev['family']===$family) $score-=5;
                    if($prev && $prev['family']!==$family) {
                        $order=['FD'=>1,'SD'=>2,'ND'=>3];
                        if(($order[$family]??0)<($order[$prev['family']]??0)) $score+=8;
                        else $score-=2;
                    }
                    if($prev && $prev['date']!==$date->modify('-1 day')->format('Y-m-d')) $score+=1;
                    if($isAbsent((int)$id,$key,'vorlaeufig') && !$includeProvisional) $score+=18;
                    $candidates[]=['id'=>(int)$id,'score'=>$score];
                }
                usort($candidates,fn($a,$b)=>$a['score']<=>$b['score']);
                if(!$candidates) {
                    $conflicts[]=['date'=>$key,'code'=>$code,'message'=>'Keine konfliktfreie Besetzung möglich.','base_employee'=>$people[$baseId]['name']];
                    continue;
                }
                $chosen=$candidates[0]['id']; $person=&$people[$chosen];
                $days[]=['date'=>$key,'employee_id'=>$chosen,'employee_name'=>$person['name'],
                    'code'=>$code,'type_name'=>$name,'start_time'=>$from,'end_time'=>$to,
                    'credited_minutes'=>$credit,'base_employee_id'=>$baseId,'is_replacement'=>$chosen!==$baseId];
                $person['credited']+=$credit; $person['assignments']++;
                if($weekday>=6 || ($code==='ND-WE' && $weekday===7)) $person['weekendDays'][$key]=true;
                $previous=$lastByPerson[$chosen]??null;
                if(!$previous || $previous['date']!==$date->modify('-1 day')->format('Y-m-d')) $person['blocks']++;
                $lastByPerson[$chosen]=['end'=>$endAt,'family'=>$family,'date'=>$key];
                unset($person);
            }
        }

        $report=[];
        foreach($people as $p) {
            $target=(int)round($p['weekly']*52*60);
            $actual=$p['credited'];
            $report[]=['employee_id'=>$p['id'],'employee_name'=>$p['name'],
                'weekly_hours'=>$p['weekly'],'target_hours'=>round($target/60,1),
                'credited_hours'=>round($actual/60,1),'difference_hours'=>round(($actual-$target)/60,1),
                'assignments'=>$p['assignments'],'duty_blocks'=>$p['blocks'],
                'free_weekends'=>max(0, (int)round(52/4.345)-count(array_unique(array_map(
                    fn($d)=>substr($d,0,4).'-'.str_pad((string)(int)ceil((int)substr($d,8,2)/7),2,'0',STR_PAD_LEFT),
                    array_keys($p['weekendDays'])
                ))))];
        }
        // Mehrfachabwesenheiten: pro Datum die Zahl der gleichzeitig abwesenden Personen.
        $absenceOverview=[];
        for($date=$start;$date<=$end;$date=$date->modify('+1 day')) {
            $key=$date->format('Y-m-d'); $count=0;
            foreach($people as $id=>$p) if($isAbsent((int)$id,$key,'fest') || ($includeProvisional && $isAbsent((int)$id,$key,'vorlaeufig'))) $count++;
            if($count>1) $absenceOverview[]=['date'=>$key,'absent_count'=>$count];
        }
        // Konflikt-/Ersatzliste aus der Jahresvorschau mit möglicher Ersatzperson.
        foreach($conflicts as &$c) {
            $c['suggested_substitute']=null;
            foreach($people as $id=>$p) if(!$isAbsent((int)$id,$c['date'],'fest')) {$c['suggested_substitute']=$p['name'];break;}
        } unset($c);
        return ['year'=>$year,'shifts'=>$days,'conflicts'=>$conflicts,'employee_report'=>$report,
            'multiple_absences'=>$absenceOverview,'provisional_absences'=>$includeProvisional,
            'shift_count'=>count($days),'night_credit_percent'=>(float)(is_numeric($nightPercent)?$nightPercent:12.5)];
    }

    /** Schreibt ausschließlich eine konfliktfreie Vorschau; bestehende Jahresdienste bleiben unangetastet. */
    public function commit(int $teamId,int $actorId,int $year,bool $includeProvisional=false): array
    {
        $preview=$this->preview($teamId,$year,$includeProvisional);
        if($preview['conflicts']) throw new RuntimeException('Die Vorschau enthält unbesetzte Dienste. Bitte zuerst die Konflikte lösen.');
        $from=sprintf('%04d-01-01',$year); $until=sprintf('%04d-12-31',$year);
        $this->db->beginTransaction();
        try {
            $exists=$this->db->prepare('SELECT COUNT(*) FROM shifts WHERE team_id=? AND date_value BETWEEN ? AND ?');
            $exists->execute([$teamId,$from,$until]);
            if((int)$exists->fetchColumn()>0) throw new RuntimeException('Im Zieljahr sind bereits Dienste vorhanden. Es wurde nichts überschrieben.');
            $insert=$this->db->prepare(
                'INSERT INTO shifts(team_id,employee_id,employee_user_id,date_value,start_time,end_time,type_code,type_name,note,created_by)
                 VALUES(:team,:employee,:employee_id,:date,:start,:end,:code,:name,NULL,:actor)'
            );
            foreach($preview['shifts'] as $s) $insert->execute([
                'team'=>$teamId,'employee'=>(string)$s['employee_id'],'employee_id'=>$s['employee_id'],
                'date'=>$s['date'],'start'=>$s['start_time'],'end'=>$s['end_time'],
                'code'=>$s['code'],'name'=>$s['type_name'],'actor'=>$actorId
            ]);
            $audit=$this->db->prepare(
                "INSERT INTO audit_events(team_id,actor_user_id,event_type,object_type,object_id,metadata_json)
                 VALUES(?,?,'year_plan.generated','year_plan',?,?)"
            );
            $audit->execute([$teamId,$actorId,(string)$year,json_encode([
                'shift_count'=>$preview['shift_count'],'provisional_absences'=>$includeProvisional
            ],JSON_THROW_ON_ERROR)]);
            $this->db->commit();
            return ['created'=>$preview['shift_count'],'year'=>$year];
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
}
