<?php
declare(strict_types=1);

use App\Config\Database;
use App\Services\MonthPlanService;
use App\Services\PlanBackupService;

require_once dirname(__DIR__) . '/src/Config/Database.php';
require_once dirname(__DIR__) . '/src/Services/MonthPlanService.php';
require_once dirname(__DIR__) . '/src/Services/NtfyNotificationService.php';
require_once dirname(__DIR__) . '/src/Services/PlanBackupService.php';

function assertPlanBackup(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$database = Database::connect();
// Der Test läuft unabhängig von der produktiven Datenbank ausschließlich in SQLite.
assertPlanBackup($database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite', 'Der Plan-Backup-Test benötigt SQLite.');

$database->exec("INSERT INTO teams (name, schedule_model) VALUES ('Backup-Testteam', 'rotation')");
$teamId = (int) $database->lastInsertId();

$user = $database->prepare(
    "INSERT INTO users (email, password_hash, display_name) VALUES (:email, 'test-hash', :name)"
);
$user->execute(['email' => 'backup-test@example.invalid', 'name' => 'MitarbeiterD']);
$actorId = (int) $database->lastInsertId();

$monthPlan = new MonthPlanService($database);
$monthPlan->setStatus($teamId, $actorId, '2027-02', 'fertig');
$publishedAtFebruary = $monthPlan->getStatus($teamId, '2027-02')['published_at'];

$insertShift = $database->prepare(
    'INSERT INTO shifts
        (team_id, employee_id, employee_user_id, date_value, start_time, end_time,
         type_code, type_name, note, created_by)
     VALUES
        (:team_id, :employee_id, :employee_user_id, :date_value, :start_time, :end_time,
         :type_code, :type_name, :note, :created_by)'
);
$insertShift->execute([
    'team_id' => $teamId,
    'employee_id' => (string) $actorId,
    'employee_user_id' => $actorId,
    'date_value' => '2027-02-10',
    'start_time' => '06:00:00',
    'end_time' => '14:00:00',
    'type_code' => 'FD',
    'type_name' => 'Frühdienst',
    'note' => 'Original',
    'created_by' => $actorId,
]);
$shiftId = (int) $database->lastInsertId();

$service = new PlanBackupService($database);
$first = $service->createYearBackups($teamId, $actorId, 2027);
assertPlanBackup($first['created'] === 1 && $first['unchanged'] === 0, 'Der erste fertige Monat wurde nicht gesichert.');
$firstBackupId = (int) $first['backups'][0]['id'];

$database->prepare('UPDATE shifts SET note = :note WHERE id = :id')
    ->execute(['note' => 'Geändert', 'id' => $shiftId]);
$second = $service->createYearBackups($teamId, $actorId, 2027);
assertPlanBackup($second['created'] === 1, 'Eine geänderte Monatsplanung erhielt keine neue Sicherungsversion.');
assertPlanBackup((int) $second['backups'][0]['version'] === 2, 'Die Versionsnummer wurde nicht erhöht.');

$monthPlan->setStatus($teamId, $actorId, '2027-03', 'fertig');
$insertShift->execute([
    'team_id' => $teamId,
    'employee_id' => (string) $actorId,
    'employee_user_id' => $actorId,
    'date_value' => '2027-03-10',
    'start_time' => '14:00:00',
    'end_time' => '22:00:00',
    'type_code' => 'SD',
    'type_name' => 'Spätdienst',
    'note' => 'März',
    'created_by' => $actorId,
]);
$third = $service->createYearBackups($teamId, $actorId, 2027);
assertPlanBackup($third['created'] === 1 && $third['unchanged'] === 1, 'Unveränderte Monate wurden erneut gesichert oder neue fertige Monate ausgelassen.');
$marchBackupId = (int) $third['backups'][0]['id'];

$pendingRequest = $database->prepare(
    "INSERT INTO free_requests
        (team_id, shift_id, employee_user_id, employee_display_name, employee_email,
         shift_date, start_time, end_time, type_code, type_name, status)
     VALUES
        (:team_id, :shift_id, :employee_id, 'MitarbeiterD', 'backup-test@example.invalid',
         '2027-02-10', '06:00:00', '14:00:00', 'FD', 'Frühdienst', 'offen')"
);
$pendingRequest->execute([
    'team_id' => $teamId,
    'shift_id' => $shiftId,
    'employee_id' => $actorId,
]);
$pendingRestoreBlocked = false;
try {
    $service->restoreMany($teamId, $actorId, [$firstBackupId]);
} catch (RuntimeException $exception) {
    $pendingRestoreBlocked = str_contains($exception->getMessage(), 'offene Frei-Anträge');
}
assertPlanBackup($pendingRestoreBlocked, 'Eine Wiederherstellung trotz offenem Frei-Antrag wurde nicht verhindert.');
$database->exec('DELETE FROM free_requests');

$restored = $service->restoreMany($teamId, $actorId, [$marchBackupId, $firstBackupId]);
assertPlanBackup(
    $restored['months'] === ['2027-02', '2027-03'] && $restored['shift_count'] === 2,
    'Die Mehrmonatswiederherstellung lieferte nicht den erwarteten Zeitraum.'
);
$restoredNote = $database->prepare('SELECT note FROM shifts WHERE id = :id');
$restoredNote->execute(['id' => $shiftId]);
assertPlanBackup($restoredNote->fetchColumn() === 'Original', 'Die frühere Dienstplanversion wurde nicht korrekt wiederhergestellt.');
assertPlanBackup(
    $monthPlan->getStatus($teamId, '2027-02')['status'] === 'fertig'
        && $monthPlan->getStatus($teamId, '2027-02')['published_at'] === $publishedAtFebruary,
    'Status oder ursprünglicher Veröffentlichungszeitpunkt wurden nicht wiederhergestellt.'
);

$audit = $database->query(
    "SELECT actor_display_name, team_id, event_type, metadata_json
     FROM audit_events WHERE event_type = 'Wiederhergestellt'"
)->fetch(PDO::FETCH_ASSOC);
assertPlanBackup(is_array($audit), 'Die Wiederherstellung wurde nicht im Audit-Protokoll festgehalten.');
$metadata = json_decode((string) $audit['metadata_json'], true, 512, JSON_THROW_ON_ERROR);
assertPlanBackup(
    $audit['actor_display_name'] === 'MitarbeiterD'
        && (int) $audit['team_id'] === $teamId
        && ($metadata['period'] ?? null) === '2027-02 bis 2027-03'
        && ($metadata['actor_role'] ?? null) === 'Teamleitung'
        && !array_key_exists('shifts', $metadata),
    'Das Audit enthält nicht genau die geforderten Aktions- und Akteursangaben oder enthält Dienstplandaten.'
);

$database->prepare('UPDATE plan_backups SET snapshot_json = :payload WHERE id = :id')
    ->execute(['payload' => '{"shifts":[]}', 'id' => $firstBackupId]);
$integrityRejected = false;
try {
    $service->restoreMany($teamId, $actorId, [$firstBackupId]);
} catch (RuntimeException) {
    $integrityRejected = true;
}
assertPlanBackup($integrityRejected, 'Eine manipulierte Sicherung wurde ohne Hashfehler wiederhergestellt.');

echo "Dienstplansicherungen erfolgreich geprüft: Versionierung, Mehrmonatswiederherstellung, Audit und Integritätsprüfung." . PHP_EOL;
