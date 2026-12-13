<?php
declare(strict_types=1);

use App\Config\Database;
use App\Security\SessionManager;

require_once dirname(__DIR__) . '/src/Config/Database.php';
require_once dirname(__DIR__) . '/src/Security/SessionManager.php';

SessionManager::start();

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self'; img-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header_remove('X-Powered-By');

/**
 * Maskiert dynamische Inhalte für die sichere Ausgabe innerhalb von HTML.
 *
 * @param string $value Unvertrauenswürdiger Textwert.
 * @return string HTML-sicherer Text.
 */
function setupEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Gibt die Installationsseite mit Formular oder Statusmeldung aus.
 *
 * @param string $message Verständliche Status- oder Fehlermeldung.
 * @param bool $showForm Ob das einmalige Installationsformular angezeigt werden soll.
 * @param string $csrfToken Sitzungsgebundenes CSRF-Token.
 * @param array<string, string> $values Unkritische Formularwerte zur Wiederanzeige.
 * @param int $status HTTP-Statuscode.
 * @return never
 */
function renderSetupPage(
    string $message,
    bool $showForm,
    string $csrfToken = '',
    array $values = [],
    int $status = 200
): never {
    http_response_code($status);
    $email = setupEscape($values['email'] ?? '');
    $displayName = setupEscape($values['display_name'] ?? '');
    $teamName = setupEscape($values['team_name'] ?? '');
    $safeMessage = setupEscape($message);
    $safeToken = setupEscape($csrfToken);
    ?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Ersteinrichtung – Dienstplanung</title>
<link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<header class="topbar"><strong>Dienstplanung</strong></header>
<main class="page-shell">
<section class="login-panel panel">
<h1>Ersteinrichtung</h1>
<p class="muted"><?= $safeMessage ?></p>
<?php if ($showForm): ?>
<form method="post" action="/setup.php" autocomplete="off">
<input type="hidden" name="csrf_token" value="<?= $safeToken ?>">
<label for="installer-key">Einmaliger Installationsschlüssel</label>
<input id="installer-key" name="installer_key" type="password" minlength="64" maxlength="256" autocomplete="off" required>
<label for="display-name">Name der Teamleitung</label>
<input id="display-name" name="display_name" type="text" maxlength="120" value="<?= $displayName ?>" required>
<label for="email">E-Mail-Adresse</label>
<input id="email" name="email" type="email" maxlength="254" value="<?= $email ?>" required>
<label for="team-name">Teamname</label>
<input id="team-name" name="team_name" type="text" maxlength="120" value="<?= $teamName ?>" required>
<label for="password">Persönliches Passwort (mindestens 14 Zeichen)</label>
<input id="password" name="password" type="password" minlength="14" maxlength="1024" autocomplete="new-password" required>
<label for="password-confirm">Passwort wiederholen</label>
<input id="password-confirm" name="password_confirm" type="password" minlength="14" maxlength="1024" autocomplete="new-password" required>
<button class="button primary full" type="submit">Team und Teamleiterkonto anlegen</button>
</form>
<?php endif; ?>
<?php if (!$showForm): ?><p><a href="/">Zur Anmeldung</a></p><?php endif; ?>
</section>
</main>
</body>
</html>
<?php
    exit;
}

/**
 * Zählt die vorhandenen Benutzer und Teams, um eine bereits begonnene oder
 * abgeschlossene Einrichtung nicht durch einen zweiten Erstinstallationslauf zu ergänzen.
 *
 * @param PDO $database Aktive Datenbankverbindung.
 * @return array{users:int,teams:int} Anzahl vorhandener Konten und Teams.
 */
function getSetupRecordCounts(PDO $database): array
{
    return [
        'users' => (int) $database->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'teams' => (int) $database->query('SELECT COUNT(*) FROM teams')->fetchColumn(),
    ];
}

/**
 * Zählt Unicode-Zeichen, ohne eine zusätzliche PHP-Erweiterung vorauszusetzen.
 *
 * @param string $value Zu prüfender UTF-8-Text.
 * @return int Zeichenanzahl oder -1 bei ungültigem UTF-8.
 */
function setupTextLength(string $value): int
{
    $matched = preg_match_all('/./us', $value, $matches);
    return $matched === false ? -1 : $matched;
}

/**
 * Prüft, ob die Ersteinrichtung ausschließlich über eine verschlüsselte Verbindung erfolgt.
 *
 * @return bool True bei erkannter HTTPS-Verbindung.
 */
function setupIsHttps(): bool
{
    return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
}

if (!setupIsHttps()) {
    renderSetupPage('Die Ersteinrichtung ist ausschließlich über HTTPS verfügbar.', false, '', [], 400);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    renderSetupPage('Diese HTTP-Methode wird nicht unterstützt.', false, '', [], 405);
}

$configFile = dirname(__DIR__) . '/config.local.php';
if (!is_file($configFile)) {
    renderSetupPage('Die lokale Konfigurationsdatei config.local.php wurde außerhalb von public/ nicht gefunden.', false, '', [], 503);
}

try {
    $localConfig = require $configFile;
    if (!is_array($localConfig)) {
        renderSetupPage('Die lokale Konfigurationsdatei hat ein ungültiges Format.', false, '', [], 503);
    }

    $database = Database::connect();
    $counts = getSetupRecordCounts($database);
} catch (Throwable $exception) {
    error_log('Ersteinrichtung: Datenbank oder Konfiguration nicht verfügbar: ' . $exception->getMessage());
    renderSetupPage('Die Datenbank ist nicht erreichbar oder das Datenbankschema fehlt. Bitte Konfiguration und Tabellen prüfen.', false, '', [], 503);
}

if ($counts['users'] > 0) {
    renderSetupPage('Die Ersteinrichtung ist bereits abgeschlossen. Sobald ein Benutzerkonto existiert, wird dieser Installationsweg gesperrt.', false);
}

if ($counts['teams'] > 0) {
    renderSetupPage('In der Datenbank existieren bereits Teams, aber noch keine Benutzerkonten. Die automatische Ersteinrichtung wurde vorsorglich gesperrt. Bitte die Datenbank prüfen.', false, '', [], 409);
}

$installerKey = $localConfig['installer_key'] ?? null;
if (!is_string($installerKey) || strlen($installerKey) < 64 || strlen($installerKey) > 256) {
    renderSetupPage('Der Installationsschlüssel fehlt oder ist zu kurz. Hinterlege in config.local.php einen zufälligen Schlüssel mit mindestens 64 Zeichen und rufe diese Seite erneut auf.', false, '', [], 503);
}

if (!defined('PASSWORD_ARGON2ID')) {
    renderSetupPage('Diese PHP-Installation unterstützt Argon2id nicht. Aus Sicherheitsgründen wird kein alternatives Passwortverfahren verwendet.', false, '', [], 503);
}

if (!isset($_SESSION['setup_csrf']) || !is_string($_SESSION['setup_csrf'])) {
    $_SESSION['setup_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['setup_csrf'];

if ($method === 'GET') {
    renderSetupPage(
        'Lege hier einmalig das erste Team und das dazugehörige Teamleiterkonto an. Dafür wird der Installationsschlüssel aus der lokalen Serverkonfiguration benötigt.',
        true,
        $csrfToken
    );
}

$providedCsrf = $_POST['csrf_token'] ?? '';
if (!is_string($providedCsrf) || !hash_equals($csrfToken, $providedCsrf)) {
    renderSetupPage('Die Sitzung ist abgelaufen oder die Formularprüfung fehlgeschlagen. Bitte die Seite neu laden.', true, $csrfToken, [], 403);
}

$providedKey = $_POST['installer_key'] ?? '';
if (!is_string($providedKey) || strlen($providedKey) < 64 || strlen($providedKey) > 256
    || !hash_equals($installerKey, $providedKey)) {
    renderSetupPage('Der Installationsschlüssel ist nicht korrekt.', true, $csrfToken, [
        'email' => is_string($_POST['email'] ?? null) ? $_POST['email'] : '',
        'display_name' => is_string($_POST['display_name'] ?? null) ? $_POST['display_name'] : '',
        'team_name' => is_string($_POST['team_name'] ?? null) ? $_POST['team_name'] : '',
    ], 403);
}

$displayName = trim(is_string($_POST['display_name'] ?? null) ? $_POST['display_name'] : '');
$email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
$teamName = trim(is_string($_POST['team_name'] ?? null) ? $_POST['team_name'] : '');
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
$passwordConfirm = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
    || setupTextLength($displayName) < 1 || setupTextLength($displayName) > 120
    || setupTextLength($teamName) < 1 || setupTextLength($teamName) > 120
    || strlen($password) < 14 || strlen($password) > 1024
    || !hash_equals($password, $passwordConfirm)) {
    renderSetupPage('Bitte prüfe E-Mail-Adresse, Namen und Teamnamen. Das Passwort muss mindestens 14 Zeichen lang sein und beide Eingaben müssen übereinstimmen.', true, $csrfToken, [
        'email' => $email,
        'display_name' => $displayName,
        'team_name' => $teamName,
    ], 422);
}

$lockName = 'planung_setup_' . substr(hash('sha256', (string) ($localConfig['database']['name'] ?? '')), 0, 32);
$databaseDriver = $database->getAttribute(PDO::ATTR_DRIVER_NAME);
$lockAcquired = false;
$sqliteTransactionStarted = false;

try {
    if ($databaseDriver === 'mysql') {
        // MySQL/MariaDB verwenden einen Advisory Lock für parallele Erstinstallationen.
        $lockStatement = $database->prepare('SELECT GET_LOCK(:lock_name, 10)');
        $lockStatement->execute(['lock_name' => $lockName]);
        $lockAcquired = (string) $lockStatement->fetchColumn() === '1';

        if (!$lockAcquired) {
            renderSetupPage('Die Datenbank ist gerade durch einen anderen Installationsversuch gesperrt. Bitte kurz warten und erneut versuchen.', true, $csrfToken, [
                'email' => $email,
                'display_name' => $displayName,
                'team_name' => $teamName,
            ], 409);
        }
    } elseif ($databaseDriver === 'sqlite') {
        // BEGIN IMMEDIATE reserviert den SQLite-Schreibzugriff vor der erneuten Statusprüfung.
        // Der konfigurierte busy_timeout lässt kurz auf einen parallelen Schreibvorgang warten.
        Database::beginTransaction($database);
        $sqliteTransactionStarted = true;
    } else {
        throw new RuntimeException('Der Datenbanktreiber unterstützt keine sichere Installationssperre.');
    }

    // Erst nach Erwerb der treiberspezifischen Sperre den Installationsstatus erneut prüfen.
    $counts = getSetupRecordCounts($database);
    if ($counts['users'] > 0 || $counts['teams'] > 0) {
        renderSetupPage('Die Datenbank wurde zwischenzeitlich eingerichtet oder verändert. Der Installationsvorgang wird deshalb nicht fortgesetzt.', false, '', [], 409);
    }

    $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
    if (!is_string($passwordHash)) {
        throw new RuntimeException('Das Passwort konnte nicht sicher gehasht werden.');
    }

    // SQLite hat die BEGIN-IMMEDIATE-Transaktion bereits vor der Statusprüfung gestartet.
    // Bei MySQL beginnt hier die eigentliche Transaktion nach Erwerb des Advisory Locks.
    if (!$sqliteTransactionStarted) {
        Database::beginTransaction($database);
    }

    try {
        $teamStatement = $database->prepare('INSERT INTO teams (name) VALUES (:name)');
        $teamStatement->execute(['name' => $teamName]);
        $teamId = (int) $database->lastInsertId();

        $userStatement = $database->prepare(
            'INSERT INTO users (email, password_hash, display_name)
             VALUES (:email, :password_hash, :display_name)'
        );
        $userStatement->execute([
            'email' => $email,
            'password_hash' => $passwordHash,
            'display_name' => $displayName,
        ]);
        $userId = (int) $database->lastInsertId();

        $membership = $database->prepare(
            'INSERT INTO team_memberships (team_id, user_id) VALUES (:team_id, :user_id)'
        );
        $membership->execute(['team_id' => $teamId, 'user_id' => $userId]);

        $role = $database->prepare(
            'INSERT INTO user_roles (user_id, team_id, role_key)
             VALUES (:user_id, :team_id, :role_key)'
        );
        foreach (['employee', 'team_lead'] as $roleKey) {
            $role->execute(['user_id' => $userId, 'team_id' => $teamId, 'role_key' => $roleKey]);
        }

        $audit = $database->prepare(
            "INSERT INTO audit_events (team_id, actor_user_id, event_type, object_type, object_id)
             VALUES (:team_id, :actor_id, 'system.initial_setup', 'team', :object_id)"
        );
        $audit->execute([
            'team_id' => $teamId,
            'actor_id' => $userId,
            'object_id' => (string) $teamId,
        ]);

        Database::commit($database);
    } catch (Throwable $exception) {
        if (Database::inTransaction($database)) {
            Database::rollBack($database);
        }
        throw $exception;
    }

    // Die einmalige Einrichtung ist ab jetzt durch den vorhandenen Benutzer dauerhaft gesperrt.
    session_regenerate_id(true);
    unset($_SESSION['setup_csrf']);
    renderSetupPage('Das erste Team und das Teamleiterkonto wurden erfolgreich angelegt. Die Ersteinrichtung ist jetzt gesperrt. Entferne anschließend den Eintrag installer_key aus config.local.php und melde dich über die Startseite an.', false);
} catch (Throwable $exception) {
    error_log('Ersteinrichtung fehlgeschlagen: ' . $exception->getMessage());
    renderSetupPage('Die Ersteinrichtung konnte nicht abgeschlossen werden. Es wurden keine Zugangsdaten ausgegeben. Bitte Serverprotokoll und Datenbankstatus prüfen.', true, $csrfToken, [
        'email' => $email,
        'display_name' => $displayName,
        'team_name' => $teamName,
    ], 500);
} finally {
    if ($lockAcquired && $databaseDriver === 'mysql') {
        try {
            $releaseStatement = $database->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $releaseStatement->execute(['lock_name' => $lockName]);
        } catch (Throwable $exception) {
            error_log('Ersteinrichtung: MySQL-Advisory-Lock konnte nicht explizit freigegeben werden: ' . $exception->getMessage());
        }
    }
}
