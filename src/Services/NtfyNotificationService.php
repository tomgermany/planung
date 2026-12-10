<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Versendet bewusst datensparsame Ereignisbenachrichtigungen über ntfy.
 *
 * Die Konfiguration liegt ausschließlich in config.local.php außerhalb des Webroots.
 * Netzwerkfehler dürfen einen bereits gespeicherten Dienstplanvorgang nicht rückgängig machen.
 */
final class NtfyNotificationService
{
    /** Sendet eine Statusänderung eines Monatsplans. */
    public function sendPlanStatus(int $teamId, string $month, string $status): void
    {
        $months = [
            1 => 'Januar', 2 => 'Februar', 3 => 'März', 4 => 'April',
            5 => 'Mai', 6 => 'Juni', 7 => 'Juli', 8 => 'August',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Dezember',
        ];
        $date = \DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (!$date) {
            return;
        }

        $monthLabel = ($months[(int) $date->format('n')] ?? $date->format('m'))
            . ' ' . $date->format('Y');
        $statusLabels = [
            'entwurf' => 'Entwurf',
            'bearbeitung' => 'Bearbeitung',
            'fertig' => 'Fertig',
        ];
        $statusLabel = $statusLabels[$status] ?? 'Geändert';

        $this->publish($teamId, 'Dienstplan ' . $monthLabel . ' Status ' . $statusLabel);
    }

    /** Sendet die Entscheidung über einen Frei-Antrag ohne Dienst- oder Abwesenheitsdetails. */
    public function sendFreeDecision(int $teamId, string $displayName, string $date, string $decision): void
    {
        if (!in_array($decision, ['genehmigt', 'abgelehnt'], true)) {
            return;
        }

        $this->publish($teamId, sprintf(
            'Frei %s %s %s',
            self::firstName($displayName),
            self::formatDate($date),
            $decision
        ));
    }

    /** Sendet eine Nachricht erst nach administrativer Umsetzung eines angenommenen Tauschs. */
    public function sendSwapApplied(
        int $teamId,
        string $firstDisplayName,
        string $secondDisplayName,
        string $firstDate,
        string $secondDate
    ): void {
        $dateLabel = $firstDate === $secondDate
            ? self::formatDate($firstDate)
            : self::formatDate($firstDate) . ' / ' . self::formatDate($secondDate);

        $this->publish($teamId, sprintf(
            'Tausch %s %s %s übernommen',
            self::firstName($firstDisplayName),
            self::firstName($secondDisplayName),
            $dateLabel
        ));
    }

    /** Liefert ausschließlich das erste Namenswort; leere Namen werden neutral ersetzt. */
    public static function firstName(string $displayName): string
    {
        $name = trim($displayName);
        if ($name === '') {
            return 'Mitarbeiter';
        }

        $parts = preg_split('/\s+/u', $name);
        return is_array($parts) && isset($parts[0]) && $parts[0] !== ''
            ? $parts[0]
            : 'Mitarbeiter';
    }

    /** Formatiert ein ISO-Datum für eine kurze deutsche Benachrichtigung. */
    private static function formatDate(string $date): string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed ? $parsed->format('d.m.Y') : $date;
    }

    /**
     * Sendet über HTTPS mit Bearer-Token. Fehler werden protokolliert, aber nicht weitergeworfen,
     * damit eine externe Push-Störung keine erfolgreiche Datenbankaktion fehlschlagen lässt.
     */
    private function publish(int $teamId, string $message): void
    {
        $configFile = dirname(__DIR__, 2) . '/config.local.php';
        if (!is_file($configFile)) {
            return;
        }

        $config = require $configFile;
        $settings = is_array($config) ? ($config['ntfy'] ?? []) : [];
        if (!is_array($settings) || ($settings['enabled'] ?? false) !== true) {
            return;
        }

        $baseUrl = rtrim((string) ($settings['base_url'] ?? ''), '/');
        // Jede Team-ID erhält einen eigenen privaten Topic, damit Benachrichtigungen
        // verschiedener Teams nicht versehentlich zusammenlaufen.
        $teamSettings = $settings['teams'][(string) $teamId] ?? null;
        if (!is_array($teamSettings)) {
            error_log('ntfy ist aktiviert, aber für dieses Team ist kein eigener Topic konfiguriert.');
            return;
        }
        $topic = (string) ($teamSettings['topic'] ?? '');
        $token = (string) ($teamSettings['token'] ?? '');

        // Ein privater Topic und Token sind zwingend; öffentliche Topics sind nicht zulässig.
        if (!str_starts_with($baseUrl, 'https://')
            || !preg_match('/^[A-Za-z0-9_-]{1,128}$/', $topic)
            || trim($token) === '') {
            error_log('ntfy ist aktiviert, aber URL, privater Topic oder Token sind nicht korrekt konfiguriert.');
            return;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Authorization: Bearer " . $token . "\r\n"
                    . "Content-Type: text/plain; charset=utf-8\r\n"
                    . "Title: Dienstplan\r\n"
                    . "X-Markdown: false\r\n",
                'content' => $message,
                'timeout' => 4,
                'ignore_errors' => true,
            ],
        ]);

        $result = @file_get_contents($baseUrl . '/' . rawurlencode($topic), false, $context);
        $responseHeaders = $http_response_header ?? [];
        $statusLine = $responseHeaders[0] ?? '';

        if ($result === false || !preg_match('/\s2\d\d\s/', $statusLine)) {
            // Nachrichtentext und Token werden bewusst nicht ins Log geschrieben.
            error_log('ntfy-Benachrichtigung konnte nicht zugestellt werden. HTTP-Status: '
                . ($statusLine !== '' ? $statusLine : 'keine Antwort'));
        }
    }
}
