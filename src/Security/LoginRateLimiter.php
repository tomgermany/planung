<?php
declare(strict_types=1);

namespace App\Security;

use PDO;

/**
 * Begrenzt fehlgeschlagene Logins mit MySQL-Zählern statt Redis oder Dateisperren.
 *
 * Es werden keine Klartext-E-Mail-Adressen oder IP-Adressen gespeichert.
 * Die Kennungen werden per SHA-256 pseudonymisiert und nach Ablauf des Fensters
 * automatisch zurückgesetzt. Es gibt bewusst keine dauerhafte Kontosperre.
 */
final class LoginRateLimiter
{
    private const WINDOW_MINUTES = 15;
    private const ACCOUNT_IP_LIMIT = 10;
    private const IP_LIMIT = 30;

    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Liefert die verbleibende Sperrzeit, falls ein Limit erreicht wurde.
     *
     * @param string $email Eingegebene E-Mail-Adresse.
     * @param string $ip Adresse aus REMOTE_ADDR.
     */
    public function retryAfter(string $email, string $ip): int
    {
        $keys = $this->keys($email, $ip);
        $query = $this->database->prepare(
            'SELECT bucket_type, attempt_count,
                    GREATEST(1, TIMESTAMPDIFF(SECOND, CURRENT_TIMESTAMP,
                        DATE_ADD(window_started_at, INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE))) AS retry_after
             FROM login_rate_limits
             WHERE (bucket_type = :ip_type AND identifier_hash = :ip_hash
                    OR bucket_type = :account_type AND identifier_hash = :account_hash)
               AND window_started_at > DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)'
        );
        $query->execute([
            'ip_type' => 'ip',
            'ip_hash' => $keys['ip'],
            'account_type' => 'account_ip',
            'account_hash' => $keys['account_ip'],
        ]);

        $retryAfter = 0;
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $limit = $row['bucket_type'] === 'ip' ? self::IP_LIMIT : self::ACCOUNT_IP_LIMIT;
            if ((int) $row['attempt_count'] >= $limit) {
                $retryAfter = max($retryAfter, (int) $row['retry_after']);
            }
        }

        // Alte Kennungen werden gelegentlich entfernt, damit die Tabelle klein bleibt.
        if (mt_rand(1, 100) === 1) {
            $this->database->exec(
                'DELETE FROM login_rate_limits
                 WHERE window_started_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 DAY)'
            );
        }

        return $retryAfter;
    }

    /** Erhöht atomar beide Fehlversuchszähler. Abgelaufene Fenster beginnen neu. */
    public function recordFailure(string $email, string $ip): void
    {
        $keys = $this->keys($email, $ip);
        $upsert = $this->database->prepare(
            'INSERT INTO login_rate_limits
                (bucket_type, identifier_hash, window_started_at, attempt_count)
             VALUES (:bucket_type, :identifier_hash, CURRENT_TIMESTAMP, 1)
             ON DUPLICATE KEY UPDATE
                attempt_count = IF(
                    window_started_at <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE),
                    1,
                    LEAST(attempt_count + 1, 65535)
                ),
                window_started_at = IF(
                    window_started_at <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE),
                    CURRENT_TIMESTAMP,
                    window_started_at
                )'
        );

        foreach (['ip', 'account_ip'] as $bucket) {
            $upsert->execute([
                'bucket_type' => $bucket,
                'identifier_hash' => $keys[$bucket],
            ]);
        }
    }

    /**
     * Löscht nach erfolgreicher Anmeldung nur den Zähler für dieses Konto und diese IP.
     * Der IP-weite Zähler bleibt bestehen, damit ein Login nicht andere Konten entlastet.
     */
    public function clearAccountIp(string $email, string $ip): void
    {
        $keys = $this->keys($email, $ip);
        $delete = $this->database->prepare(
            "DELETE FROM login_rate_limits
             WHERE bucket_type = 'account_ip' AND identifier_hash = :identifier_hash"
        );
        $delete->execute(['identifier_hash' => $keys['account_ip']]);
    }

    /** @return array{ip:string,account_ip:string} */
    private function keys(string $email, string $ip): array
    {
        $packedIp = @inet_pton($ip);
        $normalizedIp = $packedIp === false ? trim($ip) : bin2hex($packedIp);
        $normalizedEmail = strtolower(trim($email));

        return [
            'ip' => hash('sha256', "login-limit\0ip\0" . $normalizedIp),
            'account_ip' => hash('sha256', "login-limit\0account-ip\0" . $normalizedEmail . "\0" . $normalizedIp),
        ];
    }
}
