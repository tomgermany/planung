<?php
declare(strict_types=1);

namespace App\Security;

use App\Http\JsonResponse;

/**
 * Verwaltet ein sitzungsgebundenes CSRF-Token für schreibende API-Anfragen.
 */
final class CsrfProtection
{
    /**
     * Liefert das CSRF-Token der aktuellen Sitzung oder erzeugt ein neues.
     *
     * @return string Kryptografisch zufälliges Token.
     */
    public static function getToken(): string
    {
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    /**
     * Prüft das über den HTTP-Header übermittelte Token mit konstanter Laufzeit.
     *
     * @return void
     */
    public static function verifyRequest(): void
    {
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $expected = $_SESSION['csrf_token'] ?? '';

        if (!is_string($provided) || !is_string($expected) || $expected === ''
            || !hash_equals($expected, $provided)) {
            JsonResponse::error('CSRF_INVALID', 'Die Anfrage konnte aus Sicherheitsgründen nicht verarbeitet werden.', 403);
        }
    }

    /**
     * Erzeugt nach einer erfolgreichen Anmeldung ein neues CSRF-Token.
     *
     * @return string Neu erzeugtes Token.
     */
    public static function rotateToken(): string
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf_token'];
    }
}
