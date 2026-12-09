<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Services/TeamService.php';

use App\Services\TeamService;

/**
 * Prüft die zentrale Rollenentscheidung mit einer isolierten SQLite-Testdatenbank.
 * So wird sichergestellt, dass inaktive Konten, Mitgliedschaften und Teams
 * trotz vorhandener Rollen-Zeile keinen API-Zugriff erhalten.
 */
function assertAuthorization(bool $expected, bool $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, $message . ': erwartet ' . ($expected ? 'true' : 'false')
            . ', erhalten ' . ($actual ? 'true' : 'false') . PHP_EOL);
        exit(1);
    }
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "PDO_SQLITE ist für die Berechtigungstests erforderlich." . PHP_EOL);
    exit(1);
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, is_active INTEGER NOT NULL)');
$db->exec('CREATE TABLE teams (id INTEGER PRIMARY KEY, is_active INTEGER NOT NULL)');
$db->exec('CREATE TABLE team_memberships (team_id INTEGER NOT NULL, user_id INTEGER NOT NULL, is_active INTEGER NOT NULL)');
$db->exec('CREATE TABLE user_roles (team_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role_key TEXT NOT NULL)');

$db->exec("INSERT INTO users VALUES (1, 1), (2, 0), (3, 1)");
$db->exec("INSERT INTO teams VALUES (10, 1), (20, 0)");
$db->exec("INSERT INTO team_memberships VALUES (10, 1, 1), (10, 2, 1), (10, 3, 0), (20, 1, 1)");
$db->exec("INSERT INTO user_roles VALUES (10, 1, 'employee'), (10, 1, 'team_lead'), (10, 2, 'employee'), (10, 3, 'employee'), (20, 1, 'employee')");

$service = new TeamService($db);

assertAuthorization(true, $service->hasRole(1, 10, 'employee'), 'Aktives Mitglied mit Mitarbeiterrolle');
assertAuthorization(true, $service->hasRole(1, 10, 'team_lead'), 'Aktives Mitglied mit Teamleiterrolle');
assertAuthorization(false, $service->hasRole(1, 10, 'admin'), 'Nicht vorhandene Rolle');
assertAuthorization(false, $service->hasRole(1, 20, 'employee'), 'Inaktives Team');
assertAuthorization(false, $service->hasRole(2, 10, 'employee'), 'Global deaktiviertes Benutzerkonto');
assertAuthorization(false, $service->hasRole(3, 10, 'employee'), 'Deaktivierte Teammitgliedschaft');
assertAuthorization(false, $service->hasRole(1, 999, 'employee'), 'Fremdes bzw. unbekanntes Team');

echo "Berechtigungstests erfolgreich: aktive Rollen, Kontostatus, Teamstatus und Mitgliedschaft." . PHP_EOL;
