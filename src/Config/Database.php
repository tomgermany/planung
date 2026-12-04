<?php
declare(strict_types=1);

namespace App\Config;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Stellt eine zentral konfigurierte PDO-Verbindung zur MySQL-Datenbank bereit.
 *
 * Zugangsdaten werden ausschließlich aus Umgebungsvariablen gelesen. Sie dürfen
 * nicht in das öffentliche Verzeichnis oder in das Git-Repository gelangen.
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
        $host = getenv('APP_DB_HOST');
        $name = getenv('APP_DB_NAME');
        $user = getenv('APP_DB_USER');
        $password = getenv('APP_DB_PASSWORD');

        if (!$host || !$name || !$user || $password === false) {
            throw new RuntimeException('Die Datenbankverbindung ist nicht vollständig konfiguriert.');
        }

        $charset = 'utf8mb4';
        $dsn = "mysql:host={$host};dbname={$name};charset={$charset}";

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
}
