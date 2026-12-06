<?php
declare(strict_types=1);

use App\Config\Database;

require_once dirname(__DIR__) . '/src/Config/Database.php';

/**
 * Legt das erste Team und das erste Teamleiterkonto ausschließlich per CLI an.
 *
 * Das Skript ist absichtlich nicht über HTTP erreichbar. Es akzeptiert Zugangsdaten
 * nur aus temporären Umgebungsvariablen und verweigert die Ausführung, sobald
 * bereits ein Benutzerkonto existiert. Das Passwort wird mit Argon2id gehasht.
 *
 * Aufruf nach dem Einrichten der Datenbank:
 * APP_BOOTSTRAP_EMAIL=... APP_BOOTSTRAP_NAME=... APP_BOOTSTRAP_PASSWORD=... \
 * APP_BOOTSTRAP_TEAM=... php bin/create-first-team.php
 *
 * @return int Prozess-Exitcode: 0 bei Erfolg, 1 bei einem Fehler.
 */
function createFirstTeam(): int
{
    $email = trim((string) getenv('APP_BOOTSTRAP_EMAIL'));
    $displayName = trim((string) getenv('APP_BOOTSTRAP_NAME'));
    $password = (string) getenv('APP_BOOTSTRAP_PASSWORD');
    $teamName = trim((string) getenv('APP_BOOTSTRAP_TEAM'));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $displayName === ''
        || $teamName === '' || strlen($password) < 14) {
        fwrite(STDERR, "Bitte gültige Bootstrap-Variablen setzen; das Passwort muss mindestens 14 Zeichen haben.\n");
        return 1;
    }

    if (!defined('PASSWORD_ARGON2ID')) {
        fwrite(STDERR, "Diese PHP-Installation unterstützt Argon2id nicht. Es wird kein unsicherer Fallback verwendet.\n");
        return 1;
    }

    $database = Database::connect();
    $existingUsers = (int) $database->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($existingUsers !== 0) {
        fwrite(STDERR, "Bootstrap abgebrochen: Es existiert bereits mindestens ein Benutzerkonto.\n");
        return 1;
    }

    $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
    if (!is_string($passwordHash)) {
        fwrite(STDERR, "Das Passwort konnte nicht sicher gehasht werden.\n");
        return 1;
    }

    $database->beginTransaction();

    try {
        $teamStatement = $database->prepare('INSERT INTO teams (name) VALUES (:name)');
        $teamStatement->execute(['name' => $teamName]);
        $teamId = (int) $database->lastInsertId();

        $userStatement = $database->prepare(
            'INSERT INTO users (email, password_hash, display_name)
             VALUES (:email, :password_hash, :display_name)'
        );
        $userStatement->execute([
            'email' => strtolower($email),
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

        $database->commit();
        fwrite(STDOUT, "Erstes Teamleiterkonto wurde angelegt. Zugangsdaten jetzt aus der Shell-Umgebung entfernen.\n");
        return 0;
    } catch (Throwable $exception) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        error_log('Bootstrap fehlgeschlagen: ' . $exception->getMessage());
        fwrite(STDERR, "Bootstrap fehlgeschlagen; Details stehen im Serverlog.\n");
        return 1;
    }
}

exit(createFirstTeam());
