<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Config/Database.php';

/**
 * Echte Parallelzugriffstests für die letzte aktive Teamleitung.
 *
 * Prozess A hält die Teamzeile gesperrt. Prozess B startet währenddessen
 * eine Deaktivierung bzw. Entfernung. Erst nach Prozess A's Änderung wird
 * die Sperre freigegeben. Prozess B muss danach den neuen Datenbankzustand
 * sehen und die zweite Entfernung der Teamleitung ablehnen.
 *
 * Aufruf in CI nach dem Schemaimport und den übrigen MySQL-Integrationstests:
 * php tests/concurrency-team-membership.php
 */

use App\Services\TeamService;

require_once dirname(__DIR__) . '/src/Services/TeamService.php';

function concurrencyAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Parallelzugriffstest fehlgeschlagen: ' . $message);
    }
}

function concurrencyDatabase(): PDO
{
    $dsn = getenv('PLANUNG_TEST_DSN') ?: '';
    if ($dsn === '') {
        throw new RuntimeException('PLANUNG_TEST_DSN fehlt.');
    }

    return new PDO($dsn, getenv('PLANUNG_TEST_DB_USER') ?: '',
        getenv('PLANUNG_TEST_DB_PASSWORD') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
}

// Der zweite PHP-Prozess führt genau eine Serviceaktion aus und signalisiert,
// ob sie wegen der letzten aktiven Teamleitung korrekt abgewiesen wurde.
if (($argv[1] ?? '') === 'worker') {
    $action = $argv[2] ?? '';
    $teamId = (int) ($argv[3] ?? 0);
    $actorId = (int) ($argv[4] ?? 0);
    $targetId = (int) ($argv[5] ?? 0);
    $readyFile = $argv[6] ?? '';

    try {
        // Erst nach erfolgreichem Verbindungsaufbau signalisieren, damit der
        // Elternprozess nicht auf einen noch nicht gestarteten Worker wartet.
        $workerDatabase = concurrencyDatabase();
        file_put_contents($readyFile, 'connected');
        $service = new TeamService($workerDatabase);
        if ($action === 'deactivate') {
            $service->setMemberActive($teamId, $actorId, $targetId, false);
        } elseif ($action === 'delete') {
            $service->deleteMember($teamId, $actorId, $targetId);
        } else {
            throw new RuntimeException('Unbekannte Testaktion.');
        }
        echo "ALLOWED\n";
        exit(0);
    } catch (RuntimeException $exception) {
        echo "BLOCKED: " . $exception->getMessage() . "\n";
        exit(0);
    } catch (Throwable $exception) {
        fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
        exit(2);
    }
}

$db = concurrencyDatabase();

// Eigenständige Testteams mit jeweils zwei Teamleitungen und einem Mitarbeiter
// als aufrufendem Akteur. Die IDs kollidieren nicht mit authorization-mysql.php.
$db->exec("INSERT INTO teams (id, name, schedule_model, is_active)
           VALUES (301, 'Paralleltest Deaktivierung', 'rotation', 1),
                  (302, 'Paralleltest Entfernung', 'rotation', 1)");
$db->exec("INSERT INTO users (id, email, password_hash, display_name, is_active)
           VALUES
             (3101, 'parallel-lead-a@example.test', 'not-used', 'Leitung A', 1),
             (3102, 'parallel-lead-b@example.test', 'not-used', 'Leitung B', 1),
             (3103, 'parallel-actor-a@example.test', 'not-used', 'Akteur A', 1),
             (3201, 'parallel-delete-a@example.test', 'not-used', 'Leitung C', 1),
             (3202, 'parallel-delete-b@example.test', 'not-used', 'Leitung D', 1),
             (3203, 'parallel-actor-b@example.test', 'not-used', 'Akteur B', 1)");
$db->exec("INSERT INTO team_memberships (team_id, user_id, is_active) VALUES
             (301, 3101, 1), (301, 3102, 1), (301, 3103, 1),
             (302, 3201, 1), (302, 3202, 1), (302, 3203, 1)");
$db->exec("INSERT INTO user_roles (team_id, user_id, role_key) VALUES
             (301, 3101, 'team_lead'), (301, 3102, 'team_lead'), (301, 3103, 'employee'),
             (302, 3201, 'team_lead'), (302, 3202, 'team_lead'), (302, 3203, 'employee')");

/**
 * Startet den zweiten Prozess, während die aufrufende Verbindung die Teamzeile
 * exklusiv sperrt. Anschließend wird die erste Teamleitung entfernt und die
 * Transaktion freigegeben. Der zweite Prozess muss daraufhin blockiert werden.
 */
function runSerializedRace(
    PDO $db,
    string $action,
    int $teamId,
    int $actorId,
    int $firstLeadId,
    int $secondLeadId
): void {
    $readyFile = tempnam(sys_get_temp_dir(), 'planung-lock-');
    if ($readyFile === false) {
        throw new RuntimeException('Temporäre Synchronisationsdatei konnte nicht erstellt werden.');
    }
    unlink($readyFile);

    $command = [
        PHP_BINARY,
        __FILE__,
        'worker',
        $action,
        (string) $teamId,
        (string) $actorId,
        (string) $secondLeadId,
        $readyFile,
    ];
    $pipes = [];
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, dirname(__DIR__));

    if (!is_resource($process)) {
        @unlink($readyFile);
        throw new RuntimeException('Zweiter Testprozess konnte nicht gestartet werden.');
    }

    try {
        // Sperre wird vor dem Start des zweiten Prozesses gehalten.
        $db->beginTransaction();
        $lock = $db->prepare('SELECT id FROM teams WHERE id = :team_id FOR UPDATE');
        $lock->execute(['team_id' => $teamId]);
        concurrencyAssert($lock->fetchColumn() !== false, 'Testteam muss existieren.');

        $deadline = microtime(true) + 10;
        while (!is_file($readyFile) && microtime(true) < $deadline) {
            usleep(10000);
        }
        concurrencyAssert(is_file($readyFile), 'Zweiter Prozess hat sich nicht rechtzeitig gestartet.');

        // Nicht nur eine feste Wartezeit annehmen: Über performance_schema wird
        // geprüft, dass die zweite Verbindung tatsächlich auf eine InnoDB-Sperre
        // wartet. So testen wir den echten Parallelzugriff statt nur die Reihenfolge.
        $waitDeadline = microtime(true) + 10;
        $lockWaitDetected = false;
        do {
            $waitingLocks = (int) $db->query(
                'SELECT COUNT(*) FROM performance_schema.data_lock_waits'
            )->fetchColumn();
            if ($waitingLocks > 0) {
                $lockWaitDetected = true;
                break;
            }
            usleep(20000);
        } while (microtime(true) < $waitDeadline);
        concurrencyAssert(
            $lockWaitDetected,
            'Zweiter Prozess muss nachweislich auf die gesperrte Teamzeile warten.'
        );

        if ($action === 'deactivate') {
            $firstChange = $db->prepare(
                'UPDATE team_memberships SET is_active = 0 WHERE team_id = :team_id AND user_id = :user_id'
            );
            $firstChange->execute(['team_id' => $teamId, 'user_id' => $firstLeadId]);
        } else {
            $firstChange = $db->prepare(
                'DELETE FROM team_memberships WHERE team_id = :team_id AND user_id = :user_id'
            );
            $firstChange->execute(['team_id' => $teamId, 'user_id' => $firstLeadId]);
        }
        concurrencyAssert($firstChange->rowCount() === 1, 'Erste parallele Änderung muss genau ein Mitglied betreffen.');
        $db->commit();

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $process = null;

        concurrencyAssert($exitCode === 0, 'Worker muss regulär enden: ' . $stderr);
        concurrencyAssert(
            str_contains(trim((string) $stdout), 'letzte aktive Teamleitung'),
            'Zweiter Vorgang muss die nun letzte Teamleitung schützen; Ausgabe: ' . trim((string) $stdout)
        );
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if (is_resource($process)) {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) fclose($pipe);
            }
            proc_terminate($process);
            proc_close($process);
        }
        @unlink($readyFile);
    }
}

runSerializedRace($db, 'deactivate', 301, 3103, 3102, 3101);
runSerializedRace($db, 'delete', 302, 3203, 3202, 3201);

echo "Parallelzugriffstests erfolgreich: gleichzeitige Deaktivierung und Entfernung lassen keine Teamleitungslosigkeit zu.\n";
