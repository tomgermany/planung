<?php
declare(strict_types=1);

use App\Config\Database;
use App\Security\LoginRateLimiter;
use App\Services\ContractHoursService;
use App\Services\MonthPlanService;
use App\Services\ScheduleChangeService;

require_once dirname(__DIR__) . '/src/Config/Database.php';
require_once dirname(__DIR__) . '/src/Security/LoginRateLimiter.php';
require_once dirname(__DIR__) . '/src/Services/ContractHoursService.php';
require_once dirname(__DIR__) . '/src/Services/MonthPlanService.php';
require_once dirname(__DIR__) . '/src/Services/ScheduleChangeService.php';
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
    'monthly_plan_statuses', 'ntfy_notifications', 'free_requests',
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
$monthPlan->setStatus($teamId, $userId, '2027-01', 'bearbeitung');
assertSqliteSchema(
    $monthPlan->getStatus($teamId, '2027-01')['published_at'] === $publishedAt,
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
$monthPlan->setStatus($teamId, $userId, '2027-02', 'bearbeitung');
$changeService->record($teamId, $userId, '2027-02-12', 'created', null, [
    'date' => '2027-02-12', 'start' => '06:00', 'end' => '14:00',
    'typeCode' => 'FD', 'employeeId' => $userId,
], 124);
assertSqliteSchema(
    count($changeService->listForTeam($teamId)) === 1,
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
