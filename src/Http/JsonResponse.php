<?php
declare(strict_types=1);

namespace App\Http;

/**
 * Gibt einheitliche JSON-Antworten zurück und beendet die aktuelle Anfrage.
 */
final class JsonResponse
{
    /**
     * Sendet eine JSON-Antwort mit HTTP-Status und beendet die Ausführung.
     *
     * @param array<string, mixed> $payload Antwortdaten.
     * @param int $status HTTP-Statuscode.
     * @return never
     */
    public static function send(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Sendet eine standardisierte Fehlermeldung ohne interne Details.
     *
     * @param string $code Maschinenlesbarer Fehlercode.
     * @param string $message Für den Anwender geeignete Meldung.
     * @param int $status HTTP-Statuscode.
     * @return never
     */
    public static function error(string $code, string $message, int $status): never
    {
        self::send([
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status);
    }
}
