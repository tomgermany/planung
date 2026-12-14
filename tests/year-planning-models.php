<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Config/Database.php';

/**
 * Datenbank-Integrationstest der Jahresplanung mit Modellauswahl (Rotation, Block, Pool).
 *
 * Geprüft wird, dass jedes Modell unabhängig vom gespeicherten Teammodell berechnet werden kann,
 * dass die Vorschau schreibfrei bleibt und dass die Übernahme nur zum Teammodell passt.
 */

use App\Services\PoolService;
use App\Services\YearPlanningService;

require_once dirname(__DIR__) . '/src/Services/MonthPlanService.php';
require_once dirname(__DIR__) . '/src/Services/TeamService.php';
require_once dirname(__DIR__) . '/src/Services/PoolService.php';
require_once dirname(__DIR__) . '/src/Services/YearPlanningRules.php';
require_once dirname(__DIR__) . '/src/Services/BlockPlanningRules.php';
require_once dirname(__DIR__) . '/src/Services/BlockRosterGenerator.php';
require_once dirname(__DIR__) . '/src/Services/YearPlanningService.php';

function modelAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Modelltest fehlgeschlagen: ' . $message);
    }
}

function modelExpectFailure(callable $action, string $needle, string $message): void
{
    try {
        $action();
    } catch (RuntimeException $exception) {
        modelAssert(str_contains($exception->getMessage(), $needle), $message . ' – andere Meldung: ' . $exception->getMessage());
        return;
    }
    throw new RuntimeException('Modelltest fehlgeschlagen: erwarteter Fehler blieb aus: ' . $message);
}

$dsn = getenv('PLANUNG_TEST_DSN') ?: '';
if ($dsn === '') {
    fwrite(STDERR, "PLANUNG_TEST_DSN fehlt; Modelltest wird nicht ausgeführt.\n");
    exit(1);
}
$db = new PDO($dsn, getenv('PLANUNG_TEST_DB_USER') ?: '', getenv('PLANUNG_TEST_DB_PASSWORD') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

// Derselbe Modelltest kann gegen MySQL und SQLite laufen. Für SQLite wird
// das eigenständige Schema auf die frische In-Memory-Datenbank angewendet.
if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    $db->exec('PRAGMA foreign_keys = ON');
    $sqliteSchema = file_get_contents(dirname(__DIR__) . '/database/sqlite/schema.sql');
    if (!is_string($sqliteSchema) || trim($sqliteSchema) === '') {
        throw new RuntimeException('Das SQLite-Schema für den Modelltest fehlt.');
    }
    $db->exec($sqliteSchema);
}

// Team 801: Rotation (sechs Schichtkräfte, Teamleitung ist eine davon).
// Team 802: Pool (sechs Mitarbeiter, davon vier in einer Woche abwesend).
// Team 803: noch ohne Modell.
$db->exec("INSERT INTO teams (id, name, schedule_model, is_active)
           VALUES (801, 'Rotation', 'rotation', 1), (802, 'Pool', 'pool', 1), (803, 'Offen', 'pending', 1), (804, 'Offen2', 'pending', 1)");
$userId = 8000;
$teamUsers = [];
foreach ([801, 802, 803, 804] as $teamId) {
    for ($n = 1; $n <= 6; $n++) {
        $userId++;
        $teamUsers[$teamId][] = $userId;
        $db->exec("INSERT INTO users (id, email, password_hash, display_name, is_active)
                   VALUES ($userId, 'u$userId@example.test', 'not-used', 'Person $userId', 1)");
        $db->exec("INSERT INTO team_memberships (team_id, user_id, is_active) VALUES ($teamId, $userId, 1)");
        $db->exec("INSERT INTO user_roles (team_id, user_id, role_key) VALUES ($teamId, $userId, 'employee')");
        $db->exec("INSERT INTO employee_contract_hours (team_id, employee_user_id, effective_month, weekly_hundredths)
                   VALUES ($teamId, $userId, '2027-01', 3900)");
    }
    // Die erste Person jedes Teams ist zugleich Teamleitung und reguläre Schichtkraft.
    $db->exec("INSERT INTO user_roles (team_id, user_id, role_key) VALUES ($teamId, {$teamUsers[$teamId][0]}, 'team_lead')");
}
foreach (array_slice($teamUsers[802], 0, 4) as $absentId) {
    $db->exec("INSERT INTO team_absences (team_id, employee_user_id, start_date, end_date, absence_type, absence_category, absence_status)
               VALUES (802, $absentId, '2027-03-01', '2027-03-07', 'Urlaub', 'urlaub', 'fest')");
}

$planner = new YearPlanningService($db);
$year = 2027;
$shiftCount = static fn(int $teamId): int => (int) $db->query("SELECT COUNT(*) FROM shifts WHERE team_id = $teamId")->fetchColumn();

// Ungültiges Modell wird abgelehnt.
modelExpectFailure(fn() => $planner->preview(801, $year, false, 'current', 'unbekannt'), 'ungültig', 'ungültiges Modell');

// 1. Rotation: benötigt gespeicherte Rotationsplätze.
modelExpectFailure(fn() => $planner->preview(801, $year, false, 'current', 'rotation'), 'Rotationsplätze', 'Rotation ohne Plätze');
$planner->saveSlots(801, $teamUsers[801], $teamUsers[801][0]);
$rotation = $planner->preview(801, $year, false, 'current', 'rotation');
modelAssert($rotation['model'] === 'rotation', 'Rotation liefert das Modell mit');
modelAssert($rotation['shift_count'] === 1095, 'Rotation besetzt jeden Tag mit drei Diensten');
modelAssert(count($rotation['employee_report']) === 6, 'Rotation berichtet sechs Personen');
modelAssert(preg_match('/^[a-f0-9]{64}$/', $rotation['preview_hash']) === 1, 'Rotation liefert Vorschau-Hash');

// 2. Block: nutzt alle sechs aktiven Mitglieder einschließlich Teamleitung, unabhängig vom Teammodell.
$block = $planner->preview(801, $year, false, 'current', 'block');
modelAssert($block['model'] === 'block' && $block['shift_count'] === 1095, 'Block besetzt 1095 Dienste');
modelAssert($block['preview_hash'] !== $rotation['preview_hash'], 'Hashes unterscheiden die Modelle');

// 3. Pool: auch für ein Rotationsteam berechenbar; keine Person zugeordnet.
$poolOnRotationTeam = $planner->preview(801, $year, false, 'current', 'pool');
modelAssert($poolOnRotationTeam['model'] === 'pool' && $poolOnRotationTeam['shift_count'] === 1095, 'Pool-Vorschau für Rotationsteam');
modelAssert($poolOnRotationTeam['shifts'][0]['employee_id'] === null && $poolOnRotationTeam['shifts'][0]['is_open'] === true, 'Pool-Dienste sind offen');
modelAssert($poolOnRotationTeam['conflicts'] === [], 'Voll besetztes Team: keine Poolkonflikte');
modelAssert($shiftCount(801) === 0, 'Vorschauen sind schreibfrei');

// Pool mit Abwesenheiten: Vier von sechs fehlen vom 01. bis 07.03.
$pool = $planner->preview(802, $year, false, 'current', 'pool');
$coverage = array_values(array_filter($pool['conflicts'], static fn(array $c): bool => $c['code'] === 'Pool-Besetzung'));
modelAssert(count($coverage) === 1, 'Genau ein zusammenhängender Besetzungskonflikt');
modelAssert($coverage[0]['date'] === '2027-03-01' && str_contains($coverage[0]['message'], 'nur 2 von 6'), 'Konflikt nennt Zeitraum und Verfügbarkeit');
modelAssert($planner->preview(802, $year, false, 'current', 'pool')['preview_hash'] === $pool['preview_hash'], 'Pool-Vorschau ist deterministisch');
modelAssert(round(array_sum(array_column($pool['employee_report'], 'fair_share_duties')), 0) === 1095.0, 'Fairer Anteil verteilt alle Dienste');

// Teilnehmerauswahl: Block braucht genau sechs, Pool kann mit einer Auswahl rechnen.
modelExpectFailure(
    fn() => $planner->preview(803, $year, false, 'current', 'block', array_slice($teamUsers[803], 0, 5)),
    'genau sechs', 'Block mit fünf Teilnehmern'
);
modelExpectFailure(
    fn() => $planner->preview(803, $year, false, 'current', 'pool', [999999]),
    'nicht teilnehmen', 'Fremde Person in der Auswahl'
);
$poolThree = $planner->preview(804, $year, false, 'current', 'pool', array_slice($teamUsers[804], 0, 3));
modelAssert(count($poolThree['employee_report']) === 3, 'Pool rechnet nur mit den ausgewählten Mitarbeitern');
modelAssert(count($poolThree['conflicts']) >= 1, 'Mit nur drei Personen entstehen Kapazitätskonflikte');

// Übernahme setzt das Teammodell (solange keine Dienste existieren).
modelExpectFailure(
    fn() => $planner->commit(802, $teamUsers[802][0], $year, false, str_repeat('a', 64), 'current', 'pool'),
    'geändert', 'falscher Hash beim Pool'
);
$modelOf = static fn(int $teamId): string => (string) $db->query("SELECT schedule_model FROM teams WHERE id = $teamId")->fetchColumn();
modelAssert($modelOf(804) === 'pending', 'Vor der Übernahme bleibt das Teammodell unverändert');
$poolAll = $planner->preview(804, $year, false, 'current', 'pool');
$planner->commit(804, $teamUsers[804][0], $year, false, $poolAll['preview_hash'], 'current', 'pool');
modelAssert($modelOf(804) === 'pool', 'Pool-Übernahme setzt das Teammodell auf Pool');

$block803 = $planner->preview(803, $year, false, 'current', 'block', $teamUsers[803]);
$planner->commit(803, $teamUsers[803][0], $year, false, $block803['preview_hash'], 'current', 'block', $teamUsers[803]);
modelAssert($modelOf(803) === 'rotation', 'Block-Übernahme setzt das Teammodell auf Rotation/Block');
modelAssert((int) $db->query("SELECT COUNT(*) FROM audit_events WHERE team_id = 803 AND event_type = 'team.schedule_model_updated'")->fetchColumn() === 1, 'Modellwechsel wird protokolliert');
modelAssert($shiftCount(803) === 1095, 'Blockdienste gespeichert');

$committedPool = $planner->commit(802, $teamUsers[802][0], $year, false, $pool['preview_hash'], 'current', 'pool');
modelAssert($committedPool['created'] === 1095 && $committedPool['model'] === 'pool', 'Pool-Übernahme legt 1095 offene Dienste an');
modelAssert((int) $db->query('SELECT COUNT(*) FROM shifts WHERE team_id = 802 AND is_pool_open = 1')->fetchColumn() === 1095, 'Dienste sind offen');
modelExpectFailure(
    fn() => $planner->commit(802, $teamUsers[802][0], $year, false, $pool['preview_hash'], 'current', 'pool'),
    'bereits Dienste', 'zweite Pool-Übernahme überschreibt nichts'
);

$committedRotation = $planner->commit(801, $teamUsers[801][0], $year, false, $rotation['preview_hash'], 'current', 'rotation');
modelAssert($committedRotation['created'] === 1095 && $committedRotation['model'] === 'rotation', 'Rotation wird übernommen');
modelAssert($shiftCount(801) === 1095, 'Rotationsdienste gespeichert');
modelExpectFailure(
    fn() => $planner->commit(801, $teamUsers[801][0], 2028, false, $poolOnRotationTeam['preview_hash'], 'current', 'pool'),
    'gesperrt', 'Modellwechsel bei vorhandenen Diensten ist gesperrt'
);

// Konfliktprüfung gespeicherter Dienste: Rotation nutzt zwei, Block drei freie Tage nach Nachtdienst.
$rotationRules = $planner->operationalConflicts(801, $year, 'current', 'rotation');
$blockRules = $planner->operationalConflicts(801, $year, 'current', 'block');
modelAssert($rotationRules['checked_shifts'] === 1095 && $blockRules['checked_shifts'] === 1095, 'Alle gespeicherten Dienste werden geprüft');
modelAssert(count($blockRules['conflicts']) >= count($rotationRules['conflicts']), 'Blockregel ist mindestens so streng wie die Rotationsregel');
modelExpectFailure(fn() => $planner->operationalConflicts(801, $year, 'current', 'xyz'), 'ungültig', 'ungültiges Modell bei Konfliktprüfung');

echo "Jahresplanung: Rotation, Block und Pool berechnet; Teilnehmerauswahl und Übernahme mit Teammodell-Wechsel geprüft." . PHP_EOL;
