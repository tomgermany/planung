<?php
declare(strict_types=1);

namespace App\Config;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Stellt eine zentral konfigurierte PDO-Verbindung zur MySQL-Datenbank bereit.
 *
 * Die bevorzugte Konfiguration liegt in config.local.php im Projektverzeichnis
 * außerhalb des empfohlenen Webroots public/. Umgebungsvariablen bleiben als
 * Alternative für Server mit entsprechender Konfigurationsmöglichkeit erhalten.
 */
final class Database
{
    /**
     * Erzeugt eine PDO-Verbindung mit sicheren Standardoptionen.
     *
     * @return PDO Aktive Datenbankverbindung.
     * @throws RuntimeException Wenn Konfigurationswerte fehlen oder die Verbindung scheitert.
     */
    public static function connect(): PDO
    {
        $localConfig = self::loadLocalConfig();
        $databaseConfig = $localConfig['database'] ?? [];

        // Umgebungsvariablen haben Vorrang; Shared Hosting kann die lokale Datei verwenden.
        $host = self::setting('APP_DB_HOST', $databaseConfig, 'host');
        $name = self::setting('APP_DB_NAME', $databaseConfig, 'name');
        $user = self::setting('APP_DB_USER', $databaseConfig, 'user');
        $password = self::setting('APP_DB_PASSWORD', $databaseConfig, 'password');
        $port = self::setting('APP_DB_PORT', $databaseConfig, 'port');

        if (!is_string($host) || trim($host) === ''
            || !is_string($name) || trim($name) === ''
            || !is_string($user) || trim($user) === ''
            || !is_string($password)) {
            throw new RuntimeException('Die Datenbankverbindung ist nicht vollständig konfiguriert.');
        }

        $portValue = $port === null || $port === '' ? null : filter_var($port, FILTER_VALIDATE_INT);
        if ($portValue !== null && ($portValue === false || $portValue < 1 || $portValue > 65535)) {
            throw new RuntimeException('Der konfigurierte Datenbank-Port ist ungültig.');
        }

        $dsn = 'mysql:host=' . $host
            . ($portValue === null ? '' : ';port=' . $portValue)
            . ';dbname=' . $name
            . ';charset=utf8mb4';

        try {
            return new PDO($dsn, $user, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (PDOException $exception) {
            // Der eigentliche Datenbankfehler bleibt im Serverlog und wird nicht an Clients ausgegeben.
            error_log('Datenbankverbindung fehlgeschlagen: ' . $exception->getMessage());
            throw new RuntimeException('Die Datenbank ist derzeit nicht erreichbar.');
        }
    }

    /**
     * Lädt die optionale, nicht versionierte Konfigurationsdatei aus dem Projektverzeichnis.
     *
     * @return array<string, mixed> Lokale Anwendungskonfiguration oder ein leeres Array.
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

    /**
     * Liest einen Wert zuerst aus der Prozessumgebung und danach aus der lokalen Konfiguration.
     *
     * @param string $environmentName Name der möglichen Umgebungsvariable.
     * @param array<string, mixed> $config Datenbankkonfiguration aus config.local.php.
     * @param string $configKey Schlüssel innerhalb des database-Abschnitts.
     * @return mixed Konfigurationswert oder null, wenn er nicht gesetzt ist.
     */
    private static function setting(string $environmentName, array $config, string $configKey): mixed
    {
        $environmentValue = getenv($environmentName);
        if ($environmentValue !== false) {
            return $environmentValue;
        }

        return $config[$configKey] ?? null;
    }
}
