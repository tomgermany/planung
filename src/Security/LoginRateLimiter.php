<?php
declare(strict_types=1);

namespace App\Security;

use PDO;

/**
 * Datenbankbasierter Schutz gegen verteilte Login- und Refresh-Versuche.
 *
 * Es werden ausschließlich SHA-256-Kennungen gespeichert, niemals Klartext-
 * E-Mail-Adressen, IP-Adressen oder Refresh-Tokens. Alle Zähler verwenden
 * ein rollierendes 15-Minuten-Fenster ab dem ersten Fehlversuch.
 */
final class LoginRateLimiter
{
    private const WINDOW_MINUTES = 15;
    private const IP_LIMIT = 30;
    private const ACCOUNT_NETWORK_LIMIT = 10;
    private const ACCOUNT_LIMIT = 20;
    private const REFRESH_IP_LIMIT = 60;
    private const REFRESH_TOKEN_LIMIT = 10;
    private const PASSWORD_ACCOUNT_LIMIT = 10;
    private const PASSWORD_NETWORK_LIMIT = 20;

    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Prüft IP-Netz, Konto+Netz und Konto unabhängig vom Netz.
     */
    public function retryAfter(string $email, string $ip): int
    {
        $keys = $this->loginKeys($email, $ip);
        return $this->retryAfterBuckets([
            'ip' => [$keys['ip'], self::IP_LIMIT],
            'account_ip' => [$keys['account_ip'], self::ACCOUNT_NETWORK_LIMIT],
            'account' => [$keys['account'], self::ACCOUNT_LIMIT],
        ]);
    }

    /** Erhöht atomar alle drei Login-Zähler. */
    public function recordFailure(string $email, string $ip): void
    {
        $keys = $this->loginKeys($email, $ip);
        $this->incrementBuckets([
            'ip' => $keys['ip'],
            'account_ip' => $keys['account_ip'],
            'account' => $keys['account'],
        ]);
    }

    /**
     * Löscht nur die Kombination aus Konto und Netz. Das kontoweite Limit
     * bleibt bestehen, damit ein Login von einem anderen Netz es nicht löscht.
     */
    public function clearAccountIp(string $email, string $ip): void
    {
        $keys = $this->loginKeys($email, $ip);
        $delete = $this->database->prepare(
            "DELETE FROM login_rate_limits
             WHERE bucket_type = 'account_ip' AND identifier_hash = :identifier_hash"
        );
        $delete->execute(['identifier_hash' => $keys['account_ip']]);
    }

    /**
     * Prüft Passwortbestätigungen gemeinsam für change-password und update-profile.
     * Das Konto-Limit gilt unabhängig vom Netz; zusätzlich wird das Quellnetz begrenzt.
     */
    public function passwordConfirmationRetryAfter(int $userId, string $ip): int
    {
        $keys = $this->passwordConfirmationKeys($userId, $ip);
        return $this->retryAfterBuckets([
            'password_account' => [$keys['account'], self::PASSWORD_ACCOUNT_LIMIT],
            'password_ip' => [$keys['ip'], self::PASSWORD_NETWORK_LIMIT],
        ]);
    }

    /** Zählt eine fehlgeschlagene aktuelle-Passwort-Prüfung. */
    public function recordPasswordConfirmationFailure(int $userId, string $ip): void
    {
        $keys = $this->passwordConfirmationKeys($userId, $ip);
        $this->incrementBuckets([
            'password_account' => $keys['account'],
            'password_ip' => $keys['ip'],
        ]);
    }

    /** Setzt beide Passwortbestätigungs-Zähler nach erfolgreicher Prüfung zurück. */
    public function clearPasswordConfirmationFailures(int $userId, string $ip): void
    {
        $keys = $this->passwordConfirmationKeys($userId, $ip);
        $delete = $this->database->prepare(
            "DELETE FROM login_rate_limits
             WHERE (bucket_type = 'password_account' AND identifier_hash = :account_hash)
                OR (bucket_type = 'password_ip' AND identifier_hash = :ip_hash)"
        );
        $delete->execute(['account_hash' => $keys['account'], 'ip_hash' => $keys['ip']]);
    }

    /** @return array{account:string,ip:string} */
    private function passwordConfirmationKeys(int $userId, string $ip): array
    {
        $network = $this->normalizeIpNetwork($ip);
        return [
            'account' => $this->hashKey('password-account', (string) $userId),
            'ip' => $this->hashKey('password-account-ip', (string) $userId . "\0" . $network),
        ];
    }

    /**
     * Prüft fehlgeschlagene Refresh-Versuche sowohl je Quellnetz als auch
     * je gehashtem Token. Gültige Refresh-Aufrufe werden nicht gezählt.
     */
    public function refreshRetryAfter(string $ip, string $refreshToken): int
    {
        $keys = $this->refreshKeys($ip, $refreshToken);
        return $this->retryAfterBuckets([
            'refresh_ip' => [$keys['ip'], self::REFRESH_IP_LIMIT],
            'refresh_token' => [$keys['token'], self::REFRESH_TOKEN_LIMIT],
        ]);
    }

    /** Erhöht nach einem fehlgeschlagenen Refresh beide Refresh-Zähler. */
    public function recordRefreshFailure(string $ip, string $refreshToken): void
    {
        $keys = $this->refreshKeys($ip, $refreshToken);
        $this->incrementBuckets([
            'refresh_ip' => $keys['ip'],
            'refresh_token' => $keys['token'],
        ]);
    }

    /** @return array{ip:string,account_ip:string,account:string} */
    private function loginKeys(string $email, string $ip): array
    {
        $network = $this->normalizeIpNetwork($ip);
        $account = strtolower(trim($email));

        return [
            'ip' => $this->hashKey('ip', $network),
            'account_ip' => $this->hashKey('account-ip', $account . "\0" . $network),
            'account' => $this->hashKey('account', $account),
        ];
    }

    /** @return array{ip:string,token:string} */
    private function refreshKeys(string $ip, string $refreshToken): array
    {
        $network = $this->normalizeIpNetwork($ip);
        // Der Token wird vor dem Einbeziehen in die Bucket-Kennung bereits
        // gehasht. Der Klartext-Token gelangt weder in SQL noch in Logs.
        $tokenHash = hash('sha256', $refreshToken);

        return [
            'ip' => $this->hashKey('refresh-ip', $network),
            'token' => $this->hashKey('refresh-token', $tokenHash),
        ];
    }

    /**
     * IPv4 wird als /32, IPv6 als /64 zusammengefasst. Dadurch kann ein
     * Angreifer das IPv6-Limit nicht durch wechselnde Interface-IDs umgehen.
     * IPv4-gemappte IPv6-Adressen werden als IPv4 behandelt.
     */
    private function normalizeIpNetwork(string $ip): string
    {
        $packed = @inet_pton(trim($ip));
        if ($packed === false) {
            return 'invalid:' . strtolower(trim($ip));
        }

        if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            $packed = substr($packed, 12);
        }

        if (strlen($packed) === 4) {
            return 'ipv4:' . bin2hex($packed) . '/32';
        }

        // Die ersten acht Bytes bilden das IPv6-/64-Netz.
        return 'ipv6:' . bin2hex(substr($packed, 0, 8)) . '/64';
    }

    private function hashKey(string $scope, string $value): string
    {
        return hash('sha256', "login-limit\0" . $scope . "\0" . $value);
    }

    /**
     * Liefert die längste noch aktive Sperrzeit aus den angegebenen Buckets.
     *
     * @param array<string,array{0:string,1:int}> $buckets
     */
    private function retryAfterBuckets(array $buckets): int
    {
        $isSqlite = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $conditions = [];
        $parameters = [];
        foreach ($buckets as $index => $bucket) {
            $typeParameter = 'type_' . $index;
            $hashParameter = 'hash_' . $index;
            $conditions[] = "(bucket_type = :{$typeParameter} AND identifier_hash = :{$hashParameter})";
            $parameters[$typeParameter] = $index;
            $parameters[$hashParameter] = $bucket[0];
        }

        $retryExpression = $isSqlite
            ? "MAX(1, CAST((julianday(window_started_at, '+15 minutes') - julianday('now')) * 86400 AS INTEGER))"
            : 'GREATEST(1, TIMESTAMPDIFF(SECOND, CURRENT_TIMESTAMP, DATE_ADD(window_started_at, INTERVAL '
                . self::WINDOW_MINUTES . ' MINUTE)))';
        $windowCondition = $isSqlite
            ? "window_started_at > datetime('now', '-15 minutes')"
            : 'window_started_at > DATE_SUB(CURRENT_TIMESTAMP, INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)';

        $sql = 'SELECT bucket_type, attempt_count, ' . $retryExpression . ' AS retry_after
                FROM login_rate_limits
                WHERE (' . implode(' OR ', $conditions) . ') AND ' . $windowCondition;
        $query = $this->database->prepare($sql);
        $query->execute($parameters);

        $retryAfter = 0;
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $limit = $buckets[$row['bucket_type']][1] ?? PHP_INT_MAX;
            if ((int) $row['attempt_count'] >= $limit) {
                $retryAfter = max($retryAfter, (int) $row['retry_after']);
            }
        }

        // Seltene Bereinigung alter Buckets, um die Tabelle klein zu halten.
        if (mt_rand(1, 100) === 1) {
            $cleanupSql = $isSqlite
                ? "DELETE FROM login_rate_limits WHERE window_started_at < datetime('now', '-1 day')"
                : "DELETE FROM login_rate_limits WHERE window_started_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 DAY)";
            $this->database->exec($cleanupSql);
        }

        return $retryAfter;
    }

    /** @param array<string,string> $buckets */
    private function incrementBuckets(array $buckets): void
    {
        $isSqlite = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $upsertSql = $isSqlite
            ? "INSERT INTO login_rate_limits
                   (bucket_type, identifier_hash, window_started_at, attempt_count)
               VALUES (:bucket_type, :identifier_hash, CURRENT_TIMESTAMP, 1)
               ON CONFLICT(bucket_type, identifier_hash) DO UPDATE SET
                   attempt_count = CASE
                       WHEN window_started_at <= datetime('now', '-15 minutes') THEN 1
                       ELSE MIN(attempt_count + 1, 65535)
                   END,
                   window_started_at = CASE
                       WHEN window_started_at <= datetime('now', '-15 minutes') THEN CURRENT_TIMESTAMP
                       ELSE window_started_at
                   END"
            : "INSERT INTO login_rate_limits
                   (bucket_type, identifier_hash, window_started_at, attempt_count)
               VALUES (:bucket_type, :identifier_hash, CURRENT_TIMESTAMP, 1)
               ON DUPLICATE KEY UPDATE
                   attempt_count = IF(
                       window_started_at <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL " . self::WINDOW_MINUTES . " MINUTE),
                       1, LEAST(attempt_count + 1, 65535)
                   ),
                   window_started_at = IF(
                       window_started_at <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL " . self::WINDOW_MINUTES . " MINUTE),
                       CURRENT_TIMESTAMP, window_started_at
                   )";
        $upsert = $this->database->prepare($upsertSql);
        foreach ($buckets as $type => $hash) {
            $upsert->execute(['bucket_type' => $type, 'identifier_hash' => $hash]);
        }
    }
}
