<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

use PDO;

/**
 * Kapselt die Datenbankzugriffe für Anmeldung und Benutzeridentität.
 *
 * Die Klasse gibt niemals Passwort-Hashes oder andere Zugangsdaten zurück.
 */
final class AuthService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Sucht ein aktives Konto anhand der normalisierten E-Mail-Adresse.
     *
     * @param string $email E-Mail-Adresse aus dem Anmeldeformular.
     * @return array<string, mixed>|null Konto einschließlich Passwort-Hash oder null.
     */
    public function findUserByEmail(string $email): ?array
    {
        $statement = $this->database->prepare(
            'SELECT id, email, password_hash, display_name, is_active, must_change_password
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => strtolower(trim($email))]);
        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    /**
     * Liefert die Rollen eines Benutzers innerhalb eines Teams.
     *
     * Ein Benutzer kann mehrere Rollen besitzen. Teamleiterrechte sind immer
     * an ein konkretes Team gebunden und nicht global fest verdrahtet.
     *
     * @param int $userId Interne Benutzer-ID.
     * @param int $teamId Team-ID.
     * @return list<string> Rollen wie employee und team_lead.
     */
    public function getRolesForTeam(int $userId, int $teamId): array
    {
        $statement = $this->database->prepare(
            'SELECT role_key
             FROM user_roles
             WHERE user_id = :user_id AND team_id = :team_id'
        );
        $statement->execute(['user_id' => $userId, 'team_id' => $teamId]);

        return array_values(array_map(
            static fn (array $row): string => (string) $row['role_key'],
            $statement->fetchAll()
        ));
    }

    /**
     * Liefert die Teams, denen ein Benutzer zugeordnet ist, samt Rollen.
     *
     * @param int $userId Interne Benutzer-ID.
     * @return list<array<string, mixed>> Teams und die jeweiligen Rollen.
     */
    public function getUserTeams(int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT t.id, t.name, t.schedule_model
             FROM teams t
             INNER JOIN team_memberships tm ON tm.team_id = t.id
             WHERE tm.user_id = :user_id AND tm.is_active = 1
             ORDER BY t.name'
        );
        $statement->execute(['user_id' => $userId]);

        $teams = [];
        foreach ($statement->fetchAll() as $team) {
            $teamId = (int) $team['id'];
            $teams[] = [
                'id' => $teamId,
                'name' => (string) $team['name'],
                'schedule_model' => (string) $team['schedule_model'],
                'roles' => $this->getRolesForTeam($userId, $teamId),
            ];
        }

        return $teams;
    }

    /**
     * Prüft, ob ein Konto aktiv ist und das übermittelte Passwort stimmt.
     *
     * @param string $email E-Mail-Adresse.
     * @param string $password Ungehashtes Passwort aus der aktuellen Anfrage.
     * @return array<string, mixed>|null Sichere Benutzerinformationen oder null.
     */
    public function authenticate(string $email, string $password): ?array
    {
        $user = $this->findUserByEmail($email);

        // password_verify wird auch mit einem Argon2id-Dummy-Hash aufgerufen,
        // wenn das Konto unbekannt ist. Algorithmus und Kosten entsprechen damit
        // den regulären Passwort-Hashes und reduzieren Konto-Aufzählung per Timing.
        $dummyHash = '$argon2id$v=19$m=65536,t=4,p=1$eURIN0R1VHh4RTAydHhCeQ$zbmV5s+T+UlOZytRGl8lHJrHtOd9VSJcs6Dp5rYj8/I';
        $hash = is_array($user) ? (string) $user['password_hash'] : $dummyHash;
        $passwordMatches = password_verify($password, $hash);

        if (!$user || (int) $user['is_active'] !== 1 || !$passwordMatches) {
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'display_name' => (string) $user['display_name'],
            'must_change_password' => (bool) $user['must_change_password'],
            'teams' => $this->getUserTeams((int) $user['id']),
        ];
    }

    /**
     * Ändert das Passwort eines bestehenden Kontos nach Prüfung des bisherigen Passworts.
     *
     * @param int $userId ID des angemeldeten Benutzers.
     * @param string $currentPassword Bisheriges Passwort.
     * @param string $newPassword Neues Passwort mit mindestens 14 Zeichen.
     * @return bool True bei erfolgreicher Änderung, false bei falschem bisherigen Passwort.
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): bool
    {
        if (strlen($newPassword) < 14 || strlen($newPassword) > 1024) {
            throw new \RuntimeException('Das neue Passwort muss mindestens 14 Zeichen lang sein.');
        }
        if (!defined('PASSWORD_ARGON2ID')) {
            throw new \RuntimeException('Diese PHP-Installation unterstützt Argon2id nicht.');
        }

        $statement = $this->database->prepare(
            'SELECT password_hash, must_change_password FROM users WHERE id = :user_id AND is_active = 1 LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);
        $currentHash = $statement->fetchColumn();

        if (!is_string($currentHash) || !password_verify($currentPassword, $currentHash)) {
            return false;
        }

        $newHash = password_hash($newPassword, PASSWORD_ARGON2ID);
        if (!is_string($newHash)) {
            throw new \RuntimeException('Das neue Passwort konnte nicht sicher verarbeitet werden.');
        }

        Database::beginTransaction($this->database);
        try {
            $update = $this->database->prepare(
                'UPDATE users SET password_hash = :password_hash WHERE id = :user_id'
            );
            $update->execute(['password_hash' => $newHash, 'user_id' => $userId]);
            if ($update->rowCount() !== 1) {
                Database::commit($this->database);
                return false;
            }

            // Ein Passwortwechsel beendet auch alle nativen App-Anmeldungen.
            $this->revokeMobileDevicesForUser($userId, 'password_changed');
            Database::commit($this->database);
            return true;
        } catch (\\Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }
    }


    /**
     * Aktualisiert die eigenen Kontodaten nach erneuter Prüfung des aktuellen Passworts.
     *
     * E-Mail-Adresse und Anzeigename werden gemeinsam geändert; ein neues Passwort
     * ist optional. Die Änderung wird als Kontoereignis protokolliert.
     *
     * @param int $userId ID des angemeldeten Benutzers.
     * @param string $currentPassword Aktuelles Passwort zur Bestätigung.
     * @param string $email Neue E-Mail-Adresse.
     * @param string $displayName Neuer Anzeigename.
     * @param string|null $newPassword Optionales neues Passwort.
     * @return array{email:string,display_name:string} Aktualisierte, öffentliche Kontodaten.
     * @throws \RuntimeException Bei ungültigen Angaben oder falschem aktuellen Passwort.
     */
    public function updateProfile(
        int $userId,
        string $currentPassword,
        string $email,
        string $displayName,
        ?string $newPassword = null
    ): array {
        $email = strtolower(trim($email));
        $displayName = trim($displayName);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            throw new \RuntimeException('Bitte eine gültige E-Mail-Adresse mit höchstens 254 Zeichen angeben.');
        }
        if ($displayName === '' || (function_exists('mb_strlen')
            ? mb_strlen($displayName, 'UTF-8') > 120
            : strlen($displayName) > 480)) {
            throw new \RuntimeException('Bitte einen Namen mit höchstens 120 Zeichen angeben.');
        }
        if ($newPassword !== null && $newPassword !== ''
            && (strlen($newPassword) < 14 || strlen($newPassword) > 1024)) {
            throw new \RuntimeException('Das neue Passwort muss mindestens 14 Zeichen lang sein.');
        }

        $lookup = $this->database->prepare(
            'SELECT password_hash, must_change_password FROM users WHERE id = :user_id AND is_active = 1 LIMIT 1'
        );
        $lookup->execute(['user_id' => $userId]);
        $account = $lookup->fetch();
        $currentHash = is_array($account) ? $account['password_hash'] : false;
        if (!is_string($currentHash) || !password_verify($currentPassword, $currentHash)) {
            throw new \RuntimeException('Das aktuelle Passwort ist nicht korrekt.');
        }

        if (is_array($account) && (int) $account['must_change_password'] === 1
            && ($newPassword === null || $newPassword === '')) {
            throw new \RuntimeException('Nach dem Zurücksetzen musst du zuerst ein neues persönliches Passwort festlegen.');
        }

        $duplicate = $this->database->prepare(
            'SELECT 1 FROM users WHERE email = :email AND id <> :user_id LIMIT 1'
        );
        $duplicate->execute(['email' => $email, 'user_id' => $userId]);
        if ($duplicate->fetchColumn() !== false) {
            throw new \RuntimeException('Diese E-Mail-Adresse wird bereits für ein anderes Konto verwendet.');
        }

        $fields = ['email', 'display_name'];
        $parameters = ['email' => $email, 'display_name' => $displayName, 'user_id' => $userId];
        $sql = 'UPDATE users SET email = :email, display_name = :display_name';
        if ($newPassword !== null && $newPassword !== '') {
            if (!defined('PASSWORD_ARGON2ID')) {
                throw new \RuntimeException('Diese PHP-Installation unterstützt Argon2id nicht.');
            }
            $passwordHash = password_hash($newPassword, PASSWORD_ARGON2ID);
            if (!is_string($passwordHash)) {
                throw new \RuntimeException('Das neue Passwort konnte nicht sicher verarbeitet werden.');
            }
            $sql .= ', password_hash = :password_hash, must_change_password = 0';
            $parameters['password_hash'] = $passwordHash;
            $fields[] = 'password';
        }
        $sql .= ' WHERE id = :user_id AND is_active = 1';

        Database::beginTransaction($this->database);
        try {
            $update = $this->database->prepare($sql);
            $update->execute($parameters);
            if ($update->rowCount() < 1) {
                // MySQL meldet bei unveränderten Werten ggf. null geänderte Zeilen.
                $exists = $this->database->prepare('SELECT 1 FROM users WHERE id = :user_id AND is_active = 1');
                $exists->execute(['user_id' => $userId]);
                if ($exists->fetchColumn() === false) {
                    throw new \RuntimeException('Das Benutzerkonto ist nicht mehr aktiv.');
                }
            }

            if ($newPassword !== null && $newPassword !== '') {
                // Ein geändertes Passwort invalidiert alle Geräte, nicht nur das aktuelle.
                $this->revokeMobileDevicesForUser($userId, 'password_changed');
            }

            $identity = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id');
            $identity->execute(['id' => $userId]);
            $snapshot = $identity->fetch() ?: ['display_name' => 'Unbekannt', 'email' => ''];
            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, subject_display_name, subject_email, metadata_json)
                 VALUES (NULL, :actor_id, :actor_name, :actor_email, 'account.profile_updated',
                         'user', :object_id, :subject_name, :subject_email, :metadata)"
            );
            $audit->execute([
                'actor_id' => $userId,
                'actor_name' => $snapshot['display_name'],
                'actor_email' => $snapshot['email'],
                'object_id' => (string) $userId,
                'subject_name' => $snapshot['display_name'],
                'subject_email' => $snapshot['email'],
                'metadata' => json_encode(['changed_fields' => $fields], JSON_THROW_ON_ERROR),
            ]);
            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }

        return ['email' => $email, 'display_name' => $displayName];
    }

    /**
     * Widerruft alle nativen Geräte und ihre Tokens nach einer Passwortänderung.
     * Muss innerhalb derselben Transaktion wie die Passwortänderung aufgerufen werden.
     */
    private function revokeMobileDevicesForUser(int $userId, string $reason): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $devices = $this->database->prepare(
            'UPDATE mobile_devices
             SET revoked_at = COALESCE(revoked_at, :revoked_at),
                 revoked_reason = COALESCE(revoked_reason, :reason)
             WHERE user_id = :user_id'
        );
        $devices->execute([
            'revoked_at' => $now,
            'reason' => $reason,
            'user_id' => $userId,
        ]);

        foreach (['mobile_refresh_tokens', 'mobile_access_tokens'] as $table) {
            // Der Tabellenname stammt ausschließlich aus dieser festen internen Liste.
            $tokens = $this->database->prepare(
                'UPDATE ' . $table . '
                 SET revoked_at = COALESCE(revoked_at, :revoked_at)
                 WHERE device_id IN (
                     SELECT id FROM mobile_devices WHERE user_id = :user_id
                 )'
            );
            $tokens->execute(['revoked_at' => $now, 'user_id' => $userId]);
        }
    }



}
