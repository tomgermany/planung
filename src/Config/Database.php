<?php
declare(strict_types=1);

namespace App\Config;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Stellt die zentral konfigurierte PDO-Verbindung bereit.
 *
 * Der Treiber wird ausschließlich hier ausgewählt. Die Fachservices erhalten
 * weiterhin eine PDO-Verbindung und müssen keine Zugangsdaten kennen.
 * Unterstützt werden MySQL/MariaDB und SQLite. SQL-Server ist bewusst noch
 * nicht freigeschaltet, solange dessen SQL-Dialekt nicht vollständig getestet ist.
 */
final class Database
{
    /** @var \WeakMap<PDO, bool>|null Manuell gestartete SQLite-Transaktionen. */
    private static ?\WeakMap $sqliteTransactions = null;

    /**
     * Erzeugt eine PDO-Verbindung mit treiberspezifischen, sicheren Optionen.
     *
     * @return PDO Aktive Datenbankverbindung.
     * @throws RuntimeException Bei ungültiger Konfiguration oder Verbindungsfehlern.
     */
    public static function connect(): PDO
    {
        $localConfig = self::loadLocalConfig();
        $databaseConfig = $localConfig['database'] ?? [];
        if (!is_array($databaseConfig)) {
            throw new RuntimeException('Der Abschnitt database in config.local.php muss ein Array sein.');
        }

        $driver = strtolower((string) (self::setting('APP_DB_DRIVER', $databaseConfig, 'driver') ?? 'mysql'));

        try {
            if ($driver === 'sqlite') {
                return self::connectSqlite($databaseConfig);
            }

            if ($driver !== 'mysql' && $driver !== 'mariadb') {
                throw new RuntimeException('Der konfigurierte Datenbanktreiber wird nicht unterstützt: ' . $driver);
            }

            return self::connectMysql($databaseConfig);
        } catch (PDOException $exception) {
            // Der Datenbankfehler bleibt im Serverlog und wird nicht an Clients ausgegeben.
            error_log('Datenbankverbindung (' . $driver . ') fehlgeschlagen: ' . $exception->getMessage());
            throw new RuntimeException('Die Datenbank ist derzeit nicht erreichbar.');
        }
    }

    /**
     * Liefert den aktiv konfigurierten Treiber für gezielte Dialektentscheidungen.
     * MySQL bleibt aus Kompatibilitätsgründen der Standard für bestehende Installationen.
     */
    public static function driverName(): string
    {
        $config = self::loadLocalConfig();
        $databaseConfig = $config['database'] ?? [];
        if (!is_array($databaseConfig)) {
            throw new RuntimeException('Der Abschnitt database in config.local.php muss ein Array sein.');
        }

        $driver = strtolower((string) (self::setting('APP_DB_DRIVER', $databaseConfig, 'driver') ?? 'mysql'));
        if (!in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException('Der konfigurierte Datenbanktreiber wird nicht unterstützt: ' . $driver);
        }

        return $driver === 'mariadb' ? 'mysql' : $driver;
    }

    /** Baut eine Verbindung zu MySQL oder MariaDB auf. */
    private static function connectMysql(array $databaseConfig): PDO
    {
        $host = self::setting('APP_DB_HOST', $databaseConfig, 'host');
        $name = self::setting('APP_DB_NAME', $databaseConfig, 'name');
        $user = self::setting('APP_DB_USER', $databaseConfig, 'user');
        $password = self::setting('APP_DB_PASSWORD', $databaseConfig, 'password');
        $port = self::setting('APP_DB_PORT', $databaseConfig, 'port');

        if (!is_string($host) || trim($host) === ''
            || !is_string($name) || trim($name) === ''
            || !is_string($user) || trim($user) === ''
            || !is_string($password)) {
            throw new RuntimeException('Die MySQL-Datenbankverbindung ist nicht vollständig konfiguriert.');
        }

        $portValue = $port === null || $port === '' ? null : filter_var($port, FILTER_VALIDATE_INT);
        if ($portValue !== null && ($portValue === false || $portValue < 1 || $portValue > 65535)) {
            throw new RuntimeException('Der konfigurierte Datenbank-Port ist ungültig.');
        }

        $dsn = 'mysql:host=' . $host
            . ($portValue === null ? '' : ';port=' . $portValue)
            . ';dbname=' . $name
            . ';charset=utf8mb4';

        return new PDO($dsn, $user, $password, self::pdoOptions());
    }

    /**
     * Baut eine SQLite-Verbindung auf und aktiviert Fremdschlüssel sowie
     * eine kurze Wartezeit bei konkurrierenden Schreibzugriffen.
     *
     * Die Datenbankdatei sollte außerhalb von public/ liegen und durch
     * Dateisystemrechte vor direktem Zugriff geschützt sein.
     */
    private static function connectSqlite(array $databaseConfig): PDO
    {
        $path = self::setting('APP_DB_PATH', $databaseConfig, 'path');
        if (!is_string($path) || trim($path) === '') {
            throw new RuntimeException('Für SQLite muss database.path oder APP_DB_PATH gesetzt sein.');
        }

        $path = trim($path);
        if ($path !== ':memory:') {
            $directory = dirname($path);
            if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
                throw new RuntimeException('Das Verzeichnis für die SQLite-Datenbank konnte nicht angelegt werden.');
            }
            if (!is_writable($directory)) {
                throw new RuntimeException('Das Verzeichnis der SQLite-Datenbank ist nicht beschreibbar.');
            }
            if (is_link($path)) {
                throw new RuntimeException('Die SQLite-Datenbankdatei darf kein symbolischer Link sein.');
            }

            // Eine SQLite-Datei unter public/ wäre direkt herunterladbar und ist deshalb unzulässig.
            $publicDirectory = realpath(dirname(__DIR__, 2) . '/public');
            $databaseDirectory = realpath($directory);
            if ($publicDirectory !== false && $databaseDirectory !== false
                && ($databaseDirectory === $publicDirectory
                    || str_starts_with($databaseDirectory, $publicDirectory . DIRECTORY_SEPARATOR))) {
                throw new RuntimeException('Die SQLite-Datenbank muss außerhalb des öffentlichen Verzeichnisses public/ liegen.');
            }

            if (is_file($path)) {
                $realDatabaseFile = realpath($path);
                if ($realDatabaseFile !== false && $publicDirectory !== false
                    && str_starts_with($realDatabaseFile, $publicDirectory . DIRECTORY_SEPARATOR)) {
                    throw new RuntimeException('Die SQLite-Datenbank muss außerhalb des öffentlichen Verzeichnisses public/ liegen.');
                }
                if (!is_writable($path)) {
                    throw new RuntimeException('Die SQLite-Datenbankdatei ist nicht beschreibbar.');
                }
            }
        }

        $database = new PDO('sqlite:' . $path, null, null, self::pdoOptions());
        if ($path !== ':memory:' && is_file($path)) {
            // Die Datenbank enthält personenbezogene Dienstplandaten; Dateirechte eng setzen.
            @chmod($path, 0600);
        }
        $database->exec('PRAGMA foreign_keys = ON');
        $database->exec('PRAGMA busy_timeout = 5000');

        // WAL verbessert die Lesekonkurrenz bei persistenten Dateien. Für :memory:
        // wäre die Einstellung wirkungslos und wird deshalb ausgelassen.
        if ($path !== ':memory:') {
            // WAL nur beim ersten Wechsel aktivieren; das erneute Setzen bei jedem
            // HTTP-Request könnte unnötige Sperren auf einer bereits aktiven DB erzeugen.
            $journalMode = strtolower((string) $database->query('PRAGMA journal_mode')->fetchColumn());
            if ($journalMode !== 'wal') {
                $database->exec('PRAGMA journal_mode = WAL');
            }
            $database->exec('PRAGMA synchronous = NORMAL');
        }

        // Eine neue, leere SQLite-Datei erhält automatisch das versionierte SQLite-Schema.
        // Bestehende Datenbanken werden niemals stillschweigend überschrieben oder migriert.
        $tableCount = (int) $database->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
        )->fetchColumn();
        if ($tableCount === 0) {
            $schemaFile = dirname(__DIR__, 2) . '/database/sqlite/schema.sql';
            $schema = is_file($schemaFile) ? file_get_contents($schemaFile) : false;
            if (!is_string($schema) || trim($schema) === '') {
                throw new RuntimeException('Das SQLite-Schema wurde nicht gefunden oder ist leer.');
            }
            $database->exec($schema);
        }

        return $database;
    }

    /**
     * Beginnt eine Transaktion. SQLite erhält BEGIN IMMEDIATE, damit der
     * Schreibzugriff bereits vor den anschließenden Prüf-SELECTs reserviert wird.
     * Das vermeidet problematische Lock-Upgrades bei parallelen Änderungen.
     */
    public static function beginTransaction(PDO $database): void
    {
        if ($database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $database->exec('BEGIN IMMEDIATE');
            self::sqliteTransactionMap()[$database] = true;
            return;
        }

        $database->beginTransaction();
    }

    /** Prüft auch manuell mit BEGIN IMMEDIATE gestartete SQLite-Transaktionen. */
    public static function inTransaction(PDO $database): bool
    {
        if ($database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            && isset(self::sqliteTransactionMap()[$database])) {
            return true;
        }

        return $database->inTransaction();
    }

    /** Schließt sowohl reguläre PDO- als auch manuelle SQLite-Transaktionen ab. */
    public static function commit(PDO $database): void
    {
        if ($database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            && isset(self::sqliteTransactionMap()[$database])) {
            $database->exec('COMMIT');
            unset(self::sqliteTransactionMap()[$database]);
            return;
        }

        $database->commit();
    }

    /** Rollt auch eine manuell mit BEGIN IMMEDIATE gestartete Transaktion zurück. */
    public static function rollBack(PDO $database): void
    {
        if ($database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            && isset(self::sqliteTransactionMap()[$database])) {
            $database->exec('ROLLBACK');
            unset(self::sqliteTransactionMap()[$database]);
            return;
        }

        if ($database->inTransaction()) {
            $database->rollBack();
        }
    }

    /** Erstellt die schwache Zuordnung, damit geschlossene PDO-Verbindungen freigegeben werden. */
    private static function sqliteTransactionMap(): \WeakMap
    {
        self::$sqliteTransactions ??= new \WeakMap();
        return self::$sqliteTransactions;
    }

    /**
     * Liefert die Zeilensperrklausel nur für Datenbanken, die sie unterstützen.
     * SQLite serialisiert Schreibtransaktionen und kennt kein SELECT FOR UPDATE.
     */
    public static function forUpdateClause(PDO $database): string
    {
        return $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? ''
            : ' FOR UPDATE';
    }

    /** Einheitliche PDO-Optionen für alle unterstützten Treiber. */
    private static function pdoOptions(): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];
    }

    /**
     * Lädt die optionale, nicht versionierte Konfigurationsdatei.
     *
     * @return array<string, mixed>
     */
    private static function loadLocalConfig(): array
    {
        $configFile = dirname(__DIR__, 2) . '/config.local.php';
        if (!is_file($configFile)) {
            return [];
        }

        $config = require $configFile;
        if (!is_array($config)) {
            throw new RuntimeException('Die lokale Anwendungskonfiguration muss ein PHP-Array zurückgeben.');
        }

        return $config;
    }

    /** Liest zuerst eine Umgebungsvariable und danach den lokalen Konfigurationswert. */
    private static function setting(string $environmentName, array $config, string $configKey): mixed
    {
        $environmentValue = getenv($environmentName);
        if ($environmentValue !== false) {
            return $environmentValue;
        }

        return $config[$configKey] ?? null;
    }
}
