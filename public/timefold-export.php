<?php
declare(strict_types=1);

/**
 * Minimaler Export für den lokalen Timefold-Solver.
 * Keine Zugangsdaten, E-Mail-Adressen, Abwesenheitsgründe oder internen Notizen.
 */
require_once dirname(__DIR__) . '/src/Config/Database.php';
require_once dirname(__DIR__) . '/src/Security/SessionManager.php';

\App\Security\SessionManager::start();
$user = $_SESSION['user'] ?? null;
if (!is_array($user) || !isset($user['id'])) { http_response_code(401); exit('Bitte zuerst anmelden.'); }

$teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
$restVariant = is_string($_GET['rest_variant'] ?? null) ? $_GET['rest_variant'] : 'current';
if (!in_array($restVariant, ['current', 'hours_24_48'], true)) {
    http_response_code(400); exit('Die Ruhezeitvariante ist ungültig.');
}
if (!is_int($teamId) || $teamId < 1 || !is_int($year) || $year < 2027 || $year > 2035) {
    http_response_code(400); exit('Team-ID oder Planungsjahr ist ungültig.');
}

try {
    $db = \App\Config\Database::connect();
    $access = $db->prepare(
        "SELECT t.schedule_model FROM user_roles ur
         INNER JOIN users actor ON actor.id=ur.user_id AND actor.is_active=1
         INNER JOIN teams t ON t.id=ur.team_id AND t.is_active=1
         INNER JOIN team_memberships tm ON tm.team_id=ur.team_id AND tm.user_id=ur.user_id AND tm.is_active=1
         WHERE ur.user_id=:user_id AND ur.team_id=:team_id AND ur.role_key='team_lead' LIMIT 1"
    );
    $access->execute(['user_id'=>(int)$user['id'], 'team_id'=>$teamId]);
    if ($access->fetchColumn() !== 'rotation') { http_response_code(403); exit('Nur aktive Rotationsteams sind zugelassen.'); }

    $slotQuery = $db->prepare(
        "SELECT rs.slot_no, u.id, u.display_name
         FROM rotation_slots rs
         INNER JOIN users u ON u.id=rs.employee_user_id AND u.is_active=1
         INNER JOIN team_memberships tm ON tm.team_id=rs.team_id AND tm.user_id=rs.employee_user_id AND tm.is_active=1
         WHERE rs.team_id=:team_id
           AND NOT EXISTS (SELECT 1 FROM user_roles ur WHERE ur.team_id=rs.team_id
                           AND ur.user_id=rs.employee_user_id AND ur.role_key='team_lead')
         ORDER BY rs.slot_no"
    );
    $slotQuery->execute(['team_id'=>$teamId]);
    $slots = $slotQuery->fetchAll(PDO::FETCH_ASSOC);
    if (count($slots)!==6) throw new RuntimeException('Es müssen genau sechs aktive Rotationsplätze eingerichtet sein.');

    $contractQuery = $db->prepare(
        "SELECT effective_month, weekly_hundredths, monthly_hundredths
         FROM employee_contract_hours
         WHERE team_id=:team_id AND employee_user_id=:employee_id AND effective_month<=:last_month
         ORDER BY effective_month"
    );
    $employees = [];
    foreach ($slots as $slot) {
        $contractQuery->execute(['team_id'=>$teamId, 'employee_id'=>(int)$slot['id'], 'last_month'=>sprintf('%04d-12',$year)]);
        $history = $contractQuery->fetchAll(PDO::FETCH_ASSOC);
        $monthlyWeights = [];
        for ($month=1; $month<=12; $month++) {
            $key=sprintf('%04d-%02d',$year,$month); $current=null;
            foreach ($history as $entry) { if ((string)$entry['effective_month'] <= $key) $current=$entry; else break; }
            if ($current===null) throw new RuntimeException('Vertragsstunden fehlen für '.$slot['display_name'].' ab '.$key.'.');
            $monthlyWeights[] = $current['weekly_hundredths']!==null
                ? (int)$current['weekly_hundredths']
                : (int)round((int)$current['monthly_hundredths']*12/52);
        }
        $employees[] = [
            'id'=>(int)$slot['id'], 'display_name'=>(string)$slot['display_name'],
            'contract_weight'=>array_sum($monthlyWeights),
            'contract_monthly_weekly_hundredths'=>$monthlyWeights
        ];
    }

    $absenceQuery=$db->prepare(
        "SELECT employee_user_id,start_date,end_date,absence_status FROM team_absences
         WHERE team_id=:team_id
           AND employee_user_id IN (SELECT employee_user_id FROM rotation_slots WHERE team_id=:slot_team_id)
           AND start_date<=:year_end AND end_date>=:year_start
         ORDER BY employee_user_id,start_date"
    );
    $absenceQuery->execute([
        'team_id'=>$teamId, 'slot_team_id'=>$teamId,
        'year_start'=>(new DateTimeImmutable(sprintf('%04d-01-01',$year)))->modify('-1 day')->format('Y-m-d'),
        'year_end'=>(new DateTimeImmutable(sprintf('%04d-12-31',$year)))->modify('+1 day')->format('Y-m-d')
    ]);
    $absences=array_map(static fn(array $r):array=>[
        'employee_id'=>(int)$r['employee_user_id'],'start_date'=>(string)$r['start_date'],
        'end_date'=>(string)$r['end_date'],'status'=>(string)$r['absence_status']
    ],$absenceQuery->fetchAll(PDO::FETCH_ASSOC));

    // Die letzten drei Tage vor dem Jahresbeginn sind nötig, um Ruhezeiten über den Jahreswechsel korrekt zu prüfen.
    $priorQuery=$db->prepare(
        "SELECT employee_user_id,date_value,start_time,end_time,type_code FROM shifts
         WHERE team_id=:team_id
           AND employee_user_id IN (SELECT employee_user_id FROM rotation_slots WHERE team_id=:slot_team_id)
           AND date_value BETWEEN :prior_start AND :prior_end
         ORDER BY employee_user_id,date_value DESC,start_time DESC"
    );
    $priorQuery->execute([
        'team_id'=>$teamId, 'slot_team_id'=>$teamId,
        'prior_start'=>(new DateTimeImmutable(sprintf('%04d-01-01',$year)))->modify('-3 days')->format('Y-m-d'),
        'prior_end'=>(new DateTimeImmutable(sprintf('%04d-01-01',$year)))->modify('-1 day')->format('Y-m-d')
    ]);
    $priorByEmployee=[];
    foreach ($priorQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $employeeId=(int)$row['employee_user_id'];
        // Pro Person genügt der letzte Dienst; ein leerer Dienstcode ist für die Regelzuordnung nicht sicher.
        if (isset($priorByEmployee[$employeeId]) || !is_string($row['type_code']) || $row['type_code']==='') continue;
        $priorByEmployee[$employeeId]=[
            'employee_id'=>$employeeId,'date'=>(string)$row['date_value'],
            'start_time'=>(string)$row['start_time'],'end_time'=>(string)$row['end_time'],
            'type_code'=>(string)$row['type_code']
        ];
    }
    $priorShifts=array_values($priorByEmployee);

    $existing=$db->prepare('SELECT COUNT(*) FROM shifts WHERE team_id=:team_id AND date_value BETWEEN :start_date AND :end_date');
    $existing->execute(['team_id'=>$teamId,'start_date'=>sprintf('%04d-01-01',$year),'end_date'=>sprintf('%04d-12-31',$year)]);
    $night=$db->prepare('SELECT night_shift_credit_percent FROM team_settings WHERE team_id=:team_id');
    $night->execute(['team_id'=>$teamId]); $nightPercent=$night->fetchColumn();

    $payload=[
        'schema_version'=>1,'team_id'=>$teamId,'plan_year'=>$year,'exported_by'=>(int)$user['id'],
        'existing_shift_count'=>(int)$existing->fetchColumn(),
        'night_shift_credit_percent'=>is_numeric($nightPercent)?(float)$nightPercent:12.5,
        'rest_variant'=>$restVariant,
        'rotation_slots'=>array_map(static fn(array $r):int=>(int)$r['id'],$slots),
        'employees'=>$employees,'absences'=>$absences,'prior_shifts'=>$priorShifts,'exported_at'=>gmdate('c')
    ];
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="planung-'.$teamId.'-'.$year.'.json"');
    header('Cache-Control: no-store, private'); header('X-Content-Type-Options: nosniff');
    echo json_encode($payload,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Timefold-Export: '.$e->getMessage());
    http_response_code(422); header('Content-Type: text/plain; charset=utf-8');
    echo 'Export nicht möglich: '.$e->getMessage();
}
