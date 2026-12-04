<?php
declare(strict_types=1);

namespace App\Security;

/**
 * Konfiguriert und startet die serverseitige PHP-Sitzung.
 */
final class SessionManager
{
    /**
     * Startet eine Sitzung mit restriktiven Cookie- und PHP-Einstellungen.
     *
     * Secure wird bei HTTPS aktiviert. Für den produktiven Betrieb ist HTTPS
     * zwingend; die HTTP-Ausnahme dient nur einer lokalen Entwicklungsumgebung.
     *
     * @return void
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', '43200');

        $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        session_start();

        // Inaktive Sitzungen enden nach 30 Minuten, die absolute Laufzeit nach 12 Stunden.
        $now = time();
        $createdAt = isset($_SESSION['created_at']) ? (int) $_SESSION['created_at'] : $now;
        $lastActivity = isset($_SESSION['last_activity']) ? (int) $_SESSION['last_activity'] : $now;

        if (($now - $lastActivity) > 1800 || ($now - $createdAt) > 43200) {
            $_SESSION = [];
            session_regenerate_id(true);
            $createdAt = $now;
        }

        $_SESSION['created_at'] = $createdAt;
        $_SESSION['last_activity'] = $now;
    }

    /**
     * Erneuert die Sitzungskennung nach einem Authentifizierungswechsel.
     *
     * @return void
     */
    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    /**
     * Beendet die aktuelle Sitzung und entfernt das Sitzungscookie.
     *
     * @return void
     */
    public static function destroy(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Strict',
            ]);
        }

        session_destroy();
    }
}
