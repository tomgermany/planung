<?php
declare(strict_types=1);

/**
 * HTTP-Integrationstests für die echte API-Einstiegsschicht.
 *
 * Startet den PHP-Entwicklungsserver gegen die CI-MySQL-Datenbank und führt
 * Anfragen mit echten PHP-Sessions und CSRF-Tokens aus.
 */

$dsn = getenv('PLANUNG_TEST_DSN') ?: '';
$dbUser = getenv('PLANUNG_TEST_DB_USER') ?: '';
$dbPassword = getenv('PLANUNG_TEST_DB_PASSWORD') ?: '';
if ($dsn === '') {
    throw new RuntimeException('PLANUNG_TEST_DSN fehlt.');
}

$db = new PDO($dsn, $dbUser, $dbPassword, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

// Die beiden Testkonten existieren bereits durch authorization-mysql.php.
$password = 'Integration-Test-Passwort-2027!';
$hash = password_hash($password, PASSWORD_ARGON2ID);
$update = $db->prepare('UPDATE users SET password_hash = :hash, must_change_password = 0, is_active = 1 WHERE id IN (1, 2)');
$update->execute(['hash' => $hash]);
$db->exec('UPDATE team_memberships SET is_active = 1 WHERE (team_id = 101 AND user_id IN (1, 2)) OR (team_id = 202 AND user_id IN (3, 4, 5))');
$db->exec('UPDATE teams SET is_active = 1 WHERE id IN (101, 202)');

$port = 18765;
$baseUrl = 'http://127.0.0.1:' . $port;
$environment = getenv();
if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    // Der echte API-Server öffnet dieselbe persistente Datei wie der Testprozess.
    $sqlitePath = substr($dsn, strlen('sqlite:'));
    $environment = array_merge($environment, [
        'APP_DB_DRIVER' => 'sqlite',
        'APP_DB_PATH' => $sqlitePath,
    ]);
} else {
    $environment = array_merge($environment, [
        'APP_DB_HOST' => '127.0.0.1',
        'APP_DB_PORT' => '3306',
        'APP_DB_NAME' => 'planung_test',
        'APP_DB_USER' => 'root',
        'APP_DB_PASSWORD' => 'root',
    ]);
}
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];
$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', 'public', 'public/api/index.php'],
    $descriptors,
    $pipes,
    dirname(__DIR__),
    $environment
);
if (!is_resource($server)) {
    throw new RuntimeException('Der lokale API-Testserver konnte nicht gestartet werden.');
}
stream_set_blocking($pipes[1], false);
stream_set_blocking($pipes[2], false);

$cookies = [];
$csrfToken = '';

/** Sendet eine HTTP-Anfrage und gibt Statuscode sowie JSON-Antwort zurück. */
$http = static function (string $method, string $path, ?array $body = null, bool $withCsrf = true) use (
    $baseUrl, &$cookies, &$csrfToken
): array {
    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($cookies !== []) {
        $headers[] = 'Cookie: ' . implode('; ', array_map(
            static fn (string $name, string $value): string => $name . '=' . $value,
            array_keys($cookies),
            array_values($cookies)
        ));
    }
    if ($method === 'POST' && $withCsrf && $csrfToken !== '') {
        $headers[] = 'X-CSRF-Token: ' . $csrfToken;
    }

    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => implode("\r\n", $headers),
        'content' => $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR),
        'ignore_errors' => true,
        'timeout' => 8,
    ]]);
    $response = file_get_contents($baseUrl . $path, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $status = 0;
    if (isset($responseHeaders[0]) && preg_match('/\s(\d{3})\s/', $responseHeaders[0], $match)) {
        $status = (int) $match[1];
    }
    foreach ($responseHeaders as $header) {
        if (stripos($header, 'Set-Cookie:') === 0
            && preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $header, $match)) {
            $cookies[$match[1]] = $match[2];
        }
    }

    $decoded = is_string($response) ? json_decode($response, true) : null;
    return ['status' => $status, 'json' => is_array($decoded) ? $decoded : [], 'raw' => $response];
};

$assertStatus = static function (array $response, int $expected, string $label): void {
    if ($response['status'] !== $expected) {
        throw new RuntimeException(
            $label . ': HTTP ' . $response['status'] . ' statt ' . $expected
            . '; Antwort: ' . (string) $response['raw']
        );
    }
};

try {
    // Auf den Start des lokalen Webservers warten.
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.2);
        if (is_resource($socket)) {
            fclose($socket);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        throw new RuntimeException('Der lokale API-Testserver wurde nicht rechtzeitig bereit.');
    }

    $assertStatus($http('GET', '/api/v1/team/shifts?team_id=101&month=2027-01'), 401, 'Nicht angemeldeter Zugriff');

    $csrf = $http('GET', '/api/v1/auth/csrf');
    $assertStatus($csrf, 200, 'CSRF-Token abrufen');
    $csrfToken = (string) ($csrf['json']['csrf_token'] ?? '');
    if ($csrfToken === '') {
        throw new RuntimeException('Die API hat kein CSRF-Token geliefert.');
    }

    $login = $http('POST', '/api/v1/auth/login', [
        'email' => 'leitung1@example.test',
        'password' => $password,
    ]);
    $assertStatus($login, 200, 'Anmeldung Teamleitung');
    $csrfToken = (string) ($login['json']['csrf_token'] ?? '');
    if ($csrfToken === '') {
        throw new RuntimeException('Nach der Anmeldung fehlt das erneuerte CSRF-Token.');
    }

    // Falsche aktuelle Passwörter werden endpointübergreifend begrenzt.
    // Ein Wechsel zwischen change-password und update-profile darf das Limit nicht umgehen.
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $wrongPassword = $http('POST', '/api/v1/auth/change-password', [
            'current_password' => 'definitiv-falsch',
            'new_password' => 'Neues-Integration-Passwort-2027!',
        ]);
        $assertStatus($wrongPassword, 400, 'Falsches aktuelles Passwort beim Passwortwechsel');
    }
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $wrongPassword = $http('POST', '/api/v1/auth/update-profile', [
            'current_password' => 'definitiv-falsch',
            'email' => 'leitung1@example.test',
            'display_name' => 'Integration Teamleitung',
        ]);
        $assertStatus($wrongPassword, 422, 'Falsches aktuelles Passwort bei Profiländerung');
    }
    $passwordConfirmationLimited = $http('POST', '/api/v1/auth/change-password', [
        'current_password' => 'definitiv-falsch',
        'new_password' => 'Neues-Integration-Passwort-2027!',
    ]);
    if ($passwordConfirmationLimited['status'] !== 429
        || ($passwordConfirmationLimited['json']['error']['code'] ?? '') !== 'PASSWORD_CONFIRMATION_RATE_LIMITED') {
        throw new RuntimeException('Gemeinsames Rate-Limit für aktuelle Passwortbestätigungen greift nicht.');
    }

    // Teamleitung aus Team 101 darf Team 202 weder lesen noch beschreiben.
    $assertStatus($http('GET', '/api/v1/team/shifts?team_id=101&month=2027-01'), 200, 'Eigener Dienstplan lesbar');
    $assertStatus($http('GET', '/api/v1/team/shifts?team_id=202&month=2027-01'), 403, 'Fremder Dienstplan gesperrt');
    $assertStatus($http('GET', '/api/v1/team/free-requests?team_id=202'), 403, 'Fremde Frei-Anträge gesperrt');
    $assertStatus($http('GET', '/api/v1/team/shift-swaps?team_id=202'), 403, 'Fremde Tauschangebote gesperrt');
    $assertStatus($http('GET', '/api/v1/team/absences?team_id=202&month=2027-02'), 403, 'Fremde Abwesenheiten gesperrt');
    $assertStatus($http('POST', '/api/v1/team/shifts', [
        'team_id' => 202,
        'employee_user_id' => 4,
        'date_value' => '2027-03-01',
        'start_time' => '06:00',
        'end_time' => '14:00',
        'type_code' => 'FD',
        'type_name' => 'Frühdienst',
    ]), 403, 'Fremden Dienst anlegen gesperrt');
    $assertStatus($http('POST', '/api/v1/team/pool-shifts/claim', [
        'team_id' => 202,
        'shift_id' => 1004,
    ]), 403, 'Fremden Pooldienst übernehmen gesperrt');

    // POST ohne gültiges CSRF-Token muss vor der fachlichen Aktion abgewiesen werden.
    $assertStatus($http('POST', '/api/v1/team/shifts', ['team_id' => 101], false), 403, 'Fehlendes CSRF-Token');

    // Mitarbeiter dürfen auch im eigenen Team keine Teamleitungsaktion ausführen.
    $cookies = [];
    $csrfToken = '';
    $csrf = $http('GET', '/api/v1/auth/csrf');
    $assertStatus($csrf, 200, 'CSRF-Token für Mitarbeiter');
    $csrfToken = (string) $csrf['json']['csrf_token'];
    $login = $http('POST', '/api/v1/auth/login', [
        'email' => 'mitarbeiter1@example.test',
        'password' => $password,
    ]);
    $assertStatus($login, 200, 'Anmeldung Mitarbeiter');
    $csrfToken = (string) ($login['json']['csrf_token'] ?? '');
    $assertStatus($http('GET', '/api/v1/team/shifts?team_id=101&month=2027-01'), 200, 'Mitarbeiter darf eigenen Dienstplan lesen');
    $assertStatus($http('GET', '/api/v1/team/plan-status?team_id=101&month=2027-01'), 200, 'Mitarbeiter darf Monatsstatus lesen');
    $assertStatus($http('POST', '/api/v1/team/plan-status', [
        'team_id' => 101,
        'month' => '2027-01',
        'status' => 'fertig',
    ]), 403, 'Mitarbeiter darf Monatsstatus nicht ändern');
    $assertStatus($http('POST', '/api/v1/team/shifts', [
        'team_id' => 101,
        'employee_user_id' => 2,
        'date_value' => '2027-03-01',
        'start_time' => '06:00',
        'end_time' => '14:00',
        'type_code' => 'FD',
        'type_name' => 'Frühdienst',
    ]), 403, 'Mitarbeiter darf keinen Dienst anlegen');

    // Eine nach dem Login deaktivierte Mitgliedschaft entzieht sofort den Teamzugriff.
    $db->exec('UPDATE team_memberships SET is_active = 0 WHERE team_id = 101 AND user_id = 2');
    $assertStatus($http('GET', '/api/v1/team/shifts?team_id=101&month=2027-01'), 403, 'Deaktivierte Mitgliedschaft sperrt laufende Sitzung');
    $db->exec('UPDATE team_memberships SET is_active = 1 WHERE team_id = 101 AND user_id = 2');

    // Eine nach dem Login global deaktivierte Benutzerkennung beendet auch die laufende Sitzung.
    $db->exec('UPDATE users SET is_active = 0 WHERE id = 2');
    $disabled = $http('GET', '/api/v1/auth/me');
    $assertStatus($disabled, 401, 'Global deaktiviertes Konto sperrt laufende Sitzung');
    if (($disabled['json']['error']['code'] ?? '') !== 'ACCOUNT_DISABLED') {
        throw new RuntimeException('Deaktiviertes Konto lieferte nicht ACCOUNT_DISABLED.');
    }
    $db->exec('UPDATE users SET is_active = 1 WHERE id = 2');

    // Native Anmeldung läuft getrennt von Browser-Cookies und CSRF-Sitzungen.
    $mobileHttp = static function (
        string $method,
        string $path,
        ?array $body = null,
        string $token = '',
        string $origin = 'https://localhost',
        string $forwardedFor = ''
    ) use ($baseUrl): array {
        $headers = ['Accept: application/json', 'Origin: ' . $origin];
        if ($forwardedFor !== '') {
            $headers[] = 'X-Forwarded-For: ' . $forwardedFor;
        }
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR),
            'ignore_errors' => true,
            'timeout' => 8,
        ]]);
        $response = file_get_contents($baseUrl . $path, false, $context);
        $responseHeaders = $http_response_header ?? [];
        $status = 0;
        foreach ($responseHeaders as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $match)) {
                $status = (int) $match[1];
            }
        }
        $decoded = is_string($response) ? json_decode($response, true) : null;
        return [
            'status' => $status,
            'json' => is_array($decoded) ? $decoded : [],
            'headers' => $responseHeaders,
            'raw' => $response,
        ];
    };

    $mobileLogin = $mobileHttp('POST', '/api/v1/mobile/auth/login', [
        'email' => 'mitarbeiter1@example.test',
        'password' => $password,
        'installation_id' => 'f2f7b50a-8d8c-4d3e-9f4b-123456789abc',
        'platform' => 'android',
        'device_name' => 'CI Android',
        'app_version' => '0.1.0',
    ]);
    if ($mobileLogin['status'] !== 201) {
        throw new RuntimeException('Native Anmeldung fehlgeschlagen: ' . $mobileLogin['status'] . ' ' . (string) $mobileLogin['raw']);
    }
    $mobileAccess = (string) ($mobileLogin['json']['access_token'] ?? '');
    $mobileRefresh = (string) ($mobileLogin['json']['refresh_token'] ?? '');
    if (strlen($mobileAccess) !== 43 || strlen($mobileRefresh) !== 43) {
        throw new RuntimeException('Native Anmeldung lieferte keine gültigen Token.');
    }

    $mobileMe = $mobileHttp('GET', '/api/v1/mobile/auth/me', null, $mobileAccess);
    if ($mobileMe['status'] !== 200 || (int) ($mobileMe['json']['user']['id'] ?? 0) !== 2) {
        throw new RuntimeException('Native /auth/me lieferte nicht den angemeldeten Benutzer.');
    }

    $secondDeviceLogin = $mobileHttp('POST', '/api/v1/mobile/auth/login', [
        'email' => 'mitarbeiter1@example.test',
        'password' => $password,
        'installation_id' => 'e5f7b50a-8d8c-4d3e-9f4b-123456789abc',
        'platform' => 'ios',
        'device_name' => 'CI iPhone',
    ]);
    if ($secondDeviceLogin['status'] !== 201) {
        throw new RuntimeException('Zweites Testgerät konnte nicht registriert werden.');
    }
    $secondDeviceAccess = (string) ($secondDeviceLogin['json']['access_token'] ?? '');
    $secondDeviceId = (int) ($secondDeviceLogin['json']['device_id'] ?? 0);
    $deviceList = $mobileHttp('GET', '/api/v1/mobile/devices', null, $mobileAccess);
    if ($deviceList['status'] !== 200 || count($deviceList['json']['devices'] ?? []) !== 2) {
        throw new RuntimeException('Eigene Geräteliste enthält nicht beide Geräte.');
    }
    $revokeSecondDevice = $mobileHttp('DELETE', '/api/v1/mobile/devices/' . $secondDeviceId, null, $mobileAccess);
    if ($revokeSecondDevice['status'] !== 200) {
        throw new RuntimeException('Eigenes Zweitgerät konnte nicht widerrufen werden.');
    }
    if ($mobileHttp('GET', '/api/v1/mobile/auth/me', null, $secondDeviceAccess)['status'] !== 401) {
        throw new RuntimeException('Widerrufenes Zweitgerät konnte weiter auf die API zugreifen.');
    }
    if ($mobileHttp('GET', '/api/v1/mobile/auth/me', null, $mobileAccess)['status'] !== 200) {
        throw new RuntimeException('Der Widerruf eines Zweitgeräts hat das aktuelle Gerät mitgesperrt.');
    }

    $mobileCalendar = $mobileHttp(
        'GET',
        '/api/v1/mobile/data/team/shifts?team_id=101&month=2027-01',
        null,
        $mobileAccess
    );
    if ($mobileCalendar['status'] !== 200) {
        throw new RuntimeException('Native Kalenderabfrage fehlgeschlagen: ' . $mobileCalendar['status'] . ' ' . (string) $mobileCalendar['raw']);
    }

    // Ein Mitarbeiter kann seinen eigenen Dienst ohne Browser-CSRF-Token freigeben lassen.
    $db->exec("INSERT INTO shifts
        (id, team_id, employee_id, employee_user_id, is_pool_open, date_value,
         start_time, end_time, type_code, type_name)
        VALUES (2001, 101, 'user-2', 2, 0, '2027-01-20',
                '06:00:00', '14:00:00', 'FD', 'Frühdienst')");
    $mobileFreeRequest = $mobileHttp('POST', '/api/v1/mobile/data/team/free-requests', [
        'team_id' => 101,
        'shift_id' => 2001,
    ], $mobileAccess);
    if ($mobileFreeRequest['status'] !== 201) {
        throw new RuntimeException('Native Frei-Antrag ohne Browser-CSRF-Token fehlgeschlagen: '
            . $mobileFreeRequest['status'] . ' ' . (string) $mobileFreeRequest['raw']);
    }

    $mobileForeignTeam = $mobileHttp(
        'GET',
        '/api/v1/mobile/data/team/shifts?team_id=202&month=2027-01',
        null,
        $mobileAccess
    );
    if ($mobileForeignTeam['status'] !== 403) {
        throw new RuntimeException('Native Token konnte unerlaubt einen fremden Teamplan lesen.');
    }

    $mobileAdminRoute = $mobileHttp(
        'GET',
        '/api/v1/mobile/data/team/members?team_id=101',
        null,
        $mobileAccess
    );
    if ($mobileAdminRoute['status'] !== 404) {
        throw new RuntimeException('Nicht freigegebene Teamverwaltungsroute war über Mobile erreichbar.');
    }

    $preflight = $mobileHttp('OPTIONS', '/api/v1/mobile/data/team/shifts');
    if ($preflight['status'] !== 204) {
        throw new RuntimeException('Capacitor-CORS-Preflight wurde nicht korrekt beantwortet.');
    }
    $corsHeaderFound = false;
    foreach ($preflight['headers'] as $header) {
        if (stripos($header, 'Access-Control-Allow-Origin: https://localhost') === 0) {
            $corsHeaderFound = true;
        }
    }
    if (!$corsHeaderFound) {
        throw new RuntimeException('CORS-Antwort enthält nicht den erlaubten Capacitor-Ursprung.');
    }

    $blockedOrigin = $mobileHttp(
        'GET',
        '/api/v1/mobile/auth/me',
        null,
        $mobileAccess,
        'https://evil.example'
    );
    if ($blockedOrigin['status'] !== 403) {
        throw new RuntimeException('Nicht erlaubter CORS-Ursprung wurde nicht blockiert.');
    }

    $rotated = $mobileHttp('POST', '/api/v1/mobile/auth/refresh', [
        'refresh_token' => $mobileRefresh,
    ]);
    if ($rotated['status'] !== 200) {
        throw new RuntimeException('Native Refresh-Rotation fehlgeschlagen.');
    }
    $rotatedAccess = (string) ($rotated['json']['access_token'] ?? '');
    $replay = $mobileHttp('POST', '/api/v1/mobile/auth/refresh', [
        'refresh_token' => $mobileRefresh,
    ]);
    if ($replay['status'] !== 401
        || ($replay['json']['error']['code'] ?? '') !== 'REFRESH_REPLAY_DETECTED') {
        throw new RuntimeException('Native Refresh-Replay wurde nicht erkannt.');
    }
    $revokedAfterReplay = $mobileHttp('GET', '/api/v1/mobile/auth/me', null, $rotatedAccess);
    if ($revokedAfterReplay['status'] !== 401) {
        throw new RuntimeException('Replay-Erkennung hat die alten Tokens nicht vollständig ungültig gemacht.');
    }

    // Wiederholte ungültige Refresh-Versuche werden je Token begrenzt.
    for ($attempt = 0; $attempt < 9; $attempt++) {
        $repeatedReplay = $mobileHttp('POST', '/api/v1/mobile/auth/refresh', [
            'refresh_token' => $mobileRefresh,
        ]);
        if ($repeatedReplay['status'] !== 401) {
            throw new RuntimeException('Refresh-Fehlversuch wurde vor Erreichen des Token-Limits unerwartet blockiert.');
        }
    }
    $refreshLimited = $mobileHttp('POST', '/api/v1/mobile/auth/refresh', [
        'refresh_token' => $mobileRefresh,
    ]);
    if ($refreshLimited['status'] !== 429
        || ($refreshLimited['json']['error']['code'] ?? '') !== 'REFRESH_RATE_LIMITED') {
        throw new RuntimeException('Refresh-Rate-Limit hat wiederholte Token-Fehlversuche nicht begrenzt.');
    }

    // Ohne ausdrücklich vertrauenswürdigen Proxy darf X-Forwarded-For
    // den IP-Bucket nicht verändern oder durch Spoofing umgehen.
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $spoofedIpLogin = $mobileHttp('POST', '/api/v1/mobile/auth/login', [
            'email' => 'unknown-' . $attempt . '@example.invalid',
            'password' => 'wrong-password',
            'installation_id' => 'f2f7b50a-8d8c-4d3e-9f4b-123456789abc',
            'platform' => 'android',
        ], '', 'https://localhost', '198.51.100.' . ($attempt + 1));
        if ($spoofedIpLogin['status'] !== 401) {
            throw new RuntimeException('Untrusted Forwarded-Header wurde unerwartet als Client-IP akzeptiert.');
        }
    }
    $spoofedIpBlocked = $mobileHttp('POST', '/api/v1/mobile/auth/login', [
        'email' => 'another-unknown@example.invalid',
        'password' => 'wrong-password',
        'installation_id' => 'f2f7b50a-8d8c-4d3e-9f4b-123456789abc',
        'platform' => 'android',
    ], '', 'https://localhost', '203.0.113.99');
    if ($spoofedIpBlocked['status'] !== 429) {
        throw new RuntimeException('X-Forwarded-For konnte das IP-Netz-Limit umgehen.');
    }

    echo "HTTP-API-Integrationstests erfolgreich: Browser- und Native-Auth, CORS, Mobile-Route-Whitelist, Teamgrenzen, Token-Replay und Refresh-Rate-Limit.\n";
} finally {
    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    proc_terminate($server);
    proc_close($server);
}
