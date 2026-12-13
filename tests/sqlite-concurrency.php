<?php
declare(strict_types=1);

use App\Config\Database;

require_once dirname(__DIR__) . '/src/Config/Database.php';

/**
 * Prüft, dass SQLite BEGIN IMMEDIATE einen zweiten Schreibprozess bis zum
 * Commit des ersten Prozesses zuverlässig warten lässt.
 */
function sqliteConcurrencyAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

if (($argv[1] ?? '') === 'worker') {
    $databasePath = $argv[2] ?? '';
    $readyFile = $argv[3] ?? '';
    $acquiredFile = $argv[4] ?? '';

    try {
        $database = new PDO('sqlite:' . $databasePath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $database->exec('PRAGMA foreign_keys = ON');
        $database->exec('PRAGMA busy_timeout = 5000');
        file_put_contents($readyFile, 'connected');

        // Muss bis zum Commit der Elternverbindung warten, statt gleichzeitig zu schreiben.
        Database::beginTransaction($database);
        file_put_contents($acquiredFile, 'lock-acquired');
        $database->exec("INSERT INTO teams (name, schedule_model) VALUES ('SQLite Worker', 'rotation')");
        Database::commit($database);
        exit(0);
    } catch (Throwable $exception) {
        fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . PHP_EOL);
        exit(2);
    }
}

$databasePath = tempnam(sys_get_temp_dir(), 'planung-sqlite-lock-');
if ($databasePath === false) {
    throw new RuntimeException('Temporäre SQLite-Datenbank konnte nicht erstellt werden.');
}
unlink($databasePath);
$readyFile = $databasePath . '.ready';
$acquiredFile = $databasePath . '.acquired';

$database = null;
$process = null;
$pipes = [];

try {
    putenv('APP_DB_DRIVER=sqlite');
    putenv('APP_DB_PATH=' . $databasePath);
    $database = Database::connect();

    Database::beginTransaction($database);
    $database->exec("INSERT INTO teams (name, schedule_model) VALUES ('SQLite Parent', 'rotation')");

    $process = proc_open([
        PHP_BINARY,
        __FILE__,
        'worker',
        $databasePath,
        $readyFile,
        $acquiredFile,
    ], [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, dirname(__DIR__));

    sqliteConcurrencyAssert(is_resource($process), 'SQLite-Worker konnte nicht gestartet werden.');

    $readyDeadline = microtime(true) + 5;
    while (!is_file($readyFile) && microtime(true) < $readyDeadline) {
        usleep(10000);
    }
    sqliteConcurrencyAssert(is_file($readyFile), 'SQLite-Worker konnte keine Verbindung herstellen.');

    // Der Worker hat die Verbindung geöffnet, darf den Schreib-Lock aber noch nicht besitzen.
    usleep(250000);
    sqliteConcurrencyAssert(!is_file($acquiredFile), 'Zwei SQLite-Schreibtransaktionen liefen gleichzeitig.');

    Database::commit($database);

    $acquiredDeadline = microtime(true) + 5;
    while (!is_file($acquiredFile) && microtime(true) < $acquiredDeadline) {
        usleep(10000);
    }
    sqliteConcurrencyAssert(is_file($acquiredFile), 'SQLite-Worker erhielt den Schreib-Lock nach dem Commit nicht.');

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $process = null;

    sqliteConcurrencyAssert($exitCode === 0, 'SQLite-Worker schlug fehl: ' . $stderr . $stdout);
    $teamCount = (int) $database->query('SELECT COUNT(*) FROM teams')->fetchColumn();
    sqliteConcurrencyAssert($teamCount === 2, 'Beide serialisierten SQLite-Schreibvorgänge müssen gespeichert sein.');

    echo "SQLite-Parallelzugriff erfolgreich: BEGIN IMMEDIATE serialisiert konkurrierende Schreibvorgänge." . PHP_EOL;
} finally {
    if ($database instanceof PDO && Database::inTransaction($database)) {
        Database::rollBack($database);
    }
    if (is_resource($process)) {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_terminate($process);
        proc_close($process);
    }
    unset($database);
    @unlink($databasePath);
    @unlink($databasePath . '-wal');
    @unlink($databasePath . '-shm');
    @unlink($readyFile);
    @unlink($acquiredFile);
}
