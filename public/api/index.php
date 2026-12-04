<?php
declare(strict_types=1);

use App\Config\Database;
use App\Http\JsonResponse;
use App\Security\CsrfProtection;
use App\Security\SessionManager;
use App\Services\AuthService;
use App\Services\TeamService;

require_once dirname(__DIR__, 2) . '/src/Http/JsonResponse.php';
require_once dirname(__DIR__, 2) . '/src/Config/Database.php';
require_once dirname(__DIR__, 2) . '/src/Security/SessionManager.php';
require_once dirname(__DIR__, 2) . '/src/Security/CsrfProtection.php';
require_once dirname(__DIR__, 2) . '/src/Services/AuthService.php';
require_once dirname(__DIR__, 2) . '/src/Services/TeamService.php';

SessionManager::start();

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

/**
 * Liest den JSON-Anfragekörper und liefert nur ein Objekt als Eingabe zurück.
 *
 * @return array<string, mixed> Dekodierte JSON-Eingaben.
 */
function readJsonBody(): array
{
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || $rawBody === '') {
        return [];
    }

    $decoded = json_decode($rawBody, true);
    if (!is_array($decoded)) {
        JsonResponse::error('INVALID_JSON', 'Die Anfrage enthält kein gültiges JSON-Objekt.', 400);
    }

    return $decoded;
}

/**
 * Prüft, ob eine gültige Benutzeridentität in der Sitzung hinterlegt ist.
 *
 * @return array<string, mixed> Angemeldete Benutzerinformationen.
 */
function requireAuthenticatedUser(): array
{
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user) || !isset($user['id'])) {
        JsonResponse::error('AUTH_REQUIRED', 'Bitte melden Sie sich erneut an.', 401);
    }

    return $user;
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

    if ($method === 'GET' && $path === '/api/v1/auth/csrf') {
        JsonResponse::send(['success' => true, 'csrf_token' => CsrfProtection::getToken()]);
    }

    if ($method === 'POST') {
        CsrfProtection::verifyRequest();
    }

    if ($method === 'POST' && $path === '/api/v1/auth/login') {
        $input = readJsonBody();
        $email = isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '';
        $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';

        if ($email === '' || $password === '' || strlen($email) > 254 || strlen($password) > 1024) {
            JsonResponse::error('LOGIN_FAILED', 'E-Mail-Adresse oder Passwort ist nicht korrekt.', 401);
        }

        $auth = new AuthService(Database::connect());
        $user = $auth->authenticate($email, $password);

        if ($user === null) {
            JsonResponse::error('LOGIN_FAILED', 'E-Mail-Adresse oder Passwort ist nicht korrekt.', 401);
        }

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
        $user = requireAuthenticatedUser();
        JsonResponse::send(['success' => true, 'user' => $user]);
    }

    if ($method === 'POST' && $path === '/api/v1/auth/logout') {
        requireAuthenticatedUser();
        SessionManager::destroy();
        JsonResponse::send(['success' => true]);
    }


    if ($method === 'POST' && $path === '/api/v1/auth/update-profile') {
        $user = requireAuthenticatedUser();
        $input = readJsonBody();
        $currentPassword = isset($input['current_password']) && is_string($input['current_password'])
            ? $input['current_password'] : '';
        $email = isset($input['email']) && is_string($input['email']) ? $input['email'] : '';
        $displayName = isset($input['display_name']) && is_string($input['display_name'])
            ? $input['display_name'] : '';
        $newPassword = isset($input['new_password']) && is_string($input['new_password'])
            ? $input['new_password'] : null;

        $auth = new AuthService(Database::connect());
        try {
            $profile = $auth->updateProfile(
                (int) $user['id'],
                $currentPassword,
                $email,
                $displayName,
                $newPassword
            );
        } catch (RuntimeException $exception) {
            JsonResponse::error('PROFILE_UPDATE_FAILED', $exception->getMessage(), 422);
        }

        // Die Sitzung erhält die neuen Kontodaten; ein Passwortwechsel erneuert zusätzlich die Sitzungskennung.
        $_SESSION['user']['email'] = $profile['email'];
        $_SESSION['user']['display_name'] = $profile['display_name'];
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

        $auth = new AuthService(Database::connect());
        try {
            $changed = $auth->changePassword((int) $user['id'], $currentPassword, $newPassword);
        } catch (RuntimeException $exception) {
            JsonResponse::error('PASSWORD_POLICY', $exception->getMessage(), 422);
        }

        if (!$changed) {
            JsonResponse::error('PASSWORD_INVALID', 'Das bisherige Passwort ist nicht korrekt.', 400);
        }

        SessionManager::regenerate();
        $csrfToken = CsrfProtection::rotateToken();
        JsonResponse::send(['success' => true, 'csrf_token' => $csrfToken]);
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
        $teamId = isset($input['team_id']) && is_numeric($input['team_id']) ? (int) $input['team_id'] : 0;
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

    JsonResponse::error('NOT_FOUND', 'Der angeforderte API-Endpunkt wurde nicht gefunden.', 404);
}

try {
    handleApiRequest();
} catch (Throwable $exception) {
    // Interne Details bleiben im Serverlog und werden niemals an den Browser ausgegeben.
    error_log('API-Fehler: ' . $exception->getMessage());
    JsonResponse::error('INTERNAL_ERROR', 'Die Anfrage konnte derzeit nicht verarbeitet werden.', 500);
}
