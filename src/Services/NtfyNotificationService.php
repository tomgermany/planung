<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Datensparsame ntfy-Benachrichtigungen mit dauerhaftem Versandstatus.
 * Der fachliche Vorgang ist bereits gespeichert, bevor der externe Versand startet.
 * Fehlgeschlagene Nachrichten bleiben für einen manuellen erneuten Versand erhalten.
 */
final class NtfyNotificationService
{
    public function __construct(private readonly PDO $database) {}

    public function sendPlanStatus(int $teamId, string $month, string $status): bool
    {
        $months = [
            1 => 'Januar', 2 => 'Februar', 3 => 'März', 4 => 'April',
            5 => 'Mai', 6 => 'Juni', 7 => 'Juli', 8 => 'August',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Dezember',
        ];
        $date = \DateTimeImmutable::createFromFormat('!Y-m', $month);
        if (!$date) return false;
        $statusLabels = ['entwurf'=>'Entwurf','bearbeitung'=>'Bearbeitung','fertig'=>'Fertig'];
        $message = 'Dienstplan ' . ($months[(int)$date->format('n')] ?? $date->format('m'))
            . ' ' . $date->format('Y') . ' Status ' . ($statusLabels[$status] ?? 'Geändert');
        return $this->queueAndSend($teamId, 'plan_status', $message);
    }

    public function sendFreeDecision(int $teamId, string $displayName, string $date, string $decision): bool
    {
        if (!in_array($decision, ['genehmigt','abgelehnt'], true)) return false;
        return $this->queueAndSend($teamId, 'free_decision', sprintf(
            'Frei %s %s %s', self::firstName($displayName), self::formatDate($date), $decision
        ));
    }

    public function sendSwapApplied(
        int $teamId, string $firstDisplayName, string $secondDisplayName, string $firstDate, string $secondDate
    ): bool {
        $dateLabel = $firstDate === $secondDate
            ? self::formatDate($firstDate)
            : self::formatDate($firstDate) . ' / ' . self::formatDate($secondDate);
        return $this->queueAndSend($teamId, 'swap_applied', sprintf(
            'Tausch %s %s %s übernommen',
            self::firstName($firstDisplayName), self::firstName($secondDisplayName), $dateLabel
        ));
    }

    /** Teamleitung sieht ausschließlich noch nicht erfolgreich versendete Nachrichten. */
    public function listPendingForTeam(int $teamId): array
    {
        $query = $this->database->prepare(
            "SELECT id, notification_type, status, attempts, last_error, created_at, updated_at
             FROM ntfy_notifications
             WHERE team_id = :team_id AND status <> 'versendet'
             ORDER BY created_at DESC, id DESC LIMIT 100"
        );
        $query->execute(['team_id'=>$teamId]);
        return array_map(static fn(array $row): array => [
            'id'=>(string)$row['id'],
            'type'=>(string)$row['notification_type'],
            'status'=>(string)$row['status'],
            'attempts'=>(int)$row['attempts'],
            'error'=>self::safeErrorForClient((string)($row['last_error'] ?? '')),
            'createdAt'=>(string)$row['created_at'],
            'updatedAt'=>(string)$row['updated_at'],
        ], $query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Erneuter Versand ist für fehlgeschlagene oder noch ausstehende Nachrichten möglich. */
    public function retry(int $teamId, int $notificationId): array
    {
        $query = $this->database->prepare(
            "SELECT status FROM ntfy_notifications WHERE id=:id AND team_id=:team_id LIMIT 1"
        );
        $query->execute(['id'=>$notificationId,'team_id'=>$teamId]);
        $status = $query->fetchColumn();
        if ($status === false) throw new \RuntimeException('Die Benachrichtigung wurde nicht gefunden.');
        if ($status === 'versendet') throw new \RuntimeException('Diese Benachrichtigung wurde bereits versendet.');
        $this->attemptSend($teamId, $notificationId);
        $check = $this->database->prepare(
            'SELECT status, last_error FROM ntfy_notifications WHERE id=:id AND team_id=:team_id LIMIT 1'
        );
        $check->execute(['id'=>$notificationId,'team_id'=>$teamId]);
        $row = $check->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['status'=>(string)($row['status'] ?? 'fehlgeschlagen'),'error'=>self::safeErrorForClient((string)($row['last_error'] ?? ''))];
    }

    private function queueAndSend(int $teamId, string $type, string $message): bool
    {
        try {
            $insert = $this->database->prepare(
                "INSERT INTO ntfy_notifications (team_id, notification_type, message, status)
                 VALUES (:team_id, :type, :message, 'ausstehend')"
            );
            $insert->execute(['team_id'=>$teamId,'type'=>$type,'message'=>$message]);
        } catch (\Throwable $exception) {
            // Der Fachvorgang bleibt gespeichert; die Oberfläche erhält aber einen ausdrücklichen Hinweis.
            error_log('ntfy-Benachrichtigung konnte nicht in die Versandwarteschlange aufgenommen werden.');
            return false;
        }

        $notificationId = (int)$this->database->lastInsertId();
        try {
            $this->attemptSend($teamId, $notificationId);
        } catch (\Throwable $exception) {
            // Der gespeicherte Datensatz bleibt ausstehend und kann manuell erneut versendet werden.
            error_log('ntfy-Versuch ist unerwartet abgebrochen; die Benachrichtigung bleibt ausstehend.');
        }
        return true;
    }

    private function attemptSend(int $teamId, int $notificationId): void
    {
        $query = $this->database->prepare(
            "SELECT message FROM ntfy_notifications
             WHERE id=:id AND team_id=:team_id AND status <> 'versendet' LIMIT 1"
        );
        $query->execute(['id'=>$notificationId,'team_id'=>$teamId]);
        $message = $query->fetchColumn();
        if (!is_string($message) || $message === '') return;

        $this->database->prepare(
            "UPDATE ntfy_notifications SET status='ausstehend', attempts=attempts+1,
             last_error=NULL WHERE id=:id AND team_id=:team_id"
        )->execute(['id'=>$notificationId,'team_id'=>$teamId]);

        $configFile = dirname(__DIR__, 2) . '/config.local.php';
        $settings = [];
        if (is_file($configFile)) {
            $config = require $configFile;
            $settings = is_array($config) && is_array($config['ntfy'] ?? null) ? $config['ntfy'] : [];
        }
        $teamSettings = $settings['teams'][(string)$teamId] ?? null;
        // Ohne eigene Serveradresse wird der öffentliche ntfy-Dienst verwendet.
        $baseUrl = rtrim((string)($settings['base_url'] ?? 'https://ntfy.sh'), '/');
        $topic = is_array($teamSettings) ? (string)($teamSettings['topic'] ?? '') : '';
        $token = is_array($teamSettings) ? trim((string)($teamSettings['token'] ?? '')) : '';

        if (($settings['enabled'] ?? false) !== true
            || !str_starts_with($baseUrl, 'https://')
            || !preg_match('/^[A-Za-z0-9_-]{1,128}$/', $topic)) {
            $this->markFailed($teamId, $notificationId, 'Nicht konfiguriert');
            return;
        }

        // Öffentliche Topics benötigen keinen Token. Bei geschützten Topics
        // wird der Authorization-Header nur dann ergänzt, wenn ein Token vorliegt.
        $headers = "Content-Type: text/plain; charset=utf-8\r\n";
        if ($token !== '') {
            $headers = "Authorization: Bearer ".$token."\r\n".$headers;
        }

        $httpCode = 0;
        $transportError = '';
        $transportFailure = 'Verbindungsfehler';

        // cURL liefert auf Shared-Hosting-Systemen meist aussagekräftigere
        // Verbindungsfehler als PHP-Streams. Die Zertifikatsprüfung bleibt aktiv.
        if (function_exists('curl_init')) {
            $curl = curl_init($baseUrl.'/'.rawurlencode($topic));
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $message,
                CURLOPT_HTTPHEADER => array_values(array_filter(array_map('trim', explode("\r\n", $headers)))),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 15,
                // Keine Weiterleitungen: Authorization darf niemals an ein Redirect-Ziel gelangen.
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $result = curl_exec($curl);
            $httpCode = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
            if ($result === false) {
                $transportError = curl_error($curl);
                $transportFailure = curl_errno($curl) === CURLE_OPERATION_TIMEDOUT
                    ? 'Zeitüberschreitung'
                    : 'Verbindungsfehler';
                // Technische Details bleiben ausschließlich im Server-Log.
                error_log('ntfy cURL-Transportfehler: '.$transportError);
            }
            curl_close($curl);
        } else {
            // Fallback, falls die cURL-Erweiterung beim Hoster nicht verfügbar ist.
            $context = stream_context_create(['http'=>[
                'method'=>'POST',
                'header'=>$headers,
                'content'=>$message,
                'timeout'=>15,
                'ignore_errors'=>true,
                // Auch der PHP-Stream-Fallback darf Redirects nicht verfolgen.
                'follow_location'=>0,
                'max_redirects'=>0,
            ]]);
            error_clear_last();
            $result = @file_get_contents($baseUrl.'/'.rawurlencode($topic), false, $context);
            $responseHeaders = $http_response_header ?? [];
            $statusLine = $responseHeaders[0] ?? '';
            if (preg_match('/\\s(\\d{3})\\s/', $statusLine, $match)) {
                $httpCode = (int)$match[1];
            }
            if ($result === false) {
                $lastError = error_get_last();
                $transportError = is_array($lastError) ? (string)($lastError['message'] ?? '') : '';
                $transportFailure = preg_match('/tim(?:e|ed)\\s*out|timeout/i', $transportError)
                    ? 'Zeitüberschreitung'
                    : 'Verbindungsfehler';
                // DNS-, Netzwerk- und Hostdetails nicht in der Datenbank ablegen.
                if ($transportError !== '') {
                    error_log('ntfy Stream-Transportfehler: '.$transportError);
                }
            }
        }

        if ($result !== false && $httpCode >= 200 && $httpCode < 300) {
            // Nach bestätigter Annahme wird der Nachrichtentext gelöscht; der Status bleibt als Nachweis.
            $this->database->prepare(
                "UPDATE ntfy_notifications SET status='versendet', message=NULL, last_error=NULL,
                 sent_at=CURRENT_TIMESTAMP WHERE id=:id AND team_id=:team_id"
            )->execute(['id'=>$notificationId,'team_id'=>$teamId]);
            return;
        }

        if ($httpCode > 0) {
            $error = 'HTTP '.$httpCode;
        } elseif ($transportError !== '') {
            $error = $transportFailure;
        } else {
            $error = 'Verbindungsfehler';
        }
        $this->markFailed($teamId, $notificationId, $error);
    }

    private function markFailed(int $teamId, int $notificationId, string $error): void
    {
        $this->database->prepare(
            "UPDATE ntfy_notifications SET status='fehlgeschlagen', last_error=:error,
             updated_at=CURRENT_TIMESTAMP WHERE id=:id AND team_id=:team_id"
        )->execute(['error'=>$error,'id'=>$notificationId,'team_id'=>$teamId]);
        error_log('ntfy-Benachrichtigung fehlgeschlagen ('.$error.').');
    }

    /**
     * Gibt ausschließlich standardisierte Fehlertexte an die Teamleitung zurück.
     * Bereits gespeicherte ältere Transportmeldungen werden ebenfalls neutralisiert.
     */
    private static function safeErrorForClient(string $error): string
    {
        $error = trim($error);
        if (preg_match('/^HTTP ([1-5][0-9]{2})$/', $error, $match)) {
            return 'HTTP '.$match[1];
        }

        return in_array($error, [
            'Nicht konfiguriert',
            'Zeitüberschreitung',
            'Verbindungsfehler',
        ], true) ? $error : ($error === '' ? '' : 'Versand fehlgeschlagen');
    }

    private static function firstName(string $displayName): string
    {
        $parts = preg_split('/\s+/u', trim($displayName));
        return is_array($parts) && !empty($parts[0]) ? $parts[0] : 'Mitarbeiter';
    }

    private static function formatDate(string $date): string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed ? $parsed->format('d.m.Y') : $date;
    }
}
