<?php
declare(strict_types=1);

use App\Config\Database;
use App\Http\JsonResponse;
use App\Security\CsrfProtection;
use App\Security\SessionManager;
use App\Security\LoginRateLimiter;
use App\Services\AuthService;
use App\Services\TeamService;
use App\Services\ShiftService;
use App\Services\MonthPlanService;
use App\Services\PlanBackupService;
use App\Services\FreeRequestService;
use App\Services\ShiftSwapService;
use App\Services\PoolService;
use App\Services\ContractHoursService;
use App\Services\AbsenceService;
use App\Services\YearPlanningService;
use App\Services\NtfyNotificationService;
use App\Services\MobileAuthService;
use App\Services\MobileDeviceManagementService;
use App\Services\ScheduleChangeService;

require_once dirname(__DIR__, 2) . '/src/Http/JsonResponse.php';
require_once dirname(__DIR__, 2) . '/src/Config/Database.php';
require_once dirname(__DIR__, 2) . '/src/Security/SessionManager.php';
require_once dirname(__DIR__, 2) . '/src/Security/LoginRateLimiter.php';
require_once dirname(__DIR__, 2) . '/src/Security/CsrfProtection.php';
require_once dirname(__DIR__, 2) . '/src/Services/AuthService.php';
require_once dirname(__DIR__, 2) . '/src/Services/TeamService.php';
require_once dirname(__DIR__, 2) . '/src/Services/ShiftService.php';
require_once dirname(__DIR__, 2) . '/src/Services/MonthPlanService.php';
require_once dirname(__DIR__, 2) . '/src/Services/PlanBackupService.php';
require_once dirname(__DIR__, 2) . '/src/Services/NtfyNotificationService.php';
require_once dirname(__DIR__, 2) . '/src/Services/MobileAuthService.php';
require_once dirname(__DIR__, 2) . '/src/Services/MobileDeviceManagementService.php';
require_once dirname(__DIR__, 2) . '/src/Services/FreeRequestService.php';
require_once dirname(__DIR__, 2) . '/src/Services/ShiftSwapService.php';
require_once dirname(__DIR__, 2) . '/src/Services/PoolService.php';
require_once dirname(__DIR__, 2) . '/src/Services/ContractHoursService.php';
require_once dirname(__DIR__, 2) . '/src/Services/AbsenceService.php';
require_once dirname(__DIR__, 2) . '/src/Services/YearPlanningRules.php';
require_once dirname(__DIR__, 2) . '/src/Services/BlockPlanningRules.php';
require_once dirname(__DIR__, 2) . '/src/Services/BlockRosterGenerator.php';
require_once dirname(__DIR__, 2) . '/src/Services/YearPlanningService.php';
require_once dirname(__DIR__, 2) . '/src/Services/ScheduleChangeService.php';

// Native Token-Endpunkte benötigen keine PHP-Browsersitzung.
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestPath = is_string($requestPath) ? rtrim($requestPath, '/') : '';
if (!str_starts_with($requestPath, '/api/v1/mobile/')) {
    SessionManager::start();
}

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Referrer-Policy: same-origin');

/**
 * Liest den JSON-Anfragekörper und liefert nur ein Objekt als Eingabe zurück.
 *
 * @return array<string, mixed> Dekodierte JSON-Eingaben.
 */
function readJsonBody(int $maxBytes = 1_048_576): array
{
    // Ein mobiler POST wird vor der eigentlichen Fachroute bereits auf eine
    // teambezogene Gerätesperre geprüft. Der JSON-Body darf danach nicht verloren sein.
    if (isset($GLOBALS['cached_json_request_body']) && is_array($GLOBALS['cached_json_request_body'])) {
        return $GLOBALS['cached_json_request_body'];
    }

    // Content-Length vorab prüfen, damit bekannte große Requests gar nicht erst
    // vollständig eingelesen werden. Der Stream wird zusätzlich hart begrenzt,
    // weil Content-Length fehlen oder unzuverlässig sein kann.
    $contentLength = $_SERVER['CONTENT_LENGTH'] ?? null;
    if (is_string($contentLength) && $contentLength !== '' && ctype_digit($contentLength)) {
        $normalizedLength = ltrim($contentLength, '0');
        $maxLength = (string) $maxBytes;
        if (
            strlen($normalizedLength) > strlen($maxLength)
            || (strlen($normalizedLength) === strlen($maxLength)
                && strcmp($normalizedLength, $maxLength) > 0)
        ) {
            JsonResponse::error('PAYLOAD_TOO_LARGE', 'Die Anfrage ist zu groß.', 413);
        }
    }

    $inputStream = fopen('php://input', 'rb');
    if ($inputStream === false) {
        return [];
    }

    try {
        // Ein zusätzliches Byte genügt, um eine Überschreitung sicher zu erkennen.
        $rawBody = stream_get_contents($inputStream, $maxBytes + 1);
    } finally {
        fclose($inputStream);
    }

    if ($rawBody === false || $rawBody === '') {
        return [];
    }
    if (strlen($rawBody) > $maxBytes) {
        JsonResponse::error('PAYLOAD_TOO_LARGE', 'Die Anfrage ist zu groß.', 413);
    }

    $decoded = json_decode($rawBody, true);
    if (!is_array($decoded)) {
        JsonResponse::error('INVALID_JSON', 'Die Anfrage enthält kein gültiges JSON-Objekt.', 400);
    }

    $GLOBALS['cached_json_request_body'] = $decoded;
    return $decoded;
}


/**
 * Liest eine positive Ganzzahl aus einem JSON-Eingabearray.
 *
 * Akzeptiert ausschließlich echte Integer oder Dezimalziffern als String.
 * Fließkommazahlen, Exponentialschreibweise, Leerzeichen und Überläufe
 * werden abgewiesen, statt stillschweigend in eine andere ID umzuwandeln.
 */
function readPositiveInt(array $input, string $key): int
{
    $value = $input[$key] ?? null;

    if (is_int($value)) {
        return $value > 0 ? $value : 0;
    }

    if (!is_string($value) || $value === '' || !ctype_digit($value)) {
        return 0;
    }

    $normalized = ltrim($value, '0');
    if ($normalized === '') {
        return 0;
    }

    // Verhindert einen Integer-Überlauf beim Cast sehr langer Eingaben.
    $maxInteger = (string) PHP_INT_MAX;
    if (
        strlen($normalized) > strlen($maxInteger)
        || (strlen($normalized) === strlen($maxInteger) && strcmp($normalized, $maxInteger) > 0)
    ) {
        return 0;
    }

    return (int) $normalized;
}

/**
 * Prüft, ob eine IP-Adresse zu einem konfigurierten vertrauenswürdigen Proxy-Netz gehört.
 * Unterstützt einzelne IPv4-/IPv6-Adressen sowie CIDR-Netze.
 */
function isTrustedProxyAddress(string $address, array $trustedProxies): bool
{
    $packedAddress = @inet_pton($address);
    if ($packedAddress === false) {
        return false;
    }

    foreach ($trustedProxies as $trustedProxy) {
        if (!is_string($trustedProxy) || trim($trustedProxy) === '') {
            continue;
        }
        $parts = explode('/', trim($trustedProxy), 2);
        $packedNetwork = @inet_pton($parts[0]);
        if ($packedNetwork === false || strlen($packedNetwork) !== strlen($packedAddress)) {
            continue;
        }

        $maxBits = strlen($packedAddress) * 8;
        $prefix = isset($parts[1]) && ctype_digit($parts[1]) ? (int) $parts[1] : $maxBits;
        if ($prefix < 0 || $prefix > $maxBits) {
            continue;
        }

        $wholeBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;
        if (substr($packedAddress, 0, $wholeBytes) !== substr($packedNetwork, 0, $wholeBytes)) {
            continue;
        }
        if ($remainingBits > 0) {
            $mask = (0xff << (8 - $remainingBits)) & 0xff;
            if ((ord($packedAddress[$wholeBytes]) & $mask) !== (ord($packedNetwork[$wholeBytes]) & $mask)) {
                continue;
            }
        }
        return true;
    }

    return false;
}

/**
 * Ermittelt die Client-IP. Forwarded-Header werden ausschließlich akzeptiert,
 * wenn REMOTE_ADDR zu einem ausdrücklich konfigurierten vertrauenswürdigen
 * Proxy gehört. Ohne diese Konfiguration bleibt REMOTE_ADDR maßgeblich.
 */
function resolveClientIpAddress(): string
{
    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!is_string($remoteAddress) || filter_var($remoteAddress, FILTER_VALIDATE_IP) === false) {
        return 'unknown';
    }

    $trustedProxies = [];
    $localConfigFile = dirname(__DIR__, 2) . '/config.local.php';
    if (is_file($localConfigFile)) {
        $localConfig = require $localConfigFile;
        if (is_array($localConfig)
            && isset($localConfig['mobile']['trusted_proxies'])
            && is_array($localConfig['mobile']['trusted_proxies'])) {
            $trustedProxies = $localConfig['mobile']['trusted_proxies'];
        }
    }

    if (!isTrustedProxyAddress($remoteAddress, $trustedProxies)) {
        return $remoteAddress;
    }

    $forwardedFor = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if (!is_string($forwardedFor) || trim($forwardedFor) === '') {
        return $remoteAddress;
    }

    // Von rechts nach links laufen: Ein vertrauenswürdiger Proxy darf die
    // Kette ergänzen. Der erste nicht vertrauenswürdige Hop ist der Client.
    $chain = array_merge(explode(',', $forwardedFor), [$remoteAddress]);
    foreach (array_reverse($chain) as $candidate) {
        $candidate = trim($candidate);
        if (filter_var($candidate, FILTER_VALIDATE_IP) === false) {
            continue;
        }
        if (isTrustedProxyAddress($candidate, $trustedProxies)) {
            continue;
        }
        return $candidate;
    }

    return $remoteAddress;
}

/**
 * Prüft, ob eine gültige Benutzeridentität in der Sitzung hinterlegt ist.
 *
 * @return array<string, mixed> Angemeldete Benutzerinformationen.
 */
function requireAuthenticatedUser(bool $allowPasswordChange = false): array
{
    // Native Mitarbeiter-Endpunkte setzen nach erfolgreicher Bearer-Prüfung
    // einen request-lokalen Benutzer. Browser-Endpunkte verwenden unverändert die PHP-Sitzung.
    $mobileUser = $GLOBALS['mobile_api_user'] ?? null;
    $user = is_array($mobileUser) ? $mobileUser : ($_SESSION['user'] ?? null);
    if (!is_array($user) || !isset($user['id'])) {
        JsonResponse::error('AUTH_REQUIRED', 'Bitte melden Sie sich erneut an.', 401);
    }

    // Deaktivierte Konten dürfen auch mit einer noch offenen Browsersitzung
    // keine weiteren API-Aktionen ausführen.
    $database = Database::connect();
    $activeCheck = $database->prepare('SELECT is_active FROM users WHERE id = :id LIMIT 1');
    $activeCheck->execute(['id' => (int) $user['id']]);
    $activeStatus = $activeCheck->fetchColumn();
    if ((int) $activeStatus !== 1) {
        if (!is_array($mobileUser)) {
            SessionManager::destroy();
        }
        JsonResponse::error('ACCOUNT_DISABLED', 'Dieses Benutzerkonto wurde deaktiviert.', 401);
    }

    if (!$allowPasswordChange) {
        $passwordCheck = $database->prepare('SELECT must_change_password FROM users WHERE id = :id LIMIT 1');
        $passwordCheck->execute(['id' => (int) $user['id']]);
        if ((int) $passwordCheck->fetchColumn() === 1) {
            JsonResponse::error('PASSWORD_CHANGE_REQUIRED', 'Bitte lege zuerst ein neues persönliches Passwort fest.', 403);
        }
    }

    return $user;
}

/**
 * Prüft den Ursprung und beantwortet CORS-Preflight für sämtliche nativen API-Routen.
 */
function applyMobileCorsHeaders(string $method): void
{
    // Capacitor lädt die Oberfläche lokal und ruft die PHP-API über HTTPS auf.
    // Deshalb werden ausschließlich explizit erlaubte App-Ursprünge freigegeben.
    // Same-Origin-PWA-Aufrufe benötigen keine zusätzliche CORS-Freigabe.
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (is_string($origin) && $origin !== '') {
        $requestScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $requestHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $sameOrigin = strtolower($origin) === $requestScheme . '://' . $requestHost;

        $allowedOrigins = ['https://localhost', 'capacitor://localhost'];
        $localConfigFile = dirname(__DIR__, 2) . '/config.local.php';
        if (is_file($localConfigFile)) {
            $localConfig = require $localConfigFile;
            if (is_array($localConfig)
                && isset($localConfig['mobile']['allowed_origins'])
                && is_array($localConfig['mobile']['allowed_origins'])) {
                $configuredOrigins = array_values(array_filter(
                    $localConfig['mobile']['allowed_origins'],
                    static fn (mixed $value): bool => is_string($value) && $value !== ''
                ));
                $allowedOrigins = array_values(array_unique(array_merge($allowedOrigins, $configuredOrigins)));
            }
        }

        if (!$sameOrigin && !in_array($origin, $allowedOrigins, true)) {
            JsonResponse::error('ORIGIN_NOT_ALLOWED', 'Dieser App-Ursprung ist nicht freigegeben.', 403);
        }
        if (!$sameOrigin) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
            header('Access-Control-Allow-Headers: Authorization, Content-Type');
            header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
            header('Access-Control-Max-Age: 600');
            header('Access-Control-Expose-Headers: Retry-After');
        }
    }

    // Browser-Preflight ohne Datenbankverbindung und ohne Authentifizierung beantworten.
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

/**
 * Startet die tägliche Token-Bereinigung bei normalen API-Aufrufen.
 *
 * Wartungsfehler dürfen reguläre Benutzeranfragen nicht blockieren. Die
 * Datenbankzeile in app_maintenance_state sorgt dafür, dass parallele
 * PHP-FPM-Worker die Bereinigung nicht mehrfach gleichzeitig ausführen.
 */
function runDueMobileTokenCleanup(): void
{
    try {
        $database = Database::connect();
        (new MobileAuthService($database))->runScheduledTokenCleanupIfDue();
    } catch (Throwable $exception) {
        // Fail-open: Authentifizierung und Fachfunktionen bleiben verfügbar.
        error_log('Mobile-Token-Bereinigung fehlgeschlagen: ' . $exception->getMessage());
    }
}

/**
 * Authentifiziert eine eng begrenzte Auswahl vorhandener Mitarbeiter-Endpunkte
 * über Bearer-Token und leitet sie anschließend an die unveränderte Fachlogik weiter.
 *
 * @return string Der interne bestehende API-Pfad.
 */
function handleMobileDataRequest(string $method, string $path): string
{
    $targetPath = '/api/v1' . substr($path, strlen('/api/v1/mobile/data'));
    $allowedRoutes = [
        'GET /api/v1/team/shifts',
        'GET /api/v1/team/plan-status',
        'GET /api/v1/team/schedule-changes',
        'GET /api/v1/team/absences',
        'GET /api/v1/team/absences/mine',
        'GET /api/v1/team/free-requests',
        'POST /api/v1/team/free-requests',
        'GET /api/v1/team/shift-swaps',
        'POST /api/v1/team/shift-swaps',
        'POST /api/v1/team/shift-swaps/respond',
        'POST /api/v1/team/pool-shifts/claim',
    ];
    if (!in_array($method . ' ' . $targetPath, $allowedRoutes, true)) {
        JsonResponse::error('MOBILE_ROUTE_NOT_ALLOWED', 'Dieser Endpunkt ist in der Mitarbeiter-App nicht freigegeben.', 404);
    }

    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!is_string($authorization)
        || preg_match('/^Bearer ([A-Za-z0-9_-]{43})$/D', trim($authorization), $matches) !== 1) {
        JsonResponse::error('AUTH_REQUIRED', 'Bitte melde dich erneut an.', 401);
    }

    // Authentifizierung und Teamgeräteprüfung verwenden dieselbe PDO-Verbindung.
    $database = Database::connect();
    $mobileAuth = new MobileAuthService($database);
    $user = $mobileAuth->authenticateAccessToken($matches[1]);
    if ($user === null) {
        JsonResponse::error('AUTH_REQUIRED', 'Bitte melde dich erneut an.', 401);
    }

    $GLOBALS['mobile_api_user'] = $user;

    // Teambezogene Gerätesperren wirken nur auf Daten dieses Teams. Die Anmeldung
    // und andere Teammitgliedschaften des Mitarbeiters bleiben davon unberührt.
    $teamId = $method === 'GET'
        ? filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT)
        : readPositiveInt(readJsonBody(), 'team_id');
    if (is_int($teamId) && $teamId > 0
        && !(new MobileDeviceManagementService($database))
            ->isDeviceAllowedInTeam((int) ($user['device_id'] ?? 0), $teamId)) {
        JsonResponse::error(
            'DEVICE_TEAM_BLOCKED',
            'Dieses Gerät ist für den Zugriff auf dieses Team gesperrt. Bitte wende dich an die Teamleitung.',
            403
        );
    }

    return $targetPath;
}

/**
 * Verarbeitet die eigenständige Token-API der nativen App.
 *
 * Diese Routen verwenden bewusst weder PHP-Session-Cookies noch CSRF-Tokens.
 * Der Zugriff erfolgt ausschließlich über kurzlebige Bearer-Tokens bzw.
 * den einmalig verwendbaren Refresh-Token. Die bestehenden Browser-Routen
 * behalten ihren bisherigen Session-/CSRF-Schutz.
 *
 * @return never
 */
function handleMobileAuthRequest(string $method, string $path): never
{
    $database = Database::connect();
    $mobileAuth = new MobileAuthService($database);

    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $accessToken = '';
    if (is_string($authorization)
        && preg_match('/^Bearer ([A-Za-z0-9_-]{43})$/D', trim($authorization), $matches) === 1) {
        $accessToken = $matches[1];
    }

    if ($method === 'POST' && $path === '/api/v1/mobile/auth/login') {
        $input = readJsonBody(16_384);
        $email = isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '';
        $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';
        $installationId = isset($input['installation_id']) && is_string($input['installation_id'])
            ? $input['installation_id'] : '';
        $platform = isset($input['platform']) && is_string($input['platform']) ? strtolower($input['platform']) : '';
        $deviceName = isset($input['device_name']) && is_string($input['device_name'])
            ? $input['device_name'] : 'Unbekanntes Gerät';
        $appVersion = isset($input['app_version']) && is_string($input['app_version'])
            ? $input['app_version'] : null;

        $clientIp = resolveClientIpAddress();
        $rateLimiter = new LoginRateLimiter($database);
        $retryAfter = $rateLimiter->retryAfter($email, $clientIp);
        if ($retryAfter > 0) {
            header('Retry-After: ' . $retryAfter);
            JsonResponse::error(
                'LOGIN_RATE_LIMITED',
                'Zu viele fehlgeschlagene Anmeldeversuche. Bitte später erneut versuchen.',
                429
            );
        }

        if ($email === '' || $password === '' || strlen($email) > 254 || strlen($password) > 1024) {
            $rateLimiter->recordFailure($email, $clientIp);
            JsonResponse::error('LOGIN_FAILED', 'E-Mail-Adresse oder Passwort ist nicht korrekt.', 401);
        }

        $user = (new AuthService($database))->authenticate($email, $password);
        if ($user === null) {
            $rateLimiter->recordFailure($email, $clientIp);
            JsonResponse::error('LOGIN_FAILED', 'E-Mail-Adresse oder Passwort ist nicht korrekt.', 401);
        }
        if (($user['must_change_password'] ?? false) === true) {
            JsonResponse::error(
                'PASSWORD_CHANGE_REQUIRED',
                'Bitte ändere zuerst dein Passwort über die reguläre Webanmeldung.',
                403
            );
        }

        try {
            $session = $mobileAuth->createSession(
                $user,
                $installationId,
                $platform,
                $deviceName,
                $appVersion
            );
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'DEVICE_REVOKED') {
                JsonResponse::error(
                    'DEVICE_REVOKED',
                    'Dieses Gerät wurde gesperrt. Bitte wende dich an die zuständige Stelle.',
                    403
                );
            }
            if ($exception->getMessage() === 'INVALID_DEVICE') {
                JsonResponse::error('INVALID_DEVICE', 'Die Geräteangaben sind ungültig.', 422);
            }
            if ($exception->getMessage() === 'PASSWORD_CHANGE_REQUIRED') {
                JsonResponse::error('PASSWORD_CHANGE_REQUIRED', 'Bitte ändere zuerst dein Passwort.', 403);
            }
            throw $exception;
        }

        $rateLimiter->clearAccountIp($email, $clientIp);
        JsonResponse::send(['success' => true, 'user' => $user] + $session, 201);
    }

    if ($method === 'POST' && $path === '/api/v1/mobile/auth/refresh') {
        $input = readJsonBody(16_384);
        $refreshToken = isset($input['refresh_token']) && is_string($input['refresh_token'])
            ? $input['refresh_token'] : '';
        $clientIp = resolveClientIpAddress();
        $rateLimiter = new LoginRateLimiter($database);
        $retryAfter = $rateLimiter->refreshRetryAfter($clientIp, $refreshToken);
        if ($retryAfter > 0) {
            header('Retry-After: ' . $retryAfter);
            JsonResponse::error(
                'REFRESH_RATE_LIMITED',
                'Zu viele fehlgeschlagene Token-Erneuerungen. Bitte später erneut versuchen.',
                429
            );
        }

        try {
            $tokens = $mobileAuth->refresh($refreshToken);
        } catch (RuntimeException $exception) {
            $code = $exception->getMessage();
            if (in_array($code, ['REFRESH_TOKEN_EXPIRED', 'REFRESH_REPLAY_DETECTED', 'INVALID_REFRESH_TOKEN'], true)) {
                $rateLimiter->recordRefreshFailure($clientIp, $refreshToken);
            }
            if ($code === 'PASSWORD_CHANGE_REQUIRED') {
                JsonResponse::error($code, 'Bitte ändere zuerst dein Passwort über die reguläre Webanmeldung.', 403);
            }
            if ($code === 'REFRESH_TOKEN_EXPIRED') {
                JsonResponse::error($code, 'Die Anmeldung ist abgelaufen. Bitte melde dich erneut an.', 401);
            }
            if ($code === 'REFRESH_REPLAY_DETECTED') {
                JsonResponse::error($code, 'Eine ungültige Wiederverwendung wurde erkannt. Dieses Gerät wurde gesperrt.', 401);
            }
            if ($code === 'INVALID_REFRESH_TOKEN') {
                JsonResponse::error('INVALID_REFRESH_TOKEN', 'Die Anmeldung ist ungültig oder abgelaufen. Bitte melde dich erneut an.', 401);
            }
            // Unerwartete Runtime-/Datenbankfehler dürfen nicht als ungültige
            // Zugangsdaten maskiert werden; sie werden zentral protokolliert.
            throw $exception;
        }
        JsonResponse::send(['success' => true] + $tokens);
    }

    if ($method === 'POST' && $path === '/api/v1/mobile/auth/logout') {
        if ($accessToken === '' || $mobileAuth->authenticateAccessToken($accessToken) === null) {
            JsonResponse::error('AUTH_REQUIRED', 'Bitte melde dich erneut an.', 401);
        }
        $mobileAuth->logout($accessToken);
        JsonResponse::send(['success' => true]);
    }

    if ($method === 'GET' && $path === '/api/v1/mobile/auth/me') {
        if ($accessToken === '') {
            JsonResponse::error('AUTH_REQUIRED', 'Bitte melde dich erneut an.', 401);
        }
        $user = $mobileAuth->authenticateAccessToken($accessToken);
        if ($user === null) {
            JsonResponse::error('AUTH_REQUIRED', 'Bitte melde dich erneut an.', 401);
        }
        JsonResponse::send(['success' => true, 'user' => $user]);
    }

    if ($method === 'GET' && $path === '/api/v1/mobile/devices') {
        if ($accessToken === '') {
            JsonResponse::error('AUTH_REQUIRED', 'Bitte melde dich erneut an.', 401);
        }
        $user = $mobileAuth->authenticateAccessToken($accessToken);
        if ($user === null) {
            JsonResponse::error('AUTH_REQUIRED', 'Bitte melde dich erneut an.', 401);
        }
        JsonResponse::send([
            'success' => true,
            'devices' => $mobileAuth->listDevices((int) $user['id']),
        ]);
    }

    if ($method === 'DELETE' && preg_match('#^/api/v1/mobile/devices/([1-9][0-9]*)$#D', $path, $matches) === 1) {
        if ($accessToken === '') {
            JsonResponse::error('AUTH_REQUIRED', 'Bitte melde dich erneut an.', 401);
        }
        $user = $mobileAuth->authenticateAccessToken($accessToken);
        if ($user === null) {
            JsonResponse::error('AUTH_REQUIRED', 'Bitte melde dich erneut an.', 401);
        }
        $deviceId = filter_var($matches[1], FILTER_VALIDATE_INT);
        if (!is_int($deviceId) || $deviceId < 1) {
            JsonResponse::error('INVALID_DEVICE', 'Die Gerätekennung ist ungültig.', 400);
        }
        if (!$mobileAuth->revokeOwnDevice((int) $user['id'], $deviceId)) {
            JsonResponse::error('DEVICE_NOT_FOUND', 'Das Gerät wurde nicht gefunden.', 404);
        }
        JsonResponse::send(['success' => true]);
    }

    JsonResponse::error('NOT_FOUND', 'Der mobile API-Endpunkt wurde nicht gefunden.', 404);
}

/**
 * Ermittelt Methode und API-Pfad und verarbeitet die unterstützten Auth-Endpunkte.
 *
 * @return never
 */
function handleApiRequest(): never
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $path = is_string($path) ? rtrim($path, '/') : '';

    // Native API-Routen sind vom Browser-Session-/CSRF-Flow getrennt.
    if (str_starts_with($path, '/api/v1/mobile/')) {
        applyMobileCorsHeaders($method);
        runDueMobileTokenCleanup();
        if (str_starts_with($path, '/api/v1/mobile/data/')) {
            $path = handleMobileDataRequest($method, $path);
        } else {
            handleMobileAuthRequest($method, $path);
        }
    } else {
        // Auch reguläre Browser-API-Aufrufe übernehmen die Wartung; OPTIONS-
        // Preflights der nativen App verlassen applyMobileCorsHeaders() vorher.
        runDueMobileTokenCleanup();
    }

    if ($method === 'GET' && $path === '/api/v1/auth/csrf') {
        JsonResponse::send(['success' => true, 'csrf_token' => CsrfProtection::getToken()]);
    }

    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !isset($GLOBALS['mobile_api_user'])) {
        CsrfProtection::verifyRequest();
    }

    if ($method === 'POST' && $path === '/api/v1/auth/login') {
        $input = readJsonBody();
        $email = isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '';
        $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';

        $database = Database::connect();
        $rateLimiter = new LoginRateLimiter($database);
        // Ausschließlich REMOTE_ADDR verwenden: nicht vertrauenswürdige Forwarded-Header
        // könnten von einem Angreifer frei gesetzt werden.
        $clientIp = resolveClientIpAddress();
        $retryAfter = $rateLimiter->retryAfter($email, $clientIp);
        if ($retryAfter > 0) {
            header('Retry-After: ' . $retryAfter);
            JsonResponse::error(
                'LOGIN_RATE_LIMITED',
                'Zu viele fehlgeschlagene Anmeldeversuche. Bitte später erneut versuchen.',
                429
            );
        }

        if ($email === '' || $password === '' || strlen($email) > 254 || strlen($password) > 1024) {
            $rateLimiter->recordFailure($email, $clientIp);
            JsonResponse::error('LOGIN_FAILED', 'E-Mail-Adresse oder Passwort ist nicht korrekt.', 401);
        }

        $auth = new AuthService($database);
        $user = $auth->authenticate($email, $password);

        if ($user === null) {
            $rateLimiter->recordFailure($email, $clientIp);
            JsonResponse::error('LOGIN_FAILED', 'E-Mail-Adresse oder Passwort ist nicht korrekt.', 401);
        }

        // Ein erfolgreicher Login löscht nur den Zähler für diese Kombination
        // aus Konto und IP, niemals den gemeinsamen IP-Zähler.
        $rateLimiter->clearAccountIp($email, $clientIp);

        // Nach erfolgreicher Anmeldung wird die bisherige Sitzungskennung verworfen.
        SessionManager::regenerate();
        $_SESSION['user'] = $user;
        $csrfToken = CsrfProtection::rotateToken();

        JsonResponse::send([
            'success' => true,
            'user' => $user,
            'csrf_token' => $csrfToken,
        ]);
    }

    if ($method === 'GET' && $path === '/api/v1/auth/me') {
        $user = requireAuthenticatedUser(true);
        $passwordCheck = Database::connect()->prepare('SELECT must_change_password FROM users WHERE id = :id');
        $passwordCheck->execute(['id' => (int) $user['id']]);
        $user['must_change_password'] = (bool) $passwordCheck->fetchColumn();
        JsonResponse::send(['success' => true, 'user' => $user]);
    }

    if ($method === 'POST' && $path === '/api/v1/auth/logout') {
        requireAuthenticatedUser(true);
        SessionManager::destroy();
        JsonResponse::send(['success' => true]);
    }


    if ($method === 'POST' && $path === '/api/v1/auth/update-profile') {
        $user = requireAuthenticatedUser(true);
        $input = readJsonBody();
        $currentPassword = isset($input['current_password']) && is_string($input['current_password'])
            ? $input['current_password'] : '';
        $email = isset($input['email']) && is_string($input['email']) ? $input['email'] : '';
        $displayName = isset($input['display_name']) && is_string($input['display_name'])
            ? $input['display_name'] : '';
        $newPassword = isset($input['new_password']) && is_string($input['new_password'])
            ? $input['new_password'] : null;

        // Beide Endpunkte teilen dieselben Zähler: ein Wechsel zwischen
        // Profiländerung und Passwortänderung setzt den Schutz nicht zurück.
        $database = Database::connect();
        $rateLimiter = new LoginRateLimiter($database);
        $clientIp = resolveClientIpAddress();
        $retryAfter = $rateLimiter->passwordConfirmationRetryAfter((int) $user['id'], $clientIp);
        if ($retryAfter > 0) {
            header('Retry-After: ' . $retryAfter);
            JsonResponse::error(
                'PASSWORD_CONFIRMATION_RATE_LIMITED',
                'Zu viele fehlgeschlagene Passwortbestätigungen. Bitte später erneut versuchen.',
                429
            );
        }

        $auth = new AuthService($database);
        try {
            $profile = $auth->updateProfile(
                (int) $user['id'],
                $currentPassword,
                $email,
                $displayName,
                $newPassword
            );
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Das aktuelle Passwort ist nicht korrekt.') {
                $rateLimiter->recordPasswordConfirmationFailure((int) $user['id'], $clientIp);
            }
            JsonResponse::error('PROFILE_UPDATE_FAILED', $exception->getMessage(), 422);
        }

        $rateLimiter->clearPasswordConfirmationFailures((int) $user['id'], $clientIp);

        // Die Sitzung erhält die neuen Kontodaten; ein Passwortwechsel erneuert zusätzlich die Sitzungskennung.
        $_SESSION['user']['email'] = $profile['email'];
        $_SESSION['user']['display_name'] = $profile['display_name'];
        if ($newPassword !== null && $newPassword !== '') {
            $_SESSION['user']['must_change_password'] = false;
        }
        SessionManager::regenerate();
        $csrfToken = CsrfProtection::rotateToken();
        JsonResponse::send(['success' => true, 'user' => $_SESSION['user'], 'csrf_token' => $csrfToken]);
    }

    if ($method === 'POST' && $path === '/api/v1/auth/change-password') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $currentPassword = isset($input['current_password']) && is_string($input['current_password'])
            ? $input['current_password'] : '';
        $newPassword = isset($input['new_password']) && is_string($input['new_password'])
            ? $input['new_password'] : '';

        $database = Database::connect();
        $rateLimiter = new LoginRateLimiter($database);
        $clientIp = resolveClientIpAddress();
        $retryAfter = $rateLimiter->passwordConfirmationRetryAfter((int) $user['id'], $clientIp);
        if ($retryAfter > 0) {
            header('Retry-After: ' . $retryAfter);
            JsonResponse::error(
                'PASSWORD_CONFIRMATION_RATE_LIMITED',
                'Zu viele fehlgeschlagene Passwortbestätigungen. Bitte später erneut versuchen.',
                429
            );
        }

        $auth = new AuthService($database);
        try {
            $changed = $auth->changePassword((int) $user['id'], $currentPassword, $newPassword);
        } catch (RuntimeException $exception) {
            JsonResponse::error('PASSWORD_POLICY', $exception->getMessage(), 422);
        }

        if (!$changed) {
            $rateLimiter->recordPasswordConfirmationFailure((int) $user['id'], $clientIp);
            JsonResponse::error('PASSWORD_INVALID', 'Das bisherige Passwort ist nicht korrekt.', 400);
        }

        $rateLimiter->clearPasswordConfirmationFailures((int) $user['id'], $clientIp);

        SessionManager::regenerate();
        $csrfToken = CsrfProtection::rotateToken();
        JsonResponse::send(['success' => true, 'csrf_token' => $csrfToken]);
    }

    // Eine bestehende Teamleitung kann ein weiteres Team mit eigenem Dienstplanmodell anlegen.
    if ($method === 'POST' && $path === '/api/v1/team/create') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $name = isset($input['name']) && is_string($input['name']) ? $input['name'] : '';
        $database = Database::connect();
        $teamService = new TeamService($database);
        $leadCheck = $database->prepare(
            "SELECT 1 FROM user_roles ur
             INNER JOIN team_memberships tm ON tm.team_id = ur.team_id AND tm.user_id = ur.user_id
             WHERE ur.user_id = :user_id AND ur.role_key = 'team_lead'
               AND tm.is_active = 1 LIMIT 1"
        );
        $leadCheck->execute(['user_id' => (int) $user['id']]);
        if ($leadCheck->fetchColumn() === false) {
            JsonResponse::error('FORBIDDEN', 'Nur eine bestehende Teamleitung darf ein weiteres Team anlegen.', 403);
        }
        try {
            $newTeamId = $teamService->createTeam((int) $user['id'], $name);
        } catch (RuntimeException $exception) {
            JsonResponse::error('TEAM_CREATE_FAILED', $exception->getMessage(), 422);
        }

        // Die Sitzung muss das neu angelegte Team sofort kennen, damit der
        // anschließende Aufruf mit ?team_id=... tatsächlich dieses Team öffnet.
        $sessionUser = $_SESSION['user'];
        $sessionUser['teams'] = (new AuthService($database))->getUserTeams((int) $user['id']);
        $_SESSION['user'] = $sessionUser;

        JsonResponse::send(['success' => true, 'team_id' => $newTeamId], 201);
    }

    // Modellstatus und Modellentscheidung sind ausschließlich für Teamleitungen verfügbar.
    if ($method === 'GET' && $path === '/api/v1/team/schedule-model') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }

        $teamService = new TeamService(Database::connect());
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Für diese Aktion ist eine Teamleiterrolle erforderlich.', 403);
        }

        JsonResponse::send(['success' => true] + $teamService->getScheduleModelStatus($teamId));
    }

    if ($method === 'POST' && $path === '/api/v1/team/schedule-model') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $scheduleModel = isset($input['schedule_model']) && is_string($input['schedule_model'])
            ? $input['schedule_model'] : '';
        if ($teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }

        $teamService = new TeamService(Database::connect());
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Für diese Aktion ist eine Teamleiterrolle erforderlich.', 403);
        }

        try {
            $teamService->setScheduleModel($teamId, (int) $user['id'], $scheduleModel);
        } catch (RuntimeException $exception) {
            JsonResponse::error('SCHEDULE_MODEL_FAILED', $exception->getMessage(), 422);
        }

        JsonResponse::send(['success' => true] + $teamService->getScheduleModelStatus($teamId));
    }

    // Eigene registrierte Mobilgeräte: Mitarbeiter können ihre Installationen widerrufen.
    if ($method === 'GET' && $path === '/api/v1/account/mobile-devices') {
        $user = requireAuthenticatedUser();
        JsonResponse::send([
            'success' => true,
            'devices' => (new MobileAuthService(Database::connect()))->listDevices((int) $user['id']),
        ]);
    }

    if ($method === 'DELETE' && preg_match('#^/api/v1/account/mobile-devices/([1-9][0-9]*)$#D', $path, $matches) === 1) {
        $user = requireAuthenticatedUser();
        $deviceId = filter_var($matches[1], FILTER_VALIDATE_INT);
        if (!is_int($deviceId) || $deviceId < 1) {
            JsonResponse::error('INVALID_DEVICE', 'Die Gerätekennung ist ungültig.', 400);
        }
        if (!(new MobileAuthService(Database::connect()))->revokeOwnDevice((int) $user['id'], $deviceId)) {
            JsonResponse::error('DEVICE_NOT_FOUND', 'Das Gerät wurde nicht gefunden.', 404);
        }
        JsonResponse::send(['success' => true]);
    }

    // Teamleitungsverwaltung: Die Rollenprüfung und die Gerätezuordnung werden serverseitig geprüft.
    if ($method === 'GET' && $path === '/api/v1/team/mobile-devices') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Für diese Aktion ist eine Teamleiterrolle erforderlich.', 403);
        }
        JsonResponse::send([
            'success' => true,
            'devices' => (new MobileDeviceManagementService($database))->listTeamDevices($teamId),
        ]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/mobile-devices/manage') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $deviceId = readPositiveInt($input, 'device_id');
        $action = isset($input['action']) && is_string($input['action']) ? $input['action'] : '';
        if ($teamId < 1 || $deviceId < 1) {
            JsonResponse::error('INVALID_DEVICE', 'Team- oder Gerätekennung ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Für diese Aktion ist eine Teamleiterrolle erforderlich.', 403);
        }
        try {
            $status = (new MobileDeviceManagementService($database))->manageTeamDevice(
                $teamId, (int) $user['id'], $deviceId, $action
            );
        } catch (RuntimeException $exception) {
            $code = $exception->getMessage();
            $messages = [
                'INVALID_DEVICE_ACTION' => 'Die Geräteaktion ist ungültig.',
                'DEVICE_NOT_FOUND' => 'Das Gerät gehört keinem aktiven Mitglied dieses Teams.',
                'DEVICE_ALREADY_REVOKED' => 'Die Gerätenutzung wurde für dieses Team bereits dauerhaft widerrufen.',
                'DEVICE_NOT_BLOCKED' => 'Das Gerät ist derzeit nicht vorübergehend gesperrt.',
            ];
            JsonResponse::error('DEVICE_MANAGEMENT_FAILED', $messages[$code] ?? 'Die Geräteaktion konnte nicht ausgeführt werden.', 422);
        }
        JsonResponse::send(['success' => true, 'status' => $status]);
    }

    if ($method === 'GET' && $path === '/api/v1/team/members') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }

        $teamService = new TeamService(Database::connect());
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Für diese Aktion ist eine Teamleiterrolle erforderlich.', 403);
        }

        JsonResponse::send([
            'success' => true,
            'members' => $teamService->listMembers($teamId),
        ]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/members') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        if ($teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }

        $teamService = new TeamService(Database::connect());
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Für diese Aktion ist eine Teamleiterrolle erforderlich.', 403);
        }

        $email = isset($input['email']) && is_string($input['email']) ? $input['email'] : '';
        $displayName = isset($input['display_name']) && is_string($input['display_name']) ? $input['display_name'] : '';
        $password = isset($input['initial_password']) && is_string($input['initial_password']) ? $input['initial_password'] : '';
        $alsoTeamLead = ($input['also_team_lead'] ?? false) === true;

        try {
            $member = $teamService->createMember(
                $teamId,
                (int) $user['id'],
                $email,
                $displayName,
                $password,
                $alsoTeamLead
            );
        } catch (RuntimeException $exception) {
            JsonResponse::error('VALIDATION_ERROR', $exception->getMessage(), 422);
        }

        JsonResponse::send(['success' => true, 'member' => $member], 201);
    }



    // Administrative Aktionen an bestehenden Teamkonten.
    if ($method === 'POST' && $path === '/api/v1/team/members/manage') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $memberId = readPositiveInt($input, 'member_id');
        $action = isset($input['action']) && is_string($input['action']) ? $input['action'] : '';
        if ($teamId < 1 || $memberId < 1) {
            JsonResponse::error('INVALID_MEMBER', 'Team- oder Mitarbeiter-ID ist ungültig.', 400);
        }

        $database = Database::connect();
        $teamService = new TeamService($database);
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Für diese Aktion ist eine Teamleiterrolle erforderlich.', 403);
        }

        try {
            switch ($action) {
                case 'activate':
                    $teamService->setMemberActive($teamId, (int) $user['id'], $memberId, true);
                    break;
                case 'deactivate':
                    $teamService->setMemberActive($teamId, (int) $user['id'], $memberId, false);
                    break;
                case 'reset_password':
                    $temporaryPassword = isset($input['temporary_password']) && is_string($input['temporary_password'])
                        ? $input['temporary_password'] : '';
                    $teamService->resetMemberPassword($teamId, (int) $user['id'], $memberId, $temporaryPassword);
                    break;
                case 'set_color':
                    $color = isset($input['color']) && is_string($input['color']) ? $input['color'] : '';
                    $teamService->setMemberColor($teamId, (int) $user['id'], $memberId, $color);
                    break;
                case 'delete':
                    $teamService->deleteMember($teamId, (int) $user['id'], $memberId);
                    break;
                default:
                    JsonResponse::error('INVALID_ACTION', 'Diese Mitarbeiteraktion ist nicht bekannt.', 400);
            }
        } catch (RuntimeException $exception) {
            JsonResponse::error('MEMBER_ACTION_FAILED', $exception->getMessage(), 422);
        }

        JsonResponse::send(['success' => true]);
    }

    // Versandstatus und manueller Wiederholungsversand sind ausschließlich für Teamleitungen verfügbar.
    if ($method === 'GET' && $path === '/api/v1/team/ntfy-notifications') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf den Versandstatus einsehen.', 403);
        }
        JsonResponse::send([
            'success' => true,
            'notifications' => (new NtfyNotificationService($database))->listPendingForTeam($teamId),
        ]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/ntfy-notifications/retry') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $notificationId = readPositiveInt($input, 'notification_id');
        if ($teamId < 1 || $notificationId < 1) {
            JsonResponse::error('INVALID_NOTIFICATION', 'Team- oder Benachrichtigungs-ID ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf den Versand erneut anstoßen.', 403);
        }
        try {
            $result = (new NtfyNotificationService($database))->retry($teamId, $notificationId);
        } catch (RuntimeException $exception) {
            JsonResponse::error('NTFY_RETRY_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'result' => $result]);
    }

    // Mitarbeiter stellen Frei-Anträge zu eigenen Diensten; Teamleitungen lesen die offene Liste.
    // Die Vorgangsübersicht erhält nur die eigenen Abwesenheiten mit neutraler Kategorie und Planungsstatus.
    if ($method === 'GET' && $path === '/api/v1/team/absences/mine') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'employee')) {
            JsonResponse::error('FORBIDDEN', 'Nur Mitarbeiter dieses Teams können eigene Abwesenheiten abrufen.', 403);
        }
        JsonResponse::send([
            'success' => true,
            'absences' => (new AbsenceService($database))->listForEmployee($teamId, (int) $user['id']),
        ]);
    }

    if ($method === 'GET' && $path === '/api/v1/team/free-requests') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        $month = isset($_GET['month']) && is_string($_GET['month']) ? $_GET['month'] : null;
        if (!is_int($teamId) || $teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        if ($month !== null && !preg_match('/^\\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
            JsonResponse::error('INVALID_MONTH', 'Der ausgewählte Monat ist ungültig.', 400);
        }
        $database = Database::connect();
        $roles = new TeamService($database);
        // Die Mitarbeiter-App erhält ausschließlich die persönliche Mitarbeitersicht,
        // selbst wenn das Konto zusätzlich eine Teamleiterrolle besitzt.
        $isMobileRequest = is_array($GLOBALS['mobile_api_user'] ?? null);
        $isLead = !$isMobileRequest && $roles->hasRole((int)$user['id'],$teamId,'team_lead');
        $isEmployee = $roles->hasRole((int)$user['id'],$teamId,'employee');
        if (!$isLead && !$isEmployee) JsonResponse::error('FORBIDDEN','Sie gehören nicht zu diesem Team.',403);
        $requests = new FreeRequestService($database);
        JsonResponse::send([
            'success'=>true,
            'requests'=>$isLead ? $requests->listOpenForTeam($teamId) : [],
            'requested_shift_ids'=>$isLead ? [] : $requests->listOpenShiftIdsForEmployee($teamId,(int)$user['id']),
            'rejected_requests'=>$isLead ? [] : $requests->listRejectedForEmployee($teamId,(int)$user['id']),
            'my_requests'=>$isLead ? [] : $requests->listForEmployee($teamId,(int)$user['id'],$month),
        ]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/free-requests') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $shiftId = readPositiveInt($input, 'shift_id');
        if ($teamId < 1 || $shiftId < 1) JsonResponse::error('INVALID_REQUEST','Team- oder Dienst-ID ist ungültig.',400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'],$teamId,'employee')) {
            JsonResponse::error('FORBIDDEN','Nur Teammitglieder mit Mitarbeiterrolle können Frei beantragen.',403);
        }
        try {
            $request = (new FreeRequestService($database))->create($teamId,(int)$user['id'],$shiftId);
        } catch (RuntimeException $exception) {
            JsonResponse::error('FREE_REQUEST_INVALID',$exception->getMessage(),422);
        }
        JsonResponse::send(['success'=>true,'request'=>$request],201);
    }

    // Nur Teamleitungen dürfen Frei-Anträge genehmigen oder ablehnen.
    if ($method === 'POST' && $path === '/api/v1/team/free-requests/decision') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $requestId = readPositiveInt($input, 'request_id');
        $decision = is_string($input['decision'] ?? null) ? $input['decision'] : '';
        if ($teamId < 1 || $requestId < 1) {
            JsonResponse::error('INVALID_REQUEST', 'Team- oder Antrags-ID ist ungültig.', 400);
        }

        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Frei-Anträge entscheiden.', 403);
        }

        try {
            $result = (new FreeRequestService($database))->decide(
                $teamId,
                (int) $user['id'],
                $requestId,
                $decision
            );
        } catch (RuntimeException $exception) {
            JsonResponse::error('FREE_REQUEST_DECISION_FAILED', $exception->getMessage(), 422);
        }

        JsonResponse::send(['success' => true, 'decision' => $result]);
    }

    // Tauschangebote: Empfänger reagieren selbst; die Teamleitung setzt angenommene Tausche nur um.
    if ($method === 'GET' && $path === '/api/v1/team/shift-swaps') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        $month = isset($_GET['month']) && is_string($_GET['month']) ? $_GET['month'] : null;
        if (!is_int($teamId) || $teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        if ($month !== null && !preg_match('/^\\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
            JsonResponse::error('INVALID_MONTH', 'Der ausgewählte Monat ist ungültig.', 400);
        }
        $database = Database::connect();
        $roles = new TeamService($database);
        // Teamweite Leitungslisten bleiben im nativen Mitarbeiterbereich verborgen.
        $isMobileRequest = is_array($GLOBALS['mobile_api_user'] ?? null);
        $isLead = !$isMobileRequest && $roles->hasRole((int)$user['id'], $teamId, 'team_lead');
        $isEmployee = $roles->hasRole((int)$user['id'], $teamId, 'employee');
        if (!$isLead && !$isEmployee) JsonResponse::error('FORBIDDEN', 'Sie gehören nicht zu diesem Team.', 403);
        $service = new ShiftSwapService($database);
        JsonResponse::send([
            'success' => true,
            'offers' => $isEmployee ? $service->listForEmployee($teamId, (int)$user['id'], $month) : [],
            'team_offers' => $isLead ? $service->listForTeamLead($teamId) : [],
        ]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/shift-swaps') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $offeredShiftId = readPositiveInt($input, 'offered_shift_id');
        $recipientShiftId = readPositiveInt($input, 'recipient_shift_id');
        if ($teamId < 1 || $offeredShiftId < 1 || $recipientShiftId < 1) JsonResponse::error('INVALID_REQUEST', 'Bitte beide Dienste auswählen.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'employee')) {
            JsonResponse::error('FORBIDDEN', 'Nur Teammitglieder können Tauschangebote erstellen.', 403);
        }
        try {
            $offer = (new ShiftSwapService($database))->create($teamId, (int)$user['id'], $offeredShiftId, $recipientShiftId);
        } catch (RuntimeException $exception) {
            JsonResponse::error('SHIFT_SWAP_INVALID', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'offer' => $offer], 201);
    }

    if ($method === 'POST' && $path === '/api/v1/team/shift-swaps/respond') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $offerId = readPositiveInt($input, 'offer_id');
        $decision = is_string($input['decision'] ?? null) ? $input['decision'] : '';
        if ($teamId < 1 || $offerId < 1) JsonResponse::error('INVALID_REQUEST', 'Team- oder Angebots-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'employee')) {
            JsonResponse::error('FORBIDDEN', 'Nur Teammitglieder können auf Tauschangebote reagieren.', 403);
        }
        try {
            $result = (new ShiftSwapService($database))->respond($teamId, (int)$user['id'], $offerId, $decision);
        } catch (RuntimeException $exception) {
            JsonResponse::error('SHIFT_SWAP_RESPONSE_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'offer' => $result]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/shift-swaps/apply') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $offerId = readPositiveInt($input, 'offer_id');
        if ($teamId < 1 || $offerId < 1) JsonResponse::error('INVALID_REQUEST', 'Team- oder Angebots-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf angenommene Tausche umsetzen.', 403);
        }
        try {
            $result = (new ShiftSwapService($database))->apply($teamId, (int)$user['id'], $offerId);
        } catch (RuntimeException $exception) {
            JsonResponse::error('SHIFT_SWAP_APPLY_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'offer' => $result]);
    }

    // Teamweite Vergütungsregel für Bereitschaftsdienste.
    // Vertragliche Sollstunden werden zentral pro Team mit zeitlicher Gültigkeit verwaltet.
    if ($method === 'GET' && $path === '/api/v1/team/contract-hours') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf die Vertragssollstunden verwalten.', 403);
        }
        $entries = (new ContractHoursService($database))->listForTeam($teamId, 200, $month);
        JsonResponse::send(['success' => true, 'entries' => $entries]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/contract-hours') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $employeeId = readPositiveInt($input, 'employee_id');
        $effectiveMonth = isset($input['effective_month']) && is_string($input['effective_month'])
            ? $input['effective_month'] : '';
        $weekly = $input['weekly_hundredths'] ?? null;
        $monthly = $input['monthly_hundredths'] ?? null;
        $isValidInteger = static fn ($value): bool => $value === null
            || (is_int($value) && $value >= 1);
        if ($teamId < 1 || $employeeId < 1 || !$isValidInteger($weekly) || !$isValidInteger($monthly)) {
            JsonResponse::error('INVALID_CONTRACT_HOURS', 'Team, Mitarbeiter oder Stundenwert ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Vertragssollstunden ändern.', 403);
        }
        try {
            $entry = (new ContractHoursService($database))->save(
                $teamId,
                (int) $user['id'],
                $employeeId,
                $effectiveMonth,
                $weekly,
                $monthly
            );
        } catch (RuntimeException $exception) {
            JsonResponse::error('CONTRACT_HOURS_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'entry' => $entry]);
    }

    if ($method === 'GET' && $path === '/api/v1/team/settings') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        $teamService = new TeamService(Database::connect());
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'employee')
            && !$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Sie gehören nicht zu diesem Team.', 403);
        }
        $database = Database::connect();
        $statement = $database->prepare('SELECT night_shift_credit_percent FROM team_settings WHERE team_id = :team_id');
        $statement->execute(['team_id' => $teamId]);
        $value = $statement->fetchColumn();
        JsonResponse::send(['success' => true, 'settings' => [
            'night_shift_credit_percent' => $value === false ? 12.5 : (float) $value,
        ]]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/settings') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $creditPercent = $input['night_shift_credit_percent'] ?? null;
        if ($teamId < 1 || !is_numeric($creditPercent) || !is_finite((float) $creditPercent)
            || (float) $creditPercent < 0 || (float) $creditPercent > 100) {
            JsonResponse::error('INVALID_TEAM_SETTING', 'Bitte einen Anrechnungsanteil zwischen 0 und 100 Prozent angeben.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Vergütungsregeln ändern.', 403);
        }
        $settingsSql = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'INSERT INTO team_settings (team_id, night_shift_credit_percent, updated_by)
               VALUES (:team_id, :credit_percent, :updated_by)
               ON CONFLICT(team_id) DO UPDATE SET
                   night_shift_credit_percent = excluded.night_shift_credit_percent,
                   updated_by = excluded.updated_by'
            : 'INSERT INTO team_settings (team_id, night_shift_credit_percent, updated_by)
               VALUES (:team_id, :credit_percent, :updated_by)
               ON DUPLICATE KEY UPDATE night_shift_credit_percent = VALUES(night_shift_credit_percent),
                                       updated_by = VALUES(updated_by)';
        $statement = $database->prepare($settingsSql);
        $statement->execute([
            'team_id' => $teamId,
            'credit_percent' => round((float) $creditPercent, 2),
            'updated_by' => (int) $user['id'],
        ]);
        JsonResponse::send(['success' => true, 'settings' => [
            'night_shift_credit_percent' => round((float) $creditPercent, 2),
        ]]);
    }

    // Dienstplanänderungen: persönliche Sicht und getrennte Teamleitungssicht.
    if ($method === 'GET' && $path === '/api/v1/team/schedule-changes') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        $view = isset($_GET['view']) && is_string($_GET['view']) ? $_GET['view'] : 'mine';
        $month = isset($_GET['month']) && is_string($_GET['month']) ? $_GET['month'] : null;
        if (!is_int($teamId) || $teamId < 1 || !in_array($view, ['mine', 'team'], true)
            || ($month !== null && !preg_match('/^\\d{4}-(0[1-9]|1[0-2])$/D', $month))) {
            JsonResponse::error('INVALID_REQUEST', 'Team oder Änderungsansicht ist ungültig.', 400);
        }

        $database = Database::connect();
        $roles = new TeamService($database);
        if ($view === 'team') {
            if (!$roles->hasRole((int) $user['id'], $teamId, 'team_lead')) {
                JsonResponse::error('FORBIDDEN', 'Die teamweite Änderungsübersicht ist ausschließlich für die Teamleitung bestimmt.', 403);
            }
            $changes = (new ScheduleChangeService($database))->listForTeam($teamId, 200, $month);
        } else {
            if (!$roles->hasRole((int) $user['id'], $teamId, 'employee')
                && !$roles->hasRole((int) $user['id'], $teamId, 'team_lead')) {
                JsonResponse::error('FORBIDDEN', 'Die persönliche Änderungsübersicht ist nur für Mitglieder dieses Teams bestimmt.', 403);
            }
            $changes = (new ScheduleChangeService($database))->listForEmployee($teamId, (int) $user['id'], 100, $month);
        }
        JsonResponse::send(['success' => true, 'view' => $view, 'changes' => $changes]);
    }

    // Monatsstatus: Teammitglieder dürfen ihn lesen, ändern darf ihn nur die Teamleitung.
    if ($method === 'GET' && $path === '/api/v1/team/plan-status') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        $month = isset($_GET['month']) && is_string($_GET['month']) ? $_GET['month'] : '';
        if (!is_int($teamId) || $teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }
        $teamService = new TeamService(Database::connect());
        $isEmployee = $teamService->hasRole((int) $user['id'], $teamId, 'employee');
        $isTeamLead = $teamService->hasRole((int) $user['id'], $teamId, 'team_lead');
        if (!$isEmployee && !$isTeamLead) {
            JsonResponse::error('FORBIDDEN', 'Sie gehören nicht zu diesem Team.', 403);
        }
        try {
            $status = (new MonthPlanService(Database::connect()))->getStatus($teamId, $month);
        } catch (RuntimeException $exception) {
            JsonResponse::error('INVALID_MONTH', $exception->getMessage(), 400);
        }
        JsonResponse::send(['success' => true, 'plan_status' => $status]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/plan-status') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $month = is_string($input['month'] ?? null) ? $input['month'] : '';
        $statusValue = is_string($input['status'] ?? null) ? $input['status'] : '';
        if ($teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }
        $database = Database::connect();
        $teamService = new TeamService($database);
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf den Planstatus ändern.', 403);
        }
        try {
            $status = (new MonthPlanService($database))->setStatus(
                $teamId, (int) $user['id'], $month, $statusValue
            );
        } catch (RuntimeException $exception) {
            JsonResponse::error('PLAN_STATUS_INVALID', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'plan_status' => $status]);
    }

    // Jahresbezogene Dienstplansicherungen sind ausschließlich für Teamleitungen verfügbar.
    if ($method === 'GET' && $path === '/api/v1/team/plan-backups') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1 || !is_int($year) || $year < 2000 || $year > 2200) {
            JsonResponse::error('INVALID_BACKUP_QUERY', 'Team oder Kalenderjahr ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Dienstplansicherungen einsehen.', 403);
        }
        JsonResponse::send([
            'success' => true,
            'backups' => (new PlanBackupService($database))->listYearBackups($teamId, $year),
        ]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/plan-backups') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $year = readPositiveInt($input, 'year');
        if ($teamId < 1 || $year < 2000 || $year > 2200) {
            JsonResponse::error('INVALID_BACKUP_QUERY', 'Team oder Kalenderjahr ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Dienstpläne sichern.', 403);
        }
        try {
            $result = (new PlanBackupService($database))->createYearBackups($teamId, (int) $user['id'], $year);
        } catch (RuntimeException $exception) {
            JsonResponse::error('PLAN_BACKUP_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true] + $result);
    }

    if ($method === 'POST' && $path === '/api/v1/team/plan-backups/restore') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $backupIds = $input['backup_ids'] ?? [];
        if ($teamId < 1 || !is_array($backupIds) || $backupIds === [] || count($backupIds) > 12) {
            JsonResponse::error('INVALID_BACKUP_SELECTION', 'Bitte wähle gültige Sicherungen aus.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Dienstpläne wiederherstellen.', 403);
        }
        try {
            $restored = (new PlanBackupService($database))->restoreMany($teamId, (int) $user['id'], $backupIds);
        } catch (RuntimeException $exception) {
            JsonResponse::error('PLAN_RESTORE_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'restored' => $restored]);
    }

    // Kalenderabwesenheiten sind für Teammitglieder sichtbar, Gründe nur für Teamleitungen.
    if ($method === 'GET' && $path === '/api/v1/team/absences') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        $month = isset($_GET['month']) && is_string($_GET['month']) ? $_GET['month'] : '';
        if (!is_int($teamId) || $teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }
        $database = Database::connect();
        $teamService = new TeamService($database);
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'employee')
            && !$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Sie gehören nicht zu diesem Team.', 403);
        }
        try {
            $items = (new AbsenceService($database))->listForMonth($teamId, $month);
        } catch (RuntimeException $exception) {
            JsonResponse::error('ABSENCE_INVALID', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'absences' => $items]);
    }

    // Vertrauliche Gründe und interne Notizen dürfen ausschließlich Teamleitungen abrufen.
    if ($method === 'GET' && $path === '/api/v1/team/absences/manage') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Abwesenheitsgründe einsehen.', 403);
        }
        JsonResponse::send(['success' => true, 'absences' => (new AbsenceService($database))->listForManagement($teamId, (int) $user['id'])]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/absences') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        if ($teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Abwesenheiten eintragen.', 403);
        }
        try {
            $id = (new AbsenceService($database))->create($teamId, (int) $user['id'], $input);
        } catch (RuntimeException $exception) {
            JsonResponse::error('ABSENCE_INVALID', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'absence_id' => $id], 201);
    }

    if ($method === 'POST' && $path === '/api/v1/team/absences/update') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $absenceId = readPositiveInt($input, 'absence_id');
        if ($teamId < 1 || $absenceId < 1) JsonResponse::error('INVALID_ABSENCE', 'Die Abwesenheits-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Abwesenheiten ändern.', 403);
        }
        try {
            (new AbsenceService($database))->update($teamId, (int) $user['id'], $absenceId, $input);
        } catch (RuntimeException $exception) {
            JsonResponse::error('ABSENCE_INVALID', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/absences/delete') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $absenceId = readPositiveInt($input, 'absence_id');
        if ($teamId < 1 || $absenceId < 1) JsonResponse::error('INVALID_ABSENCE', 'Die Abwesenheits-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Abwesenheiten löschen.', 403);
        }
        $deleted = (new AbsenceService($database))->delete($teamId, (int) $user['id'], $absenceId);
        if (!$deleted) JsonResponse::error('ABSENCE_NOT_FOUND', 'Die Abwesenheit wurde nicht gefunden.', 404);
        JsonResponse::send(['success' => true]);
    }

    // Teammitglieder mit Mitarbeiterrolle dürfen den gemeinsamen Dienstplan lesen.
    if ($method === 'GET' && $path === '/api/v1/team/shifts') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        $month = isset($_GET['month']) && is_string($_GET['month']) ? $_GET['month'] : '';
        if (!is_int($teamId) || $teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }

        $teamService = new TeamService(Database::connect());
        $isEmployee = $teamService->hasRole((int) $user['id'], $teamId, 'employee');
        $isTeamLead = $teamService->hasRole((int) $user['id'], $teamId, 'team_lead');
        if (!$isEmployee && !$isTeamLead) {
            JsonResponse::error('FORBIDDEN', 'Sie gehören nicht zu diesem Team.', 403);
        }

        $shiftService = new ShiftService(Database::connect());
        JsonResponse::send([
            'success' => true,
            'shifts' => $shiftService->listForMonth($teamId, $month),
        ]);
    }

    // Nur Teamleitungen dürfen neue Dienste im gemeinsamen Dienstplan eintragen.
    if ($method === 'POST' && $path === '/api/v1/team/shifts') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        if ($teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }

        $teamService = new TeamService(Database::connect());
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Dienste eintragen.', 403);
        }

        try {
            $shift = (new ShiftService(Database::connect()))->create($teamId, (int) $user['id'], $input);
        } catch (RuntimeException $exception) {
            JsonResponse::error('SHIFT_INVALID', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'shift' => $shift], 201);
    }


    // Poolmodell: Die Teamleitung stellt offene Dienste bereit; Beschäftigte übernehmen sie selbst.
    if ($method === 'POST' && $path === '/api/v1/team/pool-shifts') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        if ($teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf offene Pooldienste bereitstellen.', 403);
        }
        try {
            $shift = (new PoolService($database))->createOpenShift($teamId, (int) $user['id'], $input);
        } catch (RuntimeException $exception) {
            JsonResponse::error('POOL_SHIFT_INVALID', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'shift' => $shift], 201);
    }

    // Die Teamleitung kann einen offenen Dienst gezielt einem Mitarbeiter zuweisen.
    if ($method === 'POST' && $path === '/api/v1/team/pool-shifts/assign') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $shiftId = readPositiveInt($input, 'shift_id');
        $memberId = readPositiveInt($input, 'member_id');
        if ($teamId < 1 || $shiftId < 1 || $memberId < 1) {
            JsonResponse::error('INVALID_POOL_ASSIGNMENT', 'Team-, Dienst- oder Mitarbeiter-ID ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Pooldienste zuweisen.', 403);
        }
        try {
            $result = (new PoolService($database))->assignOpenShift(
                $teamId, (int) $user['id'], $shiftId, $memberId
            );
        } catch (RuntimeException $exception) {
            JsonResponse::error('POOL_ASSIGNMENT_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'assignment' => $result]);
    }

    // Die Teamleitung kann die Zuordnung eines übernommenen Pooldienstes aufheben.
    // Der Dienst bleibt erhalten und wird wieder für alle Mitarbeiter zur Übernahme freigegeben.
    if ($method === 'POST' && $path === '/api/v1/team/pool-shifts/release') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $shiftId = readPositiveInt($input, 'shift_id');
        if ($teamId < 1 || $shiftId < 1) {
            JsonResponse::error('INVALID_POOL_SHIFT', 'Team- oder Dienst-ID ist ungültig.', 400);
        }

        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Dienstzuordnungen aufheben.', 403);
        }
        try {
            $result = (new PoolService($database))->releaseAssignedShift(
                $teamId, (int) $user['id'], $shiftId
            );
        } catch (RuntimeException $exception) {
            JsonResponse::error('POOL_RELEASE_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'release' => $result]);
    }

    // Mitarbeiter übernehmen einen offenen Dienst. Die Datenbank sperrt den Eintrag
    // während der Zuteilung, damit parallele Übernahmen ausgeschlossen sind.
    if ($method === 'POST' && $path === '/api/v1/team/pool-shifts/claim') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $shiftId = readPositiveInt($input, 'shift_id');
        if ($teamId < 1 || $shiftId < 1) {
            JsonResponse::error('INVALID_POOL_SHIFT', 'Team- oder Dienst-ID ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'employee')) {
            JsonResponse::error('FORBIDDEN', 'Nur Mitarbeiter dieses Teams können einen Dienst übernehmen.', 403);
        }
        try {
            $result = (new PoolService($database))->claimShift($teamId, (int) $user['id'], $shiftId);
        } catch (RuntimeException $exception) {
            JsonResponse::error('POOL_CLAIM_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true, 'claim' => $result]);
    }

    // Eigenständige Jahresplanung: Konfiguration, reine Vorschau und explizite Übernahme.
    if ($method === 'GET' && $path === '/api/v1/team/year-planning/members') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        if (!is_int($teamId) || $teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf die Jahresplanung öffnen.', 403);
        }
        try {
            $planner = new YearPlanningService($database);
            JsonResponse::send(['success'=>true,'members'=>$planner->members($teamId),'slots'=>$planner->slots($teamId),'schedule_model'=>$planner->teamScheduleModel($teamId),'team_shift_count'=>$planner->teamShiftCount($teamId)]);
        } catch (RuntimeException $exception) {
            JsonResponse::error('YEAR_PLAN_SETUP_FAILED', $exception->getMessage(), 422);
        }
    }

    if ($method === 'POST' && $path === '/api/v1/team/year-planning/slots') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $slotIds = is_array($input['employee_ids'] ?? null) ? $input['employee_ids'] : [];
        if ($teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);

        // Auch die Mitarbeiter-IDs der Rotationsplätze strikt als positive Integer lesen.
        $validatedSlotIds = [];
        foreach ($slotIds as $candidate) {
            $candidateId = readPositiveInt(['id' => $candidate], 'id');
            if ($candidateId < 1) {
                JsonResponse::error('INVALID_EMPLOYEES', 'Die Mitarbeiterauswahl ist ungültig.', 400);
            }
            $validatedSlotIds[] = $candidateId;
        }
        $slotIds = $validatedSlotIds;
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Rotationsplätze konfigurieren.', 403);
        }
        try { (new YearPlanningService($database))->saveSlots($teamId, $slotIds, (int)$user['id']); }
        catch (RuntimeException $exception) { JsonResponse::error('ROTATION_SLOTS_INVALID', $exception->getMessage(), 422); }
        JsonResponse::send(['success'=>true]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/year-planning/preview') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $year = (int)($input['year'] ?? 0);
        $includeProvisional = ($input['include_provisional'] ?? false) === true;
        $restVariant = is_string($input['rest_variant'] ?? null) ? $input['rest_variant'] : 'current';
        $planModel = is_string($input['model'] ?? null) ? $input['model'] : 'block';
        $employeeIds = null;
        if (array_key_exists('employee_ids', $input)) {
            if (!is_array($input['employee_ids'])) JsonResponse::error('INVALID_EMPLOYEES', 'Die Mitarbeiterauswahl ist ungültig.', 400);
            $employeeIds = [];
            foreach ($input['employee_ids'] as $candidate) {
                $candidateId = readPositiveInt(['id' => $candidate], 'id');
                if ($candidateId < 1) {
                    JsonResponse::error('INVALID_EMPLOYEES', 'Die Mitarbeiterauswahl ist ungültig.', 400);
                }
                $employeeIds[] = $candidateId;
            }
        }
        if ($teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        if (!in_array($planModel, YearPlanningService::MODELS, true)) {
            JsonResponse::error('INVALID_PLAN_MODEL', 'Das Planungsmodell ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf die Jahresplanung berechnen.', 403);
        }
        try { $result = (new YearPlanningService($database))->preview($teamId, $year, $includeProvisional, $restVariant, $planModel, $employeeIds); }
        catch (RuntimeException $exception) { JsonResponse::error('YEAR_PLAN_PREVIEW_FAILED', $exception->getMessage(), 422); }
        JsonResponse::send(['success'=>true,'preview'=>$result]);
    }

    if ($method === 'GET' && $path === '/api/v1/team/year-planning/operational-conflicts') {
        $user = requireAuthenticatedUser();
        $teamId = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
        $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
        $restVariant = is_string($_GET['rest_variant'] ?? null) ? $_GET['rest_variant'] : 'current';
        $planModel = is_string($_GET['model'] ?? null) ? $_GET['model'] : null;
        if (!is_int($teamId) || $teamId < 1 || !is_int($year) || $year < 2027) {
            JsonResponse::error('INVALID_YEAR_PLAN_QUERY', 'Team oder Planungsjahr ist ungültig.', 400);
        }
        if ($planModel !== null && !in_array($planModel, YearPlanningService::MODELS, true)) {
            JsonResponse::error('INVALID_PLAN_MODEL', 'Das Planungsmodell ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Dienstplankonflikte prüfen.', 403);
        }
        try {
            $result = (new YearPlanningService($database))->operationalConflicts($teamId, $year, $restVariant, $planModel);
        } catch (RuntimeException $exception) {
            JsonResponse::error('OPERATIONAL_CONFLICT_CHECK_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success'=>true,'result'=>$result]);
    }

    if ($method === 'POST' && $path === '/api/v1/team/year-planning/commit') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $year = (int)($input['year'] ?? 0);
        $includeProvisional = ($input['include_provisional'] ?? false) === true;
        $previewHash = is_string($input['preview_hash'] ?? null) ? $input['preview_hash'] : '';
        $restVariant = is_string($input['rest_variant'] ?? null) ? $input['rest_variant'] : 'current';
        $planModel = is_string($input['model'] ?? null) ? $input['model'] : 'block';
        $employeeIds = null;
        if (array_key_exists('employee_ids', $input)) {
            if (!is_array($input['employee_ids'])) JsonResponse::error('INVALID_EMPLOYEES', 'Die Mitarbeiterauswahl ist ungültig.', 400);
            $employeeIds = [];
            foreach ($input['employee_ids'] as $candidate) {
                $candidateId = readPositiveInt(['id' => $candidate], 'id');
                if ($candidateId < 1) {
                    JsonResponse::error('INVALID_EMPLOYEES', 'Die Mitarbeiterauswahl ist ungültig.', 400);
                }
                $employeeIds[] = $candidateId;
            }
        }
        if ($teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        if (!in_array($planModel, YearPlanningService::MODELS, true)) {
            JsonResponse::error('INVALID_PLAN_MODEL', 'Das Planungsmodell ist ungültig.', 400);
        }
        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int)$user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf einen Jahresplan übernehmen.', 403);
        }
        try { $result = (new YearPlanningService($database))->commit($teamId, (int)$user['id'], $year, $includeProvisional, $previewHash, $restVariant, $planModel, $employeeIds); }
        catch (RuntimeException $exception) { JsonResponse::error('YEAR_PLAN_COMMIT_FAILED', $exception->getMessage(), 422); }
        JsonResponse::send(['success'=>true] + $result, 201);
    }

    // Erzeugt für ein Poolteam alle offenen Dienste eines Kalenderjahres.
    if ($method === 'POST' && $path === '/api/v1/team/pool/generate-year') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $year = isset($input['year']) && is_numeric($input['year']) ? (int) $input['year'] : 0;
        if ($teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        if ($year < 2027 || $year > 2035) JsonResponse::error('INVALID_YEAR', 'Bitte ein Kalenderjahr zwischen 2027 und 2035 auswählen.', 400);

        $database = Database::connect();
        if (!(new TeamService($database))->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf den Poolplan erzeugen.', 403);
        }

        try {
            $result = (new PoolService($database))->generateYear($teamId, (int) $user['id'], $year);
        } catch (RuntimeException $exception) {
            JsonResponse::error('POOL_PLAN_GENERATION_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true] + $result, 201);
    }

    // Übernimmt einmalig bisherige lokale Dienste aus dem Browser in die Teamdatenbank.
    if ($method === 'POST' && $path === '/api/v1/team/shifts/import') {
        $user = requireAuthenticatedUser();
        // Der einmalige Alt-Datenimport darf größere Datenmengen übertragen,
        // bleibt aber ebenfalls auf maximal 10 MiB begrenzt.
        $input = readJsonBody(10 * 1024 * 1024);
        $teamId = readPositiveInt($input, 'team_id');
        $legacyShifts = is_array($input['shifts'] ?? null) ? $input['shifts'] : [];
        if ($teamId < 1) {
            JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        }

        $teamService = new TeamService(Database::connect());
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf lokale Dienste übernehmen.', 403);
        }

        try {
            $result = (new ShiftService(Database::connect()))->importLegacy(
                $teamId,
                (int) $user['id'],
                $legacyShifts
            );
        } catch (RuntimeException $exception) {
            JsonResponse::error('SHIFT_IMPORT_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true] + $result);
    }


    // Ordnet vorhandene Demo-Dienste einmalig den aktiven Konten dieses Teams zu.
    if ($method === 'POST' && $path === '/api/v1/team/shifts/assign-legacy') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        if ($teamId < 1) JsonResponse::error('INVALID_TEAM', 'Die Team-ID ist ungültig.', 400);
        $database = Database::connect();
        $teamService = new TeamService($database);
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Demo-Dienste zuordnen.', 403);
        }
        try {
            $result = (new ShiftService($database))->assignLegacyShifts($teamId, (int) $user['id']);
        } catch (RuntimeException $exception) {
            JsonResponse::error('LEGACY_ASSIGNMENT_FAILED', $exception->getMessage(), 422);
        }
        JsonResponse::send(['success' => true] + $result);
    }

    // Das Löschen ist ebenfalls auf Teamleitungen und das eigene Team begrenzt.
    if ($method === 'POST' && $path === '/api/v1/team/shifts/delete') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $teamId = readPositiveInt($input, 'team_id');
        $shiftId = readPositiveInt($input, 'shift_id');
        if ($teamId < 1 || $shiftId < 1) {
            JsonResponse::error('INVALID_SHIFT', 'Team- oder Dienst-ID ist ungültig.', 400);
        }

        $teamService = new TeamService(Database::connect());
        if (!$teamService->hasRole((int) $user['id'], $teamId, 'team_lead')) {
            JsonResponse::error('FORBIDDEN', 'Nur die Teamleitung darf Dienste löschen.', 403);
        }

        $deleted = (new ShiftService(Database::connect()))->delete($teamId, (int) $user['id'], $shiftId);
        if (!$deleted) {
            JsonResponse::error('SHIFT_NOT_FOUND', 'Der Dienst wurde nicht gefunden oder bereits gelöscht.', 404);
        }
        JsonResponse::send(['success' => true]);
    }

    JsonResponse::error('NOT_FOUND', 'Der angeforderte API-Endpunkt wurde nicht gefunden.', 404);
}

try {
    handleApiRequest();
} catch (Throwable $exception) {
    // Interne Details bleiben im Serverlog und werden niemals an den Browser ausgegeben.
    error_log('API-Fehler: ' . $exception->getMessage());
    JsonResponse::error('INTERNAL_ERROR', 'Die Anfrage konnte derzeit nicht verarbeitet werden.', 500);
}
