<?php
declare(strict_types=1);

use App\Services\MobileAuthService;
use App\Services\MobileDeviceManagementService;

require_once dirname(__DIR__) . '/src/Config/Database.php';
require_once dirname(__DIR__) . '/src/Services/AuthService.php';
require_once dirname(__DIR__) . '/src/Services/MobileAuthService.php';
require_once dirname(__DIR__) . '/src/Services/MobileDeviceManagementService.php';

function mobileAuthAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Mobile-Auth-Test fehlgeschlagen: ' . $message);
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
$schema = file_get_contents(dirname(__DIR__) . '/database/sqlite/schema.sql');
if (!is_string($schema) || trim($schema) === '') {
    throw new RuntimeException('SQLite-Schema fehlt.');
}
$database->exec($schema);

$insertUser = $database->prepare(
    'INSERT INTO users (email, password_hash, display_name, is_active, must_change_password)
     VALUES (:email, :password_hash, :display_name, 1, 0)'
);
$insertUser->execute([
    'email' => 'mobile-auth-test@example.invalid',
    'password_hash' => password_hash('not-used-by-this-service-test', PASSWORD_ARGON2ID),
    'display_name' => 'Mobile Testkonto',
]);
$userId = (int) $database->lastInsertId();

$service = new MobileAuthService($database);
$user = ['id' => $userId, 'must_change_password' => false];

$first = $service->createSession(
    $user,
    'f2f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'android',
    'Android-Testgerät',
    '0.1.0'
);
mobileAuthAssert(isset($first['access_token'], $first['refresh_token']), 'Login hat keine Tokens ausgegeben.');
mobileAuthAssert(strlen($first['access_token']) === 43 && strlen($first['refresh_token']) === 43, 'Tokenformat ist unerwartet.');

$stored = $database->query('SELECT token_hash FROM mobile_access_tokens')->fetchColumn();
mobileAuthAssert(
    is_string($stored) && $stored === hash('sha256', $first['access_token']),
    'Access-Token wurde nicht ausschließlich als SHA-256-Hash gespeichert.'
);
mobileAuthAssert(
    $service->authenticateAccessToken($first['access_token']) !== null,
    'Frisch ausgestelltes Access-Token wird nicht akzeptiert.'
);

$second = $service->refresh($first['refresh_token']);
mobileAuthAssert(
    $service->authenticateAccessToken($second['access_token']) !== null,
    'Nach Rotation ausgestelltes Access-Token wird nicht akzeptiert.'
);
$oldRefresh = $database->prepare('SELECT used_at FROM mobile_refresh_tokens WHERE token_hash = :hash');
$oldRefresh->execute(['hash' => hash('sha256', $first['refresh_token'])]);
$usedAt = $oldRefresh->fetchColumn();
mobileAuthAssert(is_string($usedAt) && $usedAt !== '', 'Altes Refresh-Token wurde nicht als verbraucht markiert.');

$replayDetected = false;
try {
    $service->refresh($first['refresh_token']);
} catch (RuntimeException $exception) {
    $replayDetected = $exception->getMessage() === 'REFRESH_REPLAY_DETECTED';
}
mobileAuthAssert($replayDetected, 'Wiederverwendung eines verbrauchten Refresh-Tokens wurde nicht erkannt.');
mobileAuthAssert(
    $service->authenticateAccessToken($second['access_token']) === null,
    'Nach Replay-Erkennung ist ein Access-Token des Geräts weiterhin gültig.'
);
$deviceState = $database->query('SELECT revoked_at, revoked_reason FROM mobile_devices ORDER BY id LIMIT 1')->fetch();
mobileAuthAssert(
    is_array($deviceState) && $deviceState['revoked_at'] === null,
    'Replay-Erkennung hat die Geräteinstallation fälschlich dauerhaft gesperrt.'
);

// Nach einem Replay bleiben alle alten Tokens ungültig, aber dieselbe Installation
// darf sich nach erneuter Passwortprüfung wieder anmelden.
$reloginAfterReplay = $service->createSession(
    $user,
    'f2f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'android',
    'Android-Testgerät erneut'
);
mobileAuthAssert(
    $service->authenticateAccessToken($reloginAfterReplay['access_token']) !== null,
    'Dieselbe Installation konnte sich nach einem Refresh-Replay nicht erneut anmelden.'
);

// Ein zweites Gerät prüft Abmeldung und benutzerspezifische Geräteverwaltung.
$third = $service->createSession(
    $user,
    'a1f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'ios',
    'iPhone-Testgerät'
);
$devices = $service->listDevices($userId);
mobileAuthAssert(count($devices) === 2, 'Geräteliste enthält nicht beide registrierten Geräte.');
mobileAuthAssert($service->logout($third['access_token']), 'Abmeldung der aktuellen Token-Familie schlug fehl.');
mobileAuthAssert(
    $service->authenticateAccessToken($third['access_token']) === null,
    'Access-Token ist nach Abmeldung weiterhin gültig.'
);

$database->exec("INSERT INTO teams (name) VALUES ('Gerätetest A')");
$teamA = (int) $database->lastInsertId();
$database->exec("INSERT INTO teams (name) VALUES ('Gerätetest B')");
$teamB = (int) $database->lastInsertId();
$membership = $database->prepare('INSERT INTO team_memberships (team_id, user_id) VALUES (:team_id, :user_id)');
$membership->execute(['team_id' => $teamA, 'user_id' => $userId]);
$membership->execute(['team_id' => $teamB, 'user_id' => $userId]);
$management = new MobileDeviceManagementService($database);
$deviceId = (int) $third['device_id'];
mobileAuthAssert($management->manageTeamDevice($teamA, $userId, $deviceId, 'block') === 'blocked', 'Teamgerät konnte nicht gesperrt werden.');
mobileAuthAssert(!$management->isDeviceAllowedInTeam($deviceId, $teamA) && $management->isDeviceAllowedInTeam($deviceId, $teamB), 'Teamsperre wirkt nicht ausschließlich im ausgewählten Team.');
mobileAuthAssert($management->manageTeamDevice($teamA, $userId, $deviceId, 'unblock') === 'active', 'Teamsperre konnte nicht aufgehoben werden.');
mobileAuthAssert($management->manageTeamDevice($teamA, $userId, $deviceId, 'revoke') === 'revoked', 'Dauerhafter Teamwiderruf schlug fehl.');
$loginAfterTeamRevoke = $service->createSession(
    $user,
    'a1f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'ios',
    'iPhone-Testgerät nach Teamwiderruf'
);
mobileAuthAssert(
    $service->authenticateAccessToken($loginAfterTeamRevoke['access_token']) !== null,
    'Ein teambezogener Widerruf hat die globale Geräteanmeldung gesperrt.'
);


// Ein Passwortwechsel widerruft alle nativen Geräte des Benutzerkontos.
$fourth = $service->createSession(
    $user,
    'b2f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'android',
    'Weiteres Testgerät'
);
$authService = new \App\Services\AuthService($database);
mobileAuthAssert(
    $authService->changePassword($userId, 'not-used-by-this-service-test', 'another-secure-password-2026'),
    'Passwortwechsel für das Testkonto ist fehlgeschlagen.'
);
mobileAuthAssert(
    $service->authenticateAccessToken($fourth['access_token']) === null,
    'Ein Passwortwechsel hat ein bestehendes App-Token nicht widerrufen.'
);
$passwordDevice = $database->prepare('SELECT revoked_at FROM mobile_devices WHERE installation_id = :installation_id');
$passwordDevice->execute(['installation_id' => 'b2f7b50a-8d8c-4d3e-9f4b-123456789abc']);
mobileAuthAssert(
    $passwordDevice->fetchColumn() === null,
    'Ein Passwortwechsel hat die Geräteinstallation dauerhaft gesperrt.'
);
$reloginAfterPasswordChange = $service->createSession(
    $user,
    'b2f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'android',
    'Weiteres Testgerät erneut'
);
mobileAuthAssert(
    $service->authenticateAccessToken($reloginAfterPasswordChange['access_token']) !== null,
    'Dieselbe Installation konnte sich nach dem Passwortwechsel nicht erneut anmelden.'
);
$revokedInstallationId = 'b2f7b50a-8d8c-4d3e-9f4b-123456789abc';
$revokedDevice = $database->prepare('SELECT id FROM mobile_devices WHERE installation_id = :installation_id');
$revokedDevice->execute(['installation_id' => $revokedInstallationId]);
$revokedDeviceId = (int) $revokedDevice->fetchColumn();
mobileAuthAssert($service->revokeOwnDevice($userId, $revokedDeviceId), 'Eigener globaler Gerätewiderruf schlug fehl.');
$ownerRevocationBlocked = false;
try {
    $service->createSession($user, $revokedInstallationId, 'android', 'Widerrufenes Testgerät');
} catch (RuntimeException $exception) {
    $ownerRevocationBlocked = $exception->getMessage() === 'DEVICE_REVOKED';
}
mobileAuthAssert(
    $ownerRevocationBlocked,
    'Ein ausdrücklich vom Benutzer widerrufenes Gerät konnte sich erneut anmelden.'
);

// Ein deaktiviertes Konto muss trotz noch nicht abgelaufenem Token sofort abgewiesen werden.
$insertUser->execute([
    'email' => 'mobile-disabled-test@example.invalid',
    'password_hash' => password_hash('not-used-by-this-service-test', PASSWORD_ARGON2ID),
    'display_name' => 'Deaktiviertes Testkonto',
]);
$disabledUserId = (int) $database->lastInsertId();
$fifth = $service->createSession(
    ['id' => $disabledUserId, 'must_change_password' => false],
    'c3f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'android',
    'Deaktiviertes Testgerät'
);
$database->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute(['id' => $disabledUserId]);
mobileAuthAssert(
    $service->authenticateAccessToken($fifth['access_token']) === null,
    'Ein deaktiviertes Konto kann ein bestehendes App-Token weiterverwenden.'
);

// Die absolute 90-Tage-Familiengrenze muss auch ein noch junges Access-Token beenden.
$expirySession = $service->createSession(
    $user,
    'd4f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'android',
    'Ablauftest'
);
$database->prepare(
    'UPDATE mobile_refresh_tokens SET family_expires_at = :expiry WHERE token_hash = :hash'
)->execute([
    'expiry' => '2000-01-01 00:00:00',
    'hash' => hash('sha256', $expirySession['refresh_token']),
]);
mobileAuthAssert(
    $service->authenticateAccessToken($expirySession['access_token']) === null,
    'Ein Access-Token überlebt die absolute Token-Familiengrenze.'
);
$familyExpired = false;
try {
    $service->refresh($expirySession['refresh_token']);
} catch (RuntimeException $exception) {
    $familyExpired = $exception->getMessage() === 'REFRESH_TOKEN_EXPIRED';
}
mobileAuthAssert($familyExpired, 'Die absolute Laufzeit der Token-Familie wurde nicht erzwungen.');
$expiredFamilyRefreshHash = hash('sha256', $expirySession['refresh_token']);

// Bereinigung: Verbrauchte Refresh-Tokens bleiben bis zum Ende ihrer Familie erhalten.
$cleanupSession = $service->createSession(
    $user,
    'e5f7b50a-8d8c-4d3e-9f4b-123456789abc',
    'android',
    'Token-Cleanup-Test'
);
$cleanupRefreshHash = hash('sha256', $cleanupSession['refresh_token']);
$cleanupAccessHash = hash('sha256', $cleanupSession['access_token']);
$database->prepare(
    'UPDATE mobile_refresh_tokens
     SET expires_at = :token_expiry, family_expires_at = :family_expiry, used_at = :used_at
     WHERE token_hash = :hash'
)->execute([
    'token_expiry' => '2000-01-01 00:00:00',
    'family_expiry' => '2999-01-01 00:00:00',
    'used_at' => '2000-01-01 00:00:00',
    'hash' => $cleanupRefreshHash,
]);
$database->prepare(
    'UPDATE mobile_access_tokens SET expires_at = :expiry WHERE token_hash = :hash'
)->execute([
    'expiry' => '2000-01-01 00:00:00',
    'hash' => $cleanupAccessHash,
]);

$cleanupResult = $service->cleanupExpiredTokens(5000);
mobileAuthAssert(
    $cleanupResult['refresh_tokens'] === 1,
    'Der Cleanup hat nicht ausschließlich den bereits abgelaufenen Token-Familien-Datensatz gelöscht.'
);
$expiredFamilyStillStored = $database->prepare('SELECT COUNT(*) FROM mobile_refresh_tokens WHERE token_hash = :hash');
$expiredFamilyStillStored->execute(['hash' => $expiredFamilyRefreshHash]);
mobileAuthAssert(
    (int) $expiredFamilyStillStored->fetchColumn() === 0,
    'Ein Refresh-Token einer bereits abgelaufenen Familie wurde nicht bereinigt.'
);
mobileAuthAssert(
    $cleanupResult['access_tokens'] >= 1,
    'Abgelaufene Access-Tokens wurden nicht bereinigt.'
);
$expiredAccessStillStored = $database->prepare('SELECT COUNT(*) FROM mobile_access_tokens WHERE token_hash = :hash');
$expiredAccessStillStored->execute(['hash' => $cleanupAccessHash]);
mobileAuthAssert(
    (int) $expiredAccessStillStored->fetchColumn() === 0,
    'Das konkret abgelaufene Access-Token wurde nicht gelöscht.'
);

$keptRefresh = $database->prepare('SELECT used_at FROM mobile_refresh_tokens WHERE token_hash = :hash');
$keptRefresh->execute(['hash' => $cleanupRefreshHash]);
mobileAuthAssert(
    $keptRefresh->fetchColumn() !== false,
    'Das Replay-relevante Refresh-Token ist vor Ablauf der Familie nicht mehr vorhanden.'
);

$cleanupReplayDetected = false;
try {
    $service->refresh($cleanupSession['refresh_token']);
} catch (RuntimeException $exception) {
    $cleanupReplayDetected = $exception->getMessage() === 'REFRESH_REPLAY_DETECTED';
}
mobileAuthAssert(
    $cleanupReplayDetected,
    'Ein vor Familienablauf erhaltenes verbrauchtes Token löste keine Replay-Erkennung aus.'
);

$cleanupDevice = $database->prepare(
    'SELECT d.revoked_at FROM mobile_devices d
     INNER JOIN mobile_refresh_tokens rt ON rt.device_id = d.id
     WHERE rt.token_hash = :hash'
);
$cleanupDevice->execute(['hash' => $cleanupRefreshHash]);
mobileAuthAssert(
    $cleanupDevice->fetchColumn() === null,
    'Der Cleanup-Test hat das Gerät durch Replay-Erkennung dauerhaft widerrufen.'
);

$database->prepare(
    'UPDATE mobile_refresh_tokens SET family_expires_at = :expiry WHERE token_hash = :hash'
)->execute([
    'expiry' => '2000-01-01 00:00:00',
    'hash' => $cleanupRefreshHash,
]);
$cleanupAfterFamilyExpiry = $service->cleanupExpiredTokens(1);
mobileAuthAssert(
    $cleanupAfterFamilyExpiry['refresh_tokens'] === 1,
    'Ein Refresh-Token wurde nach Ablauf seiner Token-Familie nicht gelöscht.'
);
mobileAuthAssert(
    (int) $database->query('SELECT COUNT(*) FROM mobile_refresh_tokens WHERE token_hash = '
        . $database->quote($cleanupRefreshHash))->fetchColumn() === 0,
    'Das Refresh-Token ist trotz abgelaufener Token-Familie weiterhin gespeichert.'
);

// Die API-Wartung läuft höchstens einmal je Intervall, auch bei parallelen/folgenden Requests.
$scheduledCleanup = $service->runScheduledTokenCleanupIfDue();
mobileAuthAssert($scheduledCleanup['ran'] === true, 'Die erste fällige automatische Bereinigung wurde nicht ausgeführt.');
$scheduledCleanupAgain = $service->runScheduledTokenCleanupIfDue();
mobileAuthAssert($scheduledCleanupAgain['ran'] === false, 'Die automatische Bereinigung lief mehrfach innerhalb des Intervalls.');

$database->exec(
    "UPDATE app_maintenance_state
     SET last_run_at = '2000-01-01 00:00:00'
     WHERE task_key = 'mobile_token_cleanup'"
);
$scheduledCleanupAfterInterval = $service->runScheduledTokenCleanupIfDue();
mobileAuthAssert(
    $scheduledCleanupAfterInterval['ran'] === true,
    'Die automatische Bereinigung wurde nach Ablauf des Intervalls nicht erneut ausgeführt.'
);

echo "Mobile-Auth-Service erfolgreich: Token-Hashing, Rotation, Replay-Erkennung, sichere Token-Aufbewahrung und -Bereinigung, Logout, Geräteübersicht, Passwortwiderruf, Kontosperre und Familienablauf geprüft.\n";
