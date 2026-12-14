<?php
declare(strict_types=1);

use App\Security\LoginRateLimiter;

require_once dirname(__DIR__) . '/src/Security/LoginRateLimiter.php';

function rateLimitAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Rate-Limiter-Test fehlgeschlagen: ' . $message);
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
$database->exec("CREATE TABLE login_rate_limits (
    bucket_type TEXT NOT NULL,
    identifier_hash TEXT NOT NULL,
    window_started_at TEXT NOT NULL,
    attempt_count INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_type, identifier_hash),
    CHECK (bucket_type IN ('ip', 'account_ip', 'account', 'refresh_ip', 'refresh_token', 'password_account', 'password_ip'))
)");

$limiter = new LoginRateLimiter($database);

// Verschiedene Interface-IDs im selben IPv6-/64 teilen sich denselben Netz-Bucket.
for ($i = 0; $i < 30; $i++) {
    $limiter->recordFailure('first@example.invalid', '2001:db8:abcd:1234::' . dechex($i + 1));
}
rateLimitAssert(
    $limiter->retryAfter('other@example.invalid', '2001:db8:abcd:1234::ffff') > 0,
    'IPv6-Adressen desselben /64-Netzes teilen nicht denselben IP-Zähler.'
);

// Das Konto-Limit gilt unabhängig von der Quell-IP und schützt gegen verteilte Versuche.
for ($i = 0; $i < 20; $i++) {
    $limiter->recordFailure('distributed@example.invalid', '198.51.' . intdiv($i, 250) . '.' . (($i % 250) + 1));
}
rateLimitAssert(
    $limiter->retryAfter('distributed@example.invalid', '203.0.113.77') > 0,
    'Das kontoweite Limit greift nicht über unterschiedliche IP-Netze hinweg.'
);

// Ein erfolgreicher Login auf einem Netz darf das kontoweite Limit nicht zurücksetzen.
$limiter->clearAccountIp('distributed@example.invalid', '203.0.113.77');
rateLimitAssert(
    $limiter->retryAfter('distributed@example.invalid', '203.0.113.77') > 0,
    'clearAccountIp hat versehentlich das kontoweite Limit gelöscht.'
);

// Refresh-Fehlversuche werden je Quellnetz und je Token begrenzt.
$token = str_repeat('r', 43);
for ($i = 0; $i < 10; $i++) {
    $limiter->recordRefreshFailure('192.0.2.10', $token);
}
rateLimitAssert(
    $limiter->refreshRetryAfter('192.0.2.10', $token) > 0,
    'Das Refresh-Token-Limit greift nach wiederholten Fehlversuchen nicht.'
);
rateLimitAssert(
    $limiter->refreshRetryAfter('192.0.2.11', $token) > 0,
    'Das Refresh-Token-Limit ist nicht unabhängig von der IP-Adresse.'
);

// Passwortbestätigungen werden endpointübergreifend pro Benutzerkonto und Quellnetz begrenzt.
for ($i = 0; $i < 10; $i++) {
    $limiter->recordPasswordConfirmationFailure(42, '2001:db8:feed:beef::' . dechex($i + 1));
}
rateLimitAssert(
    $limiter->passwordConfirmationRetryAfter(42, '2001:db8:feed:beef::ffff') > 0,
    'Das kontoweite Passwortbestätigungs-Limit greift nicht über wechselnde IPv6-Adressen desselben /64.'
);
rateLimitAssert(
    $limiter->passwordConfirmationRetryAfter(43, '2001:db8:feed:beef::ffff') === 0,
    'Fehlversuche eines Kontos blockieren unerwartet ein anderes Konto.'
);
$limiter->clearPasswordConfirmationFailures(42, '2001:db8:feed:beef::ffff');
rateLimitAssert(
    $limiter->passwordConfirmationRetryAfter(42, '2001:db8:feed:beef::ffff') === 0,
    'Erfolgreiche Passwortbestätigung setzt die Zähler nicht zurück.'
);

// Datenbankeinträge enthalten weder E-Mail-Adresse, IP-Adresse noch Token im Klartext.
$rows = $database->query('SELECT bucket_type, identifier_hash FROM login_rate_limits')->fetchAll();
foreach ($rows as $row) {
    rateLimitAssert(strlen((string) $row['identifier_hash']) === 64, 'Bucket-Kennung ist kein SHA-256-Hash.');
    rateLimitAssert(
        !str_contains((string) $row['identifier_hash'], '@')
            && !str_contains((string) $row['identifier_hash'], ':')
            && !str_contains((string) $row['identifier_hash'], $token),
        'Klartext-Kennung wurde in der Datenbank gespeichert.'
    );
}

// Das SQLite-Upgrade erhält vorhandene Zähler und erlaubt anschließend neue Bucket-Typen.
$legacyDatabase = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$legacyDatabase->exec("CREATE TABLE login_rate_limits (
    bucket_type TEXT NOT NULL,
    identifier_hash TEXT NOT NULL,
    window_started_at TEXT NOT NULL,
    attempt_count INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_type, identifier_hash),
    CHECK (bucket_type IN ('ip', 'account_ip'))
)");
$legacyDatabase->exec("INSERT INTO login_rate_limits
    (bucket_type, identifier_hash, window_started_at, attempt_count)
    VALUES ('ip', '" . str_repeat('a', 64) . "', CURRENT_TIMESTAMP, 3)");
$migration = file_get_contents(dirname(__DIR__) . '/database/sqlite/upgrade-login-rate-limits.sql');
rateLimitAssert(is_string($migration) && $migration !== '', 'SQLite-Upgrade-Datei fehlt.');
$legacyDatabase->exec($migration);
$legacyDatabase->exec("INSERT INTO login_rate_limits
    (bucket_type, identifier_hash, window_started_at, attempt_count)
    VALUES ('account', '" . str_repeat('b', 64) . "', CURRENT_TIMESTAMP, 1)");
rateLimitAssert(
    (int) $legacyDatabase->query('SELECT attempt_count FROM login_rate_limits WHERE bucket_type = "ip"')->fetchColumn() === 3,
    'SQLite-Upgrade hat bestehende Zähler nicht erhalten.'
);

echo "Login-Rate-Limiter erfolgreich: IPv6-/64, kontoübergreifende IP-Verteilung, Refresh-Limits und Hashing geprüft.\n";
