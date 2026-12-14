<?php
declare(strict_types=1);

/**
 * Prüft das Upgrade-Skript für bestehende SQLite-Datenbanken.
 * Es wird absichtlich nur eine minimale bestehende users-Tabelle angelegt,
 * damit der Test nicht versehentlich das vollständige Neuanlageschema voraussetzt.
 */

function mobileSchemaAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Mobile-Schema-Test fehlgeschlagen: ' . $message);
    }
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "PDO_SQLITE ist für diesen Test erforderlich.\n");
    exit(1);
}

$database = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$database->exec('PRAGMA foreign_keys = ON');

// Simuliert die für Geräte und Teams erforderlichen Kern-Tabellen einer bestehenden Anwendung.
$database->exec('CREATE TABLE teams (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$database->exec(
    'CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL UNIQUE
    )'
);

$upgrade = file_get_contents(dirname(__DIR__) . '/database/sqlite/upgrade-mobile-auth.sql');
if (!is_string($upgrade) || trim($upgrade) === '') {
    throw new RuntimeException('SQLite-Mobile-Upgrade-Skript fehlt oder ist leer.');
}

// Ein zweiter Durchlauf muss gefahrlos sein.
$database->exec($upgrade);
// Simuliert eine ältere Installation ohne Familienablaufindex.
$database->exec('DROP INDEX idx_mobile_refresh_family_expiry');
$database->exec($upgrade);

$tables = $database->query(
    "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'mobile_%' ORDER BY name"
)->fetchAll(PDO::FETCH_COLUMN);
mobileSchemaAssert(
    $tables === ['mobile_access_tokens', 'mobile_device_team_restrictions', 'mobile_devices', 'mobile_refresh_tokens'],
    'Upgrade hat nicht genau die drei erwarteten Tabellen angelegt.'
);
$maintenanceState = $database->query(
    "SELECT last_run_at FROM app_maintenance_state WHERE task_key = 'mobile_token_cleanup'"
)->fetchColumn();
mobileSchemaAssert($maintenanceState === null, 'Wartungsstatus für die automatische Token-Bereinigung fehlt.');

$familyExpiryIndex = $database->query(
    "SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = 'idx_mobile_refresh_family_expiry'"
)->fetchColumn();
mobileSchemaAssert((int) $familyExpiryIndex === 1, 'Index für family_expires_at fehlt.');

$database->exec("INSERT INTO users (email) VALUES ('mobile-test@example.invalid')");
$userId = (int) $database->lastInsertId();

$device = $database->prepare(
    'INSERT INTO mobile_devices (user_id, installation_id, platform, device_name)
     VALUES (:user_id, :installation_id, :platform, :device_name)'
);
$device->execute([
    'user_id' => $userId,
    'installation_id' => 'f2f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'platform' => 'android',
    'device_name' => 'Testgerät',
]);
$deviceId = (int) $database->lastInsertId();

$refresh = $database->prepare(
    'INSERT INTO mobile_refresh_tokens (device_id, token_hash, token_family, expires_at, family_expires_at)
     VALUES (:device_id, :token_hash, :token_family, :expires_at, :family_expires_at)'
);
$refresh->execute([
    'device_id' => $deviceId,
    'token_hash' => hash('sha256', 'refresh-token-test'),
    'token_family' => '8d96b7a4-01a5-4c1b-8f25-123456789abc',
    'expires_at' => '2030-01-01 00:00:00',
    'family_expires_at' => '2030-03-01 00:00:00',
]);

$access = $database->prepare(
    'INSERT INTO mobile_access_tokens (device_id, token_hash, token_family, expires_at)
     VALUES (:device_id, :token_hash, :token_family, :expires_at)'
);
$access->execute([
    'device_id' => $deviceId,
    'token_hash' => hash('sha256', 'access-token-test'),
    'token_family' => '8d96b7a4-01a5-4c1b-8f25-123456789abc',
    'expires_at' => '2030-01-01 00:15:00',
]);

$database->exec("INSERT INTO teams (name) VALUES ('Upgrade-Testteam')");
$teamId = (int) $database->lastInsertId();
$restriction = $database->prepare(
    "INSERT INTO mobile_device_team_restrictions (team_id, device_id, status) VALUES (:team_id, :device_id, 'blocked')"
);
$restriction->execute(['team_id' => $teamId, 'device_id' => $deviceId]);

$database->prepare('DELETE FROM mobile_devices WHERE id = :id')->execute(['id' => $deviceId]);
mobileSchemaAssert(
    (int) $database->query('SELECT COUNT(*) FROM mobile_refresh_tokens')->fetchColumn() === 0
    && (int) $database->query('SELECT COUNT(*) FROM mobile_access_tokens')->fetchColumn() === 0
    && (int) $database->query('SELECT COUNT(*) FROM mobile_device_team_restrictions')->fetchColumn() === 0,
    'Beim Löschen eines Geräts wurden zugehörige Tokens nicht kaskadierend gelöscht.'
);

echo "SQLite-Mobile-Upgrade erfolgreich: idempotente Anlage, Tokenbeziehungen und Kaskadenlöschung geprüft.\n";
