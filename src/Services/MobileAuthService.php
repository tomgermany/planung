<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Verwaltet ausschließlich die Anmeldung der nativen App.
 *
 * Browser-Sitzungen und deren CSRF-Schutz bleiben vollständig getrennt.
 * Roh-Tokens verlassen diese Klasse nur als einmalige API-Antwort; in der
 * Datenbank werden ausschließlich SHA-256-Hashes der zufälligen Tokens abgelegt.
 */
final class MobileAuthService
{
    private const ACCESS_TOKEN_TTL_SECONDS = 900;       // 15 Minuten
    private const REFRESH_TOKEN_TTL_SECONDS = 2592000;  // 30 Tage
    private const FAMILY_TTL_SECONDS = 7776000;         // 90 Tage

    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Registriert eine Installation oder erneuert deren Anmeldung.
     *
     * Eine widerrufene Gerätekennung kann nicht wieder aktiviert werden.
     * Bei erneuter Anmeldung auf einem bereits bekannten aktiven Gerät werden
     * dessen alten Token-Familien widerrufen, damit nur die neue Anmeldung gilt.
     *
     * @param array<string,mixed> $user Bereits mit AuthService authentifizierter Benutzer.
     * @return array<string,mixed> Einmalige Token-Antwort und Gerätekennung.
     */
    public function createSession(
        array $user,
        string $installationId,
        string $platform,
        string $deviceName,
        ?string $appVersion = null
    ): array {
        $userId = (int) ($user['id'] ?? 0);
        if ($userId < 1 || ($user['must_change_password'] ?? true) === true) {
            throw new RuntimeException('PASSWORD_CHANGE_REQUIRED');
        }
        if (!self::isUuid($installationId) || !in_array($platform, ['android', 'ios'], true)) {
            throw new RuntimeException('INVALID_DEVICE');
        }

        $deviceName = self::cleanLabel($deviceName, 80, 'Unbekanntes Gerät');
        $appVersion = $appVersion === null ? null : self::cleanLabel($appVersion, 30, '');

        Database::beginTransaction($this->database);
        try {
            $lookup = $this->database->prepare(
                'SELECT id, revoked_at FROM mobile_devices
                 WHERE user_id = :user_id AND installation_id = :installation_id
                 LIMIT 1' . Database::forUpdateClause($this->database)
            );
            $lookup->execute(['user_id' => $userId, 'installation_id' => $installationId]);
            $device = $lookup->fetch();

            if (is_array($device)) {
                if ($device['revoked_at'] !== null) {
                    throw new RuntimeException('DEVICE_REVOKED');
                }
                $deviceId = (int) $device['id'];
                $this->revokeDeviceTokens($deviceId, null);
                $update = $this->database->prepare(
                    'UPDATE mobile_devices
                     SET platform = :platform, device_name = :device_name,
                         app_version = :app_version, last_seen_at = :last_seen_at
                     WHERE id = :id AND user_id = :user_id AND revoked_at IS NULL'
                );
                $update->execute([
                    'platform' => $platform,
                    'device_name' => $deviceName,
                    'app_version' => $appVersion,
                    'last_seen_at' => self::utcNow(),
                    'id' => $deviceId,
                    'user_id' => $userId,
                ]);
            } else {
                $insert = $this->database->prepare(
                    'INSERT INTO mobile_devices
                        (user_id, installation_id, platform, device_name, app_version, last_seen_at)
                     VALUES
                        (:user_id, :installation_id, :platform, :device_name, :app_version, :last_seen_at)'
                );
                $insert->execute([
                    'user_id' => $userId,
                    'installation_id' => $installationId,
                    'platform' => $platform,
                    'device_name' => $deviceName,
                    'app_version' => $appVersion,
                    'last_seen_at' => self::utcNow(),
                ]);
                $deviceId = (int) $this->database->lastInsertId();
            }

            $tokens = $this->issueTokenPair($deviceId, self::newUuid(), time() + self::FAMILY_TTL_SECONDS);
            $this->writeAudit($userId, 'mobile.device_authenticated', 'mobile_device', (string) $deviceId, [
                'platform' => $platform,
            ]);
            Database::commit($this->database);

            return ['device_id' => $deviceId] + $tokens;
        } catch (Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }
    }

    /**
     * Tauscht ein Refresh-Token atomar gegen ein neues Token-Paar.
     *
     * Ein bereits verbrauchtes Token ist ein Replay-Indikator. In diesem Fall
     * werden alle Tokens der Installation ungültig; die Gerätekennung bleibt
     * aktiv, damit ein erneuter Login nach einer erneuten Passwortprüfung möglich ist.
     *
     * @return array<string,mixed> Neue einmalige Token-Antwort.
     */
    public function refresh(string $refreshToken): array
    {
        if (!self::isTokenShapeValid($refreshToken)) {
            throw new RuntimeException('INVALID_REFRESH_TOKEN');
        }

        $now = self::utcNow();
        Database::beginTransaction($this->database);
        try {
            $lookup = $this->database->prepare(
                'SELECT rt.id, rt.device_id, rt.token_family, rt.expires_at,
                        rt.family_expires_at, rt.used_at, rt.revoked_at,
                        d.user_id, d.revoked_at AS device_revoked_at,
                        u.is_active, u.must_change_password
                 FROM mobile_refresh_tokens rt
                 INNER JOIN mobile_devices d ON d.id = rt.device_id
                 INNER JOIN users u ON u.id = d.user_id
                 WHERE rt.token_hash = :token_hash
                 LIMIT 1' . Database::forUpdateClause($this->database)
            );
            $lookup->execute(['token_hash' => hash('sha256', $refreshToken)]);
            $row = $lookup->fetch();

            if (!is_array($row)) {
                throw new RuntimeException('INVALID_REFRESH_TOKEN');
            }

            $deviceId = (int) $row['device_id'];
            $userId = (int) $row['user_id'];
            $family = (string) $row['token_family'];

            if ($row['used_at'] !== null) {
                // Commit vor dem Fehler: Die Sicherheitsmaßnahme muss bestehen bleiben.
                $this->revokeDeviceTokens($deviceId, $now);
                $this->writeAudit($userId, 'mobile.refresh_replay_detected', 'mobile_device', (string) $deviceId, []);
                Database::commit($this->database);
                throw new RuntimeException('REFRESH_REPLAY_DETECTED');
            }

            if ($row['revoked_at'] !== null || $row['device_revoked_at'] !== null
                || (int) $row['is_active'] !== 1) {
                throw new RuntimeException('INVALID_REFRESH_TOKEN');
            }
            if ((int) $row['must_change_password'] === 1) {
                throw new RuntimeException('PASSWORD_CHANGE_REQUIRED');
            }

            $familyExpiry = self::parseUtc((string) $row['family_expires_at']);
            $tokenExpiry = self::parseUtc((string) $row['expires_at']);
            if ($familyExpiry <= time() || $tokenExpiry <= time()) {
                throw new RuntimeException('REFRESH_TOKEN_EXPIRED');
            }

            $consume = $this->database->prepare(
                'UPDATE mobile_refresh_tokens SET used_at = :used_at
                 WHERE id = :id AND used_at IS NULL AND revoked_at IS NULL'
            );
            $consume->execute(['used_at' => $now, 'id' => (int) $row['id']]);
            if ($consume->rowCount() !== 1) {
                // Sollte bei korrekter Zeilensperre nicht eintreten; fail closed.
                $this->revokeDeviceTokens($deviceId, $now);
                $this->writeAudit($userId, 'mobile.refresh_race_detected', 'mobile_device', (string) $deviceId, []);
                Database::commit($this->database);
                throw new RuntimeException('REFRESH_REPLAY_DETECTED');
            }

            $tokens = $this->issueTokenPair($deviceId, $family, $familyExpiry);
            $touch = $this->database->prepare(
                'UPDATE mobile_devices SET last_seen_at = :last_seen_at
                 WHERE id = :id AND revoked_at IS NULL'
            );
            $touch->execute(['last_seen_at' => $now, 'id' => $deviceId]);
            $this->writeAudit($userId, 'mobile.token_refreshed', 'mobile_device', (string) $deviceId, []);
            Database::commit($this->database);

            return ['device_id' => $deviceId] + $tokens;
        } catch (Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }
    }

    /**
     * Prüft ein Access-Token und lädt aktuelle Kontodaten und Teamrollen.
     * Die Mitgliedschaften werden bei jeder API-Anfrage neu gelesen, damit
     * entzogene Teamrechte nicht bis zum Tokenablauf weiterwirken.
     *
     * @return array<string,mixed>|null Aktueller Benutzer oder null.
     */
    public function authenticateAccessToken(string $accessToken): ?array
    {
        if (!self::isTokenShapeValid($accessToken)) {
            return null;
        }

        $statement = $this->database->prepare(
            'SELECT at.device_id, d.user_id, u.email, u.display_name,
                    u.is_active, u.must_change_password
             FROM mobile_access_tokens at
             INNER JOIN mobile_devices d ON d.id = at.device_id
             INNER JOIN users u ON u.id = d.user_id
             WHERE at.token_hash = :token_hash
               AND at.revoked_at IS NULL
               AND at.expires_at > :access_now_utc
               AND d.revoked_at IS NULL
               AND EXISTS (
                   SELECT 1 FROM mobile_refresh_tokens rt
                   WHERE rt.device_id = at.device_id
                     AND rt.token_family = at.token_family
                     AND rt.family_expires_at > :family_now_utc
               )
             LIMIT 1'
        );
        $statement->execute([
            'token_hash' => hash('sha256', $accessToken),
            'access_now_utc' => self::utcNow(),
            'family_now_utc' => self::utcNow(),
        ]);
        $row = $statement->fetch();

        if (!is_array($row) || (int) $row['is_active'] !== 1
            || (int) $row['must_change_password'] === 1) {
            return null;
        }

        $touch = $this->database->prepare(
            'UPDATE mobile_devices SET last_seen_at = :last_seen_at WHERE id = :id AND revoked_at IS NULL'
        );
        $touch->execute(['last_seen_at' => self::utcNow(), 'id' => (int) $row['device_id']]);

        $userId = (int) $row['user_id'];
        return [
            'id' => $userId,
            'email' => (string) $row['email'],
            'display_name' => (string) $row['display_name'],
            'must_change_password' => false,
            'teams' => (new AuthService($this->database))->getUserTeams($userId),
            'device_id' => (int) $row['device_id'],
        ];
    }

    /** Widerruft nur die Token-Familie des übermittelten gültigen Access-Tokens. */
    public function logout(string $accessToken): bool
    {
        if (!self::isTokenShapeValid($accessToken)) {
            return false;
        }

        Database::beginTransaction($this->database);
        try {
            $lookup = $this->database->prepare(
                'SELECT at.device_id, at.token_family, d.user_id
                 FROM mobile_access_tokens at
                 INNER JOIN mobile_devices d ON d.id = at.device_id
                 WHERE at.token_hash = :token_hash AND at.revoked_at IS NULL
                 LIMIT 1' . Database::forUpdateClause($this->database)
            );
            $lookup->execute(['token_hash' => hash('sha256', $accessToken)]);
            $row = $lookup->fetch();
            if (!is_array($row)) {
                Database::commit($this->database);
                return false;
            }

            $this->revokeFamily((int) $row['device_id'], (string) $row['token_family']);
            $this->writeAudit((int) $row['user_id'], 'mobile.session_logged_out', 'mobile_device', (string) $row['device_id'], []);
            Database::commit($this->database);
            return true;
        } catch (Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }
    }

    /** Liefert ausschließlich die eigenen Geräte des angemeldeten Benutzers. */
    public function listDevices(int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT id, platform, device_name, app_version, created_at, last_seen_at, revoked_at
             FROM mobile_devices WHERE user_id = :user_id
             ORDER BY CASE WHEN revoked_at IS NULL THEN 0 ELSE 1 END, last_seen_at DESC, id DESC'
        );
        $statement->execute(['user_id' => $userId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Widerruft ein Gerät nur dann, wenn es dem angemeldeten Benutzer gehört. */
    public function revokeOwnDevice(int $userId, int $deviceId): bool
    {
        Database::beginTransaction($this->database);
        try {
            $lookup = $this->database->prepare(
                'SELECT id FROM mobile_devices
                 WHERE id = :device_id AND user_id = :user_id
                 LIMIT 1' . Database::forUpdateClause($this->database)
            );
            $lookup->execute(['device_id' => $deviceId, 'user_id' => $userId]);
            if ($lookup->fetchColumn() === false) {
                Database::commit($this->database);
                return false;
            }

            $this->revokeDevice($deviceId, 'user_revoked');
            $this->writeAudit($userId, 'mobile.device_revoked_by_owner', 'mobile_device', (string) $deviceId, []);
            Database::commit($this->database);
            return true;
        } catch (Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }
    }

    /**
     * Entfernt abgelaufene Token-Datensätze in begrenzten Paketen.
     *
     * Refresh-Tokens bleiben bis zum Ende ihrer gesamten Token-Familie erhalten.
     * Auch verbrauchte und widerrufene Tokens werden vorher nicht gelöscht, da
     * sie bis dahin für die Replay-Erkennung benötigt werden können.
     *
     * Abgelaufene oder widerrufene Access-Tokens benötigen keine Replay-Historie
     * und können unabhängig von der Refresh-Familie entfernt werden.
     *
     * @return array{refresh_tokens:int,access_tokens:int} Anzahl gelöschter Datensätze.
     */
    public function cleanupExpiredTokens(int $batchSize = 1000): array
    {
        $batchSize = max(1, min($batchSize, 5000));
        Database::beginTransaction($this->database);
        try {
            $deleted = $this->deleteExpiredTokenBatches($batchSize, 1);
            Database::commit($this->database);
            return $deleted;
        } catch (Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }
    }

    /**
     * Führt die Token-Bereinigung höchstens einmal innerhalb des Intervalls aus.
     *
     * Die Datenbankzeile serialisiert parallele API-Aufrufe. Nur der Aufruf,
     * der die fällige Wartungszeile sperrt, führt die Bereinigung aus.
     * Die Markierung wird erst zusammen mit den Löschungen bestätigt.
     *
     * @return array{ran:bool,refresh_tokens:int,access_tokens:int}
     */
    public function runScheduledTokenCleanupIfDue(
        int $intervalSeconds = 86400,
        int $batchSize = 1000,
        int $maxBatches = 10
    ): array {
        $intervalSeconds = max(60, $intervalSeconds);
        $batchSize = max(1, min($batchSize, 1000));
        $maxBatches = max(1, min($maxBatches, 10));
        $now = self::utcNow();
        $cutoff = gmdate('Y-m-d H:i:s', time() - $intervalSeconds);

        Database::beginTransaction($this->database);
        try {
            $state = $this->database->query(
                "SELECT last_run_at FROM app_maintenance_state
                 WHERE task_key = 'mobile_token_cleanup'"
                . Database::forUpdateClause($this->database)
            )->fetchColumn();

            if ($state !== false && $state !== null && $state > $cutoff) {
                Database::commit($this->database);
                return ['ran' => false, 'refresh_tokens' => 0, 'access_tokens' => 0];
            }

            // Bis zu zehn begrenzte Pakete pro fälligem API-Aufruf.
            $deleted = $this->deleteExpiredTokenBatches($batchSize, $maxBatches);

            $update = $this->database->prepare(
                "UPDATE app_maintenance_state
                 SET last_run_at = :last_run_at
                 WHERE task_key = 'mobile_token_cleanup'"
            );
            $update->execute(['last_run_at' => $now]);

            Database::commit($this->database);
            return ['ran' => true] + $deleted;
        } catch (Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }
    }

    /**
     * Löscht innerhalb der bereits geöffneten Transaktion höchstens die
     * angeforderte Anzahl von Paketen pro Token-Tabelle.
     *
     * @return array{refresh_tokens:int,access_tokens:int}
     */
    private function deleteExpiredTokenBatches(int $batchSize, int $maxBatches): array
    {
        $deleted = ['refresh_tokens' => 0, 'access_tokens' => 0];
        $now = self::utcNow();

        for ($batch = 0; $batch < $maxBatches; $batch++) {
            $refreshIds = $this->selectExpiredTokenIds(
                'mobile_refresh_tokens',
                'family_expires_at <= :now',
                $now,
                $batchSize
            );
            $accessIds = $this->selectExpiredTokenIds(
                'mobile_access_tokens',
                '(expires_at <= :now OR revoked_at IS NOT NULL)',
                $now,
                $batchSize
            );

            if ($refreshIds === [] && $accessIds === []) {
                break;
            }

            $deleted['refresh_tokens'] += $this->deleteTokenIds('mobile_refresh_tokens', $refreshIds);
            $deleted['access_tokens'] += $this->deleteTokenIds('mobile_access_tokens', $accessIds);
        }

        return $deleted;
    }

    /**
     * Liest die IDs einer begrenzten Löschmenge.
     * Tabellen- und Bedingungsnamen stammen ausschließlich aus internen Aufrufen.
     *
     * @return list<int>
     */
    private function selectExpiredTokenIds(
        string $table,
        string $condition,
        string $now,
        int $limit
    ): array {
        $statement = $this->database->prepare(
            'SELECT id FROM ' . $table . '
             WHERE ' . $condition . '
             ORDER BY id ASC
             LIMIT ' . $limit
        );
        $statement->execute(['now' => $now]);
        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Löscht ausschließlich zuvor ausgewählte IDs aus einer internen Token-Tabelle. */
    private function deleteTokenIds(string $table, array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $placeholders = [];
        $parameters = [];
        foreach ($ids as $index => $id) {
            $placeholder = ':token_id_' . $index;
            $placeholders[] = $placeholder;
            $parameters[$placeholder] = $id;
        }

        $statement = $this->database->prepare(
            'DELETE FROM ' . $table . ' WHERE id IN (' . implode(', ', $placeholders) . ')'
        );
        $statement->execute($parameters);
        return $statement->rowCount();
    }

    /** Erzeugt ein neues Zugriff-/Refresh-Token-Paar innerhalb einer bestehenden Transaktion. */
    private function issueTokenPair(int $deviceId, string $family, int $familyExpiry): array
    {
        $now = time();
        $accessToken = self::newToken();
        $refreshToken = self::newToken();
        $accessExpiry = $now + self::ACCESS_TOKEN_TTL_SECONDS;
        $refreshExpiry = min($now + self::REFRESH_TOKEN_TTL_SECONDS, $familyExpiry);

        $access = $this->database->prepare(
            'INSERT INTO mobile_access_tokens (device_id, token_hash, token_family, expires_at)
             VALUES (:device_id, :token_hash, :token_family, :expires_at)'
        );
        $access->execute([
            'device_id' => $deviceId,
            'token_hash' => hash('sha256', $accessToken),
            'token_family' => $family,
            'expires_at' => gmdate('Y-m-d H:i:s', $accessExpiry),
        ]);

        $refresh = $this->database->prepare(
            'INSERT INTO mobile_refresh_tokens
                (device_id, token_hash, token_family, expires_at, family_expires_at)
             VALUES (:device_id, :token_hash, :token_family, :expires_at, :family_expires_at)'
        );
        $refresh->execute([
            'device_id' => $deviceId,
            'token_hash' => hash('sha256', $refreshToken),
            'token_family' => $family,
            'expires_at' => gmdate('Y-m-d H:i:s', $refreshExpiry),
            'family_expires_at' => gmdate('Y-m-d H:i:s', $familyExpiry),
        ]);

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_TOKEN_TTL_SECONDS,
            'access_expires_at' => gmdate(DATE_ATOM, $accessExpiry),
            'refresh_expires_at' => gmdate(DATE_ATOM, $refreshExpiry),
            'family_expires_at' => gmdate(DATE_ATOM, $familyExpiry),
        ];
    }

    /** Widerruft sämtliche Token-Familien eines Geräts. Nur innerhalb einer Transaktion verwenden. */
    private function revokeDevice(int $deviceId, string $reason): void
    {
        $now = self::utcNow();
        $device = $this->database->prepare(
            'UPDATE mobile_devices SET revoked_at = COALESCE(revoked_at, :revoked_at),
                 revoked_reason = COALESCE(revoked_reason, :reason)
             WHERE id = :id'
        );
        $device->execute(['revoked_at' => $now, 'reason' => $reason, 'id' => $deviceId]);
        $this->revokeDeviceTokens($deviceId, $now);
    }

    /** Widerruft Refresh- und Access-Tokens eines Geräts oder lässt sie für einen Login neu ausstellen. */
    private function revokeDeviceTokens(int $deviceId, ?string $revokedAt): void
    {
        $now = $revokedAt ?? self::utcNow();
        $refresh = $this->database->prepare(
            'UPDATE mobile_refresh_tokens SET revoked_at = COALESCE(revoked_at, :revoked_at)
             WHERE device_id = :device_id'
        );
        $refresh->execute(['revoked_at' => $now, 'device_id' => $deviceId]);
        $access = $this->database->prepare(
            'UPDATE mobile_access_tokens SET revoked_at = COALESCE(revoked_at, :revoked_at)
             WHERE device_id = :device_id'
        );
        $access->execute(['revoked_at' => $now, 'device_id' => $deviceId]);
    }

    /** Widerruft eine einzelne Token-Familie. */
    private function revokeFamily(int $deviceId, string $family): void
    {
        $now = self::utcNow();
        foreach (['mobile_refresh_tokens', 'mobile_access_tokens'] as $table) {
            // Tabellennamen stammen ausschließlich aus dieser festen internen Liste.
            $statement = $this->database->prepare(
                'UPDATE ' . $table . ' SET revoked_at = COALESCE(revoked_at, :revoked_at)
                 WHERE device_id = :device_id AND token_family = :family'
            );
            $statement->execute(['revoked_at' => $now, 'device_id' => $deviceId, 'family' => $family]);
        }
    }

    /** Protokolliert nur Metadaten; niemals Token, Passwort oder Authorization-Header. */
    private function writeAudit(int $userId, string $event, string $objectType, string $objectId, array $metadata): void
    {
        $identity = $this->database->prepare(
            'SELECT display_name, email FROM users WHERE id = :user_id LIMIT 1'
        );
        $identity->execute(['user_id' => $userId]);
        $user = $identity->fetch();
        if (!is_array($user)) {
            return;
        }

        $audit = $this->database->prepare(
            'INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                 object_type, object_id, subject_display_name, subject_email, metadata_json)
             VALUES
                (NULL, :actor_id, :actor_name, :actor_email, :event_type,
                 :object_type, :object_id, :subject_name, :subject_email, :metadata)'
        );
        $audit->execute([
            'actor_id' => $userId,
            'actor_name' => (string) $user['display_name'],
            'actor_email' => (string) $user['email'],
            'event_type' => $event,
            'object_type' => $objectType,
            'object_id' => $objectId,
            'subject_name' => (string) $user['display_name'],
            'subject_email' => (string) $user['email'],
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
        ]);
    }

    private static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function isTokenShapeValid(string $token): bool
    {
        return strlen($token) === 43 && preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) === 1;
    }

    private static function isUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $value) === 1;
    }

    private static function newUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    private static function utcNow(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private static function parseUtc(string $value): int
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        return $date instanceof \DateTimeImmutable ? $date->getTimestamp() : 0;
    }

    private static function cleanLabel(string $value, int $maxLength, string $fallback): string
    {
        $value = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '');
        if ($value === '') {
            return $fallback;
        }
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $maxLength, 'UTF-8');
        }
        return substr($value, 0, $maxLength);
    }
}
