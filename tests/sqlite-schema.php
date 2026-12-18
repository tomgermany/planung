<?php
declare(strict_types=1);

use App\Config\Database;
use App\Security\LoginRateLimiter;
use App\Services\ContractHoursService;
use App\Services\MonthPlanService;
use App\Services\ScheduleChangeService;
use App\Services\FreeRequestService;
use App\Services\ShiftSwapService;

require_once dirname(__DIR__) . '/src/Config/Database.php';
require_once dirname(__DIR__) . '/src/Security/LoginRateLimiter.php';
require_once dirname(__DIR__) . '/src/Services/ContractHoursService.php';
require_once dirname(__DIR__) . '/src/Services/MonthPlanService.php';
require_once dirname(__DIR__) . '/src/Services/ScheduleChangeService.php';
require_once dirname(__DIR__) . '/src/Services/FreeRequestService.php';
require_once dirname(__DIR__) . '/src/Services/ShiftSwapService.php';
require_once dirname(__DIR__) . '/src/Services/NtfyNotificationService.php';

/**
 * Prüft das vollständige SQLite-Neuanlageschema über dieselbe Verbindung,
 * die auch die Anwendung verwendet. Die Datenbank liegt nur im Arbeitsspeicher.
 */
function assertSqliteSchema(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "PDO_SQLITE ist für diesen Test erforderlich." . PHP_EOL);
    exit(1);
}

$database = Database::connect();
assertSqliteSchema($database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite', 'SQLite-Treiber wurde nicht ausgewählt.');

$tables = $database->query(
    "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
)->fetchAll(PDO::FETCH_COLUMN);

$requiredTables = [
    'teams', 'users', 'login_rate_limits', 'team_settings', 'team_memberships',
    'user_roles', 'audit_events', 'employee_contract_hours', 'shifts',
    'monthly_plan_statuses', 'plan_backups', 'ntfy_notifications', 'free_requests',
    'shift_swap_offers', 'team_absences', 'rotation_slots', 'year_plan_runs',
    'mobile_devices', 'mobile_refresh_tokens', 'mobile_access_tokens', 'mobile_device_team_restrictions',
    'app_maintenance_state',
];

foreach ($requiredTables as $table) {
    assertSqliteSchema(in_array($table, $tables, true), 'SQLite-Tabelle fehlt: ' . $table);
}
assertSqliteSchema(
    !in_array('schedule_changes', $tables, true)
        && !in_array('schedule_change_recipients', $tables, true),
    'Die redundanten Dienstplanänderungstabellen dürfen nicht mehr angelegt werden.'
);

$foreignKeysEnabled = (int) $database->query('PRAGMA foreign_keys')->fetchColumn();
assertSqliteSchema($foreignKeysEnabled === 1, 'SQLite-Fremdschlüssel sind nicht aktiviert.');

// BEGIN IMMEDIATE muss für konkurrierende Schreibvorgänge als PDO-Transaktion erkennbar sein.
Database::beginTransaction($database);
assertSqliteSchema(Database::inTransaction($database), 'SQLite-Schreibtransaktion wurde nicht korrekt geöffnet.');
Database::rollBack($database);
assertSqliteSchema(!Database::inTransaction($database), 'SQLite-Schreibtransaktion wurde nicht korrekt zurückgerollt.');
Database::beginTransaction($database);
Database::commit($database);
assertSqliteSchema(!Database::inTransaction($database), 'SQLite-Schreibtransaktion wurde nicht korrekt bestätigt.');
assertSqliteSchema(Database::forUpdateClause($database) === '', 'SQLite darf keine FOR-UPDATE-Klausel erhalten.');

$database->exec(
    "INSERT INTO teams (name, schedule_model) VALUES ('Testteam', 'rotation')"
);
$teamId = (int) $database->lastInsertId();

$user = $database->prepare(
    "INSERT INTO users (email, password_hash, display_name) VALUES (:email, :password, :name)"
);
$user->execute([
    'email' => 'sqlite-test@example.invalid',
    'password' => 'test-hash',
    'name' => 'SQLite Test',
]);
$userId = (int) $database->lastInsertId();

$membership = $database->prepare(
    'INSERT INTO team_memberships (team_id, user_id) VALUES (:team_id, :user_id)'
);
$membership->execute(['team_id' => $teamId, 'user_id' => $userId]);

$role = $database->prepare(
    "INSERT INTO user_roles (user_id, team_id, role_key) VALUES (:user_id, :team_id, 'team_lead')"
);
$role->execute(['user_id' => $userId, 'team_id' => $teamId]);
$employeeRole = $database->prepare(
    "INSERT INTO user_roles (user_id, team_id, role_key) VALUES (:user_id, :team_id, 'employee')"
);
$employeeRole->execute(['user_id' => $userId, 'team_id' => $teamId]);

$roleCount = (int) $database->query('SELECT COUNT(*) FROM user_roles')->fetchColumn();
assertSqliteSchema($roleCount === 2, 'SQLite konnte mehrere Teamrollen nicht speichern.');

// Die beiden fachlichen MySQL-Upserts müssen ihre SQLite-ON-CONFLICT-Varianten nutzen.
$contractHours = new ContractHoursService($database);
$contractHours->save($teamId, $userId, $userId, '2027-01', 2000, null);
$contractHours->save($teamId, $userId, $userId, '2027-01', 3200, null);
$hours = $contractHours->listForTeam($teamId);
assertSqliteSchema(
    count($hours) === 1 && $hours[0]['weeklyHundredths'] === 3200,
    'SQLite-Vertragssollstunden-Upsert hat den bestehenden Monatseintrag nicht aktualisiert.'
);

$monthPlan = new MonthPlanService($database);
$monthPlan->setStatus($teamId, $userId, '2027-01', 'bearbeitung');
$monthPlan->setStatus($teamId, $userId, '2027-01', 'fertig');
$publishedAt = $monthPlan->getStatus($teamId, '2027-01')['published_at'];
assertSqliteSchema(
    $monthPlan->getStatus($teamId, '2027-01')['status'] === 'fertig'
        && is_string($publishedAt) && $publishedAt !== '',
    'SQLite-Monatsstatus hat den ersten Veröffentlichungszeitpunkt nicht gespeichert.'
);
assertSqliteSchema(
    $monthPlan->reopenAfterChange($teamId, $userId, '2027-01', 'test_shift_change'),
    'SQLite hat einen veröffentlichten Monat nach einer Dienständerung nicht wieder geöffnet.'
);
assertSqliteSchema(
    $monthPlan->getStatus($teamId, '2027-01')['status'] === 'bearbeitung'
        && $monthPlan->getStatus($teamId, '2027-01')['published_at'] === $publishedAt,
    'SQLite hat den Veröffentlichungszeitpunkt beim Wiederöffnen des Monats verloren.'
);

// Nur Änderungen an bereits veröffentlichten Monaten werden im vorhandenen Audit-Protokoll
// geführt und daraus für die persönliche sowie teamweite Ansicht abgeleitet.
$changeService = new ScheduleChangeService($database);
$changeService->record($teamId, $userId, '2027-01-12', 'created', null, [
    'date' => '2027-01-12', 'start' => '06:00', 'end' => '14:00',
    'typeCode' => 'FD', 'employeeId' => $userId, 'isPoolOpen' => false,
], 123);
$myChanges = $changeService->listForEmployee($teamId, $userId);
$teamChanges = $changeService->listForTeam($teamId);
assertSqliteSchema(
    count($myChanges) === 1 && count($teamChanges) === 1
        && $myChanges[0]['changeType'] === 'created',
    'SQLite hat eine veröffentlichte Dienstplanänderung nicht beiden getrennten Ansichten bereitgestellt.'
);

/* Frei und Tausch werden aus ihren vorhandenen Abschluss-Auditereignissen abgeleitet. */
$otherUser = $database->prepare(
    "INSERT INTO users (email, password_hash, display_name) VALUES (:email, :password, :name)"
);
$otherUser->execute([
    'email' => 'sqlite-other@example.invalid',
    'password' => 'test-hash',
    'name' => 'SQLite Andere',
]);
$otherUserId = (int) $database->lastInsertId();
$membership->execute(['team_id' => $teamId, 'user_id' => $otherUserId]);
$employeeRole->execute(['user_id' => $otherUserId, 'team_id' => $teamId]);

$freeRequest = $database->prepare(
    "INSERT INTO free_requests
        (team_id, shift_id, employee_user_id, employee_display_name, employee_email,
         shift_date, start_time, end_time, type_code, type_name, status)
     VALUES
        (:team_id, 321, :employee_id, 'SQLite Test', 'sqlite-test@example.invalid',
         '2027-01-13', '06:00:00', '14:00:00', 'FD', 'Frühdienst', 'genehmigt')"
);
$freeRequest->execute(['team_id' => $teamId, 'employee_id' => $userId]);
$freeRequestId = (int) $database->lastInsertId();
$freeAudit = $database->prepare(
    "INSERT INTO audit_events
        (team_id, actor_user_id, actor_display_name, actor_email, event_type,
         object_type, object_id, subject_display_name, subject_email, metadata_json)
     VALUES
        (:team_id, :actor_id, 'SQLite Test', 'sqlite-test@example.invalid',
         'free_request.approved', 'free_request', :object_id,
         'SQLite Test', 'sqlite-test@example.invalid', :metadata)"
);
$freeAudit->execute([
    'team_id' => $teamId,
    'actor_id' => $userId,
    'object_id' => (string) $freeRequestId,
    'metadata' => json_encode(['shift_deleted' => true], JSON_THROW_ON_ERROR),
]);

$swap = $database->prepare(
    "INSERT INTO shift_swap_offers
        (team_id, offered_by_user_id, recipient_user_id, offered_shift_id, recipient_shift_id,
         offered_employee_name, recipient_employee_name, offered_date, offered_start, offered_end,
         offered_type_code, recipient_date, recipient_start, recipient_end, recipient_type_code,
         status, applied_by)
     VALUES
        (:team_id, :offered_by, :recipient, 322, 323,
         'SQLite Test', 'SQLite Andere', '2027-01-14', '06:00:00', '14:00:00',
         'FD', '2027-01-15', '14:00:00', '22:00:00', 'SD',
         'umgesetzt', :applied_by)"
);
$swap->execute([
    'team_id' => $teamId,
    'offered_by' => $userId,
    'recipient' => $otherUserId,
    'applied_by' => $userId,
]);
$swapId = (int) $database->lastInsertId();
$swapAudit = $database->prepare(
    "INSERT INTO audit_events
        (team_id, actor_user_id, actor_display_name, actor_email, event_type,
         object_type, object_id, subject_display_name, subject_email, metadata_json)
     VALUES
        (:team_id, :actor_id, 'SQLite Test', 'sqlite-test@example.invalid',
         'shift_swap.applied', 'shift_swap', :object_id,
         'SQLite Test', 'sqlite-test@example.invalid', '{}')"
);
$swapAudit->execute([
    'team_id' => $teamId,
    'actor_id' => $userId,
    'object_id' => (string) $swapId,
]);

$myChanges = $changeService->listForEmployee($teamId, $userId);
$otherChanges = $changeService->listForEmployee($teamId, $otherUserId);
$teamChanges = $changeService->listForTeam($teamId);
assertSqliteSchema(
    count($myChanges) === 4
        && count(array_filter($myChanges, static fn (array $change): bool => $change['changeType'] === 'deleted')) === 2
        && count(array_filter($myChanges, static fn (array $change): bool => $change['changeType'] === 'created')) === 2,
    'SQLite hat genehmigtes Frei und beide persönlichen Tauschfolgen nicht korrekt abgeleitet.'
);
assertSqliteSchema(
    count($otherChanges) === 2
        && count($teamChanges) === 6,
    'SQLite hat die Gegenseite des Tauschs oder die teamweite Änderungsansicht nicht korrekt abgebildet.'
);
$janTeamChanges = $changeService->listForTeam($teamId, 200, '2027-01');
$febTeamChanges = $changeService->listForTeam($teamId, 200, '2027-02');
assertSqliteSchema(
    count($janTeamChanges) === 6 && count($febTeamChanges) === 0,
    'SQLite hat die Dienstplanänderungen nicht auf den ausgewählten Monat begrenzt.'
);
$freeService = new FreeRequestService($database);
$swapService = new ShiftSwapService($database);
assertSqliteSchema(
    count($freeService->listForEmployee($teamId, $userId, '2027-01')) === 1
        && count($freeService->listForEmployee($teamId, $userId, '2027-02')) === 0
        && count($swapService->listForEmployee($teamId, $userId, '2027-01')) === 1
        && count($swapService->listForEmployee($teamId, $userId, '2027-02')) === 0,
    'SQLite hat Frei-Anträge oder Tauschangebote nicht auf den ausgewählten Monat begrenzt.'
);
$changesBeforeUnpublishedMonth = count($changeService->listForTeam($teamId));
$monthPlan->setStatus($teamId, $userId, '2027-02', 'bearbeitung');
$changeService->record($teamId, $userId, '2027-02-12', 'created', null, [
    'date' => '2027-02-12', 'start' => '06:00', 'end' => '14:00',
    'typeCode' => 'FD', 'employeeId' => $userId,
], 124);
assertSqliteSchema(
    count($changeService->listForTeam($teamId)) === $changesBeforeUnpublishedMonth,
    'SQLite hat eine Änderung vor der ersten Veröffentlichung fälschlich protokolliert.'
);

$settingsUpsert = $database->prepare(
    'INSERT INTO team_settings (team_id, night_shift_credit_percent, updated_by)
     VALUES (:team_id, :percent, :actor_id)
     ON CONFLICT(team_id) DO UPDATE SET
         night_shift_credit_percent = excluded.night_shift_credit_percent,
         updated_by = excluded.updated_by'
);
$settingsUpsert->execute(['team_id' => $teamId, 'percent' => 12.5, 'actor_id' => $userId]);
$settingsUpsert->execute(['team_id' => $teamId, 'percent' => 15.0, 'actor_id' => $userId]);
$creditPercent = (float) $database->query(
    'SELECT night_shift_credit_percent FROM team_settings WHERE team_id = ' . $teamId
)->fetchColumn();
assertSqliteSchema($creditPercent === 15.0, 'SQLite-Team-Einstellungen wurden nicht per Upsert aktualisiert.');

// Der Login-Schutz nutzt eine eigene SQLite-Upsert-Variante und muss Zähler atomar erhöhen.
$rateLimiter = new LoginRateLimiter($database);
for ($attempt = 0; $attempt < 10; $attempt++) {
    $rateLimiter->recordFailure('sqlite-test@example.invalid', '127.0.0.1');
}
assertSqliteSchema(
    $rateLimiter->retryAfter('sqlite-test@example.invalid', '127.0.0.1') > 0,
    'SQLite-Login-Rate-Limit hat den Account-IP-Zähler nicht erkannt.'
);
$rateLimiter->clearAccountIp('sqlite-test@example.invalid', '127.0.0.1');
assertSqliteSchema(
    $rateLimiter->retryAfter('sqlite-test@example.invalid', '127.0.0.1') === 0,
    'SQLite-Login-Rate-Limit hat den Konto-IP-Zähler nicht zurückgesetzt.'
);

try {
    $database->exec(
        "INSERT INTO team_memberships (team_id, user_id) VALUES (999999, 999999)"
    );
    assertSqliteSchema(false, 'SQLite hat einen ungültigen Fremdschlüssel akzeptiert.');
} catch (PDOException) {
    // Erwartet: PRAGMA foreign_keys erzwingt die referenzielle Integrität.
}

// Zusätzlich wird eine persistente Datei getestet, wie sie lokale Installationen verwenden.
$tempDatabasePath = tempnam(sys_get_temp_dir(), 'planung-sqlite-');
if ($tempDatabasePath === false) {
    throw new RuntimeException('Temporäre SQLite-Datei konnte nicht angelegt werden.');
}
unlink($tempDatabasePath);
putenv('APP_DB_PATH=' . $tempDatabasePath);
$fileDatabase = Database::connect();
$fileTableCount = (int) $fileDatabase->query(
    "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
)->fetchColumn();
assertSqliteSchema($fileTableCount === count($requiredTables), 'Persistente SQLite-Datei wurde nicht vollständig initialisiert.');
$fileMode = fileperms($tempDatabasePath);
assertSqliteSchema($fileMode !== false && ($fileMode & 0777) === 0600, 'SQLite-Datei besitzt keine restriktiven Dateirechte.');
unset($fileDatabase);
@unlink($tempDatabasePath);
@unlink($tempDatabasePath . '-wal');
@unlink($tempDatabasePath . '-shm');
putenv('APP_DB_PATH=:memory:');

echo "SQLite-Schema erfolgreich: In-Memory- und Dateidatenbank, Fremdschlüssel, Transaktionen und Login-Rate-Limit geprüft." . PHP_EOL;
