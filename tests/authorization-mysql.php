<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Config/Database.php';

/**
 * Datenbank-Integrationstests für teamübergreifende Objektzugriffe (MySQL/MariaDB und SQLite).
 *
 * Die Tests verwenden das vollständige Projektschema und eine eigene,
 * ausschließlich für CI bestimmte Datenbank. Sie prüfen echte Service-
 * Operationen statt nur die SQL-Syntax oder eine SQLite-Ersatzabfrage.
 */

use App\Services\AbsenceService;
use App\Services\FreeRequestService;
use App\Services\PoolService;
use App\Services\ShiftSwapService;
use App\Services\TeamService;

require_once dirname(__DIR__) . '/src/Services/TeamService.php';
require_once dirname(__DIR__) . '/src/Services/FreeRequestService.php';
require_once dirname(__DIR__) . '/src/Services/ShiftSwapService.php';
require_once dirname(__DIR__) . '/src/Services/AbsenceService.php';
require_once dirname(__DIR__) . '/src/Services/PoolService.php';

function integrationAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Integrationstest fehlgeschlagen: ' . $message);
    }
}

/** Erwartet eine Exception; ein erfolgreicher Fremdzugriff lässt den Test scheitern. */
function integrationExpectFailure(callable $action, string $message): void
{
    try {
        $action();
    } catch (Throwable) {
        return;
    }
    throw new RuntimeException('Unberechtigter Zugriff wurde nicht abgewiesen: ' . $message);
}

$dsn = getenv('PLANUNG_TEST_DSN') ?: '';
$user = getenv('PLANUNG_TEST_DB_USER') ?: '';
$password = getenv('PLANUNG_TEST_DB_PASSWORD') ?: '';
if ($dsn === '') {
    fwrite(STDERR, "PLANUNG_TEST_DSN fehlt; MySQL-Integrationstests werden nicht ausgeführt.\n");
    exit(1);
}

$db = new PDO($dsn, $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

// Der gleiche Service-Test kann zusätzlich gegen eine frische SQLite-Datenbank laufen.
if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    $db->exec('PRAGMA foreign_keys = ON');
    $sqliteSchema = file_get_contents(dirname(__DIR__) . '/database/sqlite/schema.sql');
    if (!is_string($sqliteSchema) || trim($sqliteSchema) === '') {
        throw new RuntimeException('Das SQLite-Schema für die Integrationstests fehlt.');
    }
    $db->exec($sqliteSchema);
}

// Die CI-Datenbank wird pro Workflow-Lauf neu angelegt und ist daher leer.
$db->exec("INSERT INTO teams (id, name, schedule_model, is_active)
           VALUES (101, 'Team Eins', 'rotation', 1), (202, 'Team Zwei', 'pool', 1)");
$db->exec("INSERT INTO users (id, email, password_hash, display_name, is_active)
           VALUES
             (1, 'leitung1@example.test', 'not-used', 'Leitung Eins', 1),
             (2, 'mitarbeiter1@example.test', 'not-used', 'Mitarbeiter Eins', 1),
             (3, 'leitung2@example.test', 'not-used', 'Leitung Zwei', 1),
             (4, 'mitarbeiter2@example.test', 'not-used', 'Mitarbeiter Zwei', 1),
             (5, 'mitarbeiter3@example.test', 'not-used', 'Mitarbeiter Drei', 1)");
$db->exec("INSERT INTO team_memberships (team_id, user_id, is_active) VALUES
             (101, 1, 1), (101, 2, 1),
             (202, 3, 1), (202, 4, 1), (202, 5, 1)");
$db->exec("INSERT INTO user_roles (team_id, user_id, role_key) VALUES
             (101, 1, 'team_lead'), (101, 2, 'employee'),
             (202, 3, 'team_lead'), (202, 4, 'employee'), (202, 5, 'employee')");

// Vier Dienste: ein Frei-Antrag, zwei Tauschdienste und ein offener Pooldienst.
$db->exec("INSERT INTO shifts
    (id, team_id, employee_id, employee_user_id, is_pool_open, date_value,
     start_time, end_time, type_code, type_name)
    VALUES
      (1001, 202, 'user-4', 4, 0, '2027-01-11', '06:00:00', '14:00:00', 'FD', 'Frühdienst'),
      (1002, 202, 'user-4', 4, 0, '2027-01-12', '06:00:00', '14:00:00', 'FD', 'Frühdienst'),
      (1003, 202, 'user-5', 5, 0, '2027-01-13', '06:00:00', '14:00:00', 'FD', 'Frühdienst'),
      (1004, 202, 'pool', NULL, 1, '2027-01-14', '06:00:00', '14:00:00', 'FD', 'Frühdienst'),
      (1005, 202, 'user-3', 3, 0, '2027-01-15', '06:00:00', '14:00:00', 'FD', 'Frühdienst')");

$team = new TeamService($db);
$free = new FreeRequestService($db);
$swaps = new ShiftSwapService($db);
$absences = new AbsenceService($db);
$pool = new PoolService($db);

// Rollen sind an die konkrete Teammitgliedschaft gebunden.
integrationAssert($team->hasRole(1, 101, 'team_lead'), 'Teamleitung im eigenen Team wird erkannt');
integrationAssert(!$team->hasRole(1, 202, 'team_lead'), 'Teamleitung erhält keine Rolle im fremden Team');

// Frei-Anträge: ein Dienst aus Team Zwei darf nicht über Team Eins angefragt werden.
integrationExpectFailure(
    fn() => $free->create(101, 4, 1001),
    'Frei-Antrag auf fremden Teamdienst'
);
$freeRequest = $free->create(202, 4, 1001);
integrationExpectFailure(
    fn() => $free->create(202, 3, 1005),
    'Frei-Antrag durch Teamleitung ohne Beschäftigtenrolle'
);
integrationExpectFailure(
    fn() => $free->decide(101, 1, (int) $freeRequest['id'], 'abgelehnt'),
    'Team Eins darf keinen Frei-Antrag aus Team Zwei entscheiden'
);
integrationAssert(
    count($free->listOpenForTeam(101)) === 0,
    'Fremder Frei-Antrag erscheint nicht in der Liste von Team Eins'
);

// Tauschangebote: Erstellen, Antworten und Umsetzen sind auf das Ursprungsteam begrenzt.
integrationExpectFailure(
    fn() => $swaps->create(101, 4, 1002, 1003),
    'Tauschangebot mit Diensten aus fremdem Team'
);
$swap = $swaps->create(202, 4, 1002, 1003);
integrationExpectFailure(
    fn() => $swaps->create(202, 3, 1005, 1002),
    'Tauschangebot durch Teamleitung ohne Beschäftigtenrolle'
);
$swapId = (int) $swap['id'];
integrationExpectFailure(
    fn() => $swaps->respond(101, 1, $swapId, 'angenommen'),
    'Antwort auf fremdes Tauschangebot'
);
$db->prepare("UPDATE shift_swap_offers SET status = 'angenommen' WHERE id = :id AND team_id = 202")
   ->execute(['id' => $swapId]);
integrationExpectFailure(
    fn() => $swaps->apply(101, 1, $swapId),
    'Umsetzung eines fremden Tauschangebots'
);
integrationAssert(
    count($swaps->listForTeamLead(101)) === 0,
    'Fremdes Tauschangebot erscheint nicht in Teamleitungsansicht'
);

// Abwesenheiten: Mitarbeiter aus einem anderen Team kann nicht als Ziel gewählt werden.
$absenceInput = [
    'employee_id' => 4,
    'start_date' => '2027-02-01',
    'end_date' => '2027-02-03',
    'absence_type' => 'Urlaub',
    'absence_category' => 'urlaub',
    'absence_status' => 'fest',
    'internal_note' => '',
];
integrationExpectFailure(
    fn() => $absences->create(101, 1, $absenceInput),
    'Abwesenheit für Mitglied eines fremden Teams'
);
$absenceId = $absences->create(202, 3, $absenceInput);
integrationAssert(
    $absences->delete(101, 1, $absenceId) === false,
    'Team Eins kann Abwesenheit aus Team Zwei nicht löschen'
);
integrationExpectFailure(
    fn() => $absences->update(101, 1, $absenceId, array_merge($absenceInput, ['employee_id' => 2])),
    'Team Eins kann Abwesenheit aus Team Zwei nicht ändern'
);
integrationAssert(
    count($absences->listForMonth(101, '2027-02')) === 0,
    'Abwesenheit aus Team Zwei erscheint nicht im Kalender von Team Eins'
);

// Pooldienste: weder Selbstübernahme noch Teamleitungszuweisung darf Teamgrenzen überschreiten.
integrationExpectFailure(
    fn() => $pool->claimShift(101, 2, 1004),
    'Selbstübernahme eines Pooldienstes aus fremdem Team'
);
integrationExpectFailure(
    fn() => $pool->assignOpenShift(101, 1, 1004, 2),
    'Teamleitungszuweisung eines Pooldienstes aus fremdem Team'
);
// Eine Teamleitung ohne zusätzliche Beschäftigtenrolle darf keinen Pooldienst selbst übernehmen.
integrationExpectFailure(
    fn() => $pool->claimShift(202, 3, 1004),
    'Pool-Selbstübernahme ohne Beschäftigtenrolle'
);
$claimed = $pool->claimShift(202, 4, 1004);
integrationAssert($claimed['is_pool_open'] === false, 'Aktives Beschäftigtenmitglied kann Pooldienst übernehmen');
integrationExpectFailure(
    fn() => $pool->releaseAssignedShift(101, 1, 1004),
    'Freigabe eines zugeordneten Pooldienstes aus fremdem Team'
);

echo "MySQL-Integrationstests erfolgreich: Teamrollen, Frei-Anträge, Tausche, Abwesenheiten und Pooldienste.\n";
