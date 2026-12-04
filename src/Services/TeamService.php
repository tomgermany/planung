<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use RuntimeException;

/**
 * Verwaltet Teammitgliedschaften und die dazugehörigen Teamrollen.
 *
 * Sämtliche Methoden arbeiten mit einer bereits angemeldeten Benutzer-ID.
 * Die Berechtigung als Teamleitung wird bei jeder API-Anfrage erneut aus der
 * Datenbank gelesen und nicht allein aus Browserdaten abgeleitet.
 */
final class TeamService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Prüft eine teambezogene Rolle direkt in der Datenbank.
     *
     * @param int $userId ID des angemeldeten Benutzers.
     * @param int $teamId ID des betroffenen Teams.
     * @param string $roleKey Gesuchte Rolle.
     * @return bool True, wenn die Rolle aktiv zugewiesen ist.
     */
    public function hasRole(int $userId, int $teamId, string $roleKey): bool
    {
        $statement = $this->database->prepare(
            'SELECT 1
             FROM user_roles ur
             INNER JOIN team_memberships tm
                 ON tm.user_id = ur.user_id AND tm.team_id = ur.team_id
             WHERE ur.user_id = :user_id
               AND ur.team_id = :team_id
               AND ur.role_key = :role_key
               AND tm.is_active = 1
             LIMIT 1'
        );
        $statement->execute([
            'user_id' => $userId,
            'team_id' => $teamId,
            'role_key' => $roleKey,
        ]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Listet aktive Mitglieder eines Teams mit ihren Rollen auf.
     *
     * @param int $teamId ID des Teams.
     * @return list<array<string, mixed>> Öffentliche Kontodaten und Rollen.
     */
    public function listMembers(int $teamId): array
    {
        $statement = $this->database->prepare(
            "SELECT u.id, u.email, u.display_name, u.is_active,
                    GROUP_CONCAT(ur.role_key ORDER BY ur.role_key SEPARATOR ',') AS roles
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             LEFT JOIN user_roles ur ON ur.user_id = tm.user_id AND ur.team_id = tm.team_id
             WHERE tm.team_id = :team_id AND tm.is_active = 1
             GROUP BY u.id, u.email, u.display_name, u.is_active
             ORDER BY u.display_name"
        );
        $statement->execute(['team_id' => $teamId]);

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'email' => (string) $row['email'],
                'display_name' => (string) $row['display_name'],
                'is_active' => (bool) $row['is_active'],
                'roles' => $row['roles'] === null || $row['roles'] === ''
                    ? []
                    : explode(',', (string) $row['roles']),
            ];
        }, $statement->fetchAll());
    }

    /**
     * Legt ein neues Benutzerkonto als Teammitglied an.
     *
     * Jedes Konto erhält mindestens die Rolle employee. Optional kann die
     * zusätzliche Rolle team_lead vergeben werden. Das Initialpasswort muss
     * über einen getrennten, sicheren Kanal an den Mitarbeiter übermittelt
     * und anschließend von ihm geändert werden.
     *
     * @param int $teamId Team, dem das neue Konto zugeordnet wird.
     * @param int $actorUserId ID der anlegenden Teamleitung.
     * @param string $email Eindeutige E-Mail-Adresse.
     * @param string $displayName Anzeigename.
     * @param string $initialPassword Vom Teamleiter vergebenes Initialpasswort.
     * @param bool $alsoTeamLead Ob zusätzlich die Teamleiterrolle vergeben wird.
     * @return array<string, mixed> Neu angelegtes Mitglied ohne Zugangsdaten.
     * @throws RuntimeException Bei ungültigen Daten oder fehlender Argon2id-Unterstützung.
     */
    public function createMember(
        int $teamId,
        int $actorUserId,
        string $email,
        string $displayName,
        string $initialPassword,
        bool $alsoTeamLead
    ): array {
        $email = strtolower(trim($email));
        $displayName = trim($displayName);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            throw new RuntimeException('Bitte eine gültige E-Mail-Adresse angeben.');
        }
        if ($displayName === '' || strlen($displayName) > 120) {
            throw new RuntimeException('Bitte einen Namen mit höchstens 120 Zeichen angeben.');
        }
        if (strlen($initialPassword) < 14 || strlen($initialPassword) > 1024) {
            throw new RuntimeException('Das Initialpasswort muss mindestens 14 Zeichen lang sein.');
        }
        if (!defined('PASSWORD_ARGON2ID')) {
            throw new RuntimeException('Diese PHP-Installation unterstützt Argon2id nicht.');
        }

        $duplicate = $this->database->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $duplicate->execute(['email' => $email]);
        if ($duplicate->fetchColumn() !== false) {
            throw new RuntimeException('Für diese E-Mail-Adresse existiert bereits ein Benutzerkonto.');
        }

        $passwordHash = password_hash($initialPassword, PASSWORD_ARGON2ID);
        if (!is_string($passwordHash)) {
            throw new RuntimeException('Das Initialpasswort konnte nicht sicher verarbeitet werden.');
        }

        $this->database->beginTransaction();

        try {
            $userStatement = $this->database->prepare(
                'INSERT INTO users (email, password_hash, display_name)
                 VALUES (:email, :password_hash, :display_name)'
            );
            $userStatement->execute([
                'email' => $email,
                'password_hash' => $passwordHash,
                'display_name' => $displayName,
            ]);
            $newUserId = (int) $this->database->lastInsertId();

            $membership = $this->database->prepare(
                'INSERT INTO team_memberships (team_id, user_id) VALUES (:team_id, :user_id)'
            );
            $membership->execute(['team_id' => $teamId, 'user_id' => $newUserId]);

            $role = $this->database->prepare(
                'INSERT INTO user_roles (user_id, team_id, role_key)
                 VALUES (:user_id, :team_id, :role_key)'
            );
            $role->execute([
                'user_id' => $newUserId,
                'team_id' => $teamId,
                'role_key' => 'employee',
            ]);

            if ($alsoTeamLead) {
                $role->execute([
                    'user_id' => $newUserId,
                    'team_id' => $teamId,
                    'role_key' => 'team_lead',
                ]);
            }

            $audit = $this->database->prepare(
                "INSERT INTO audit_events (team_id, actor_user_id, event_type, object_type, object_id)
                 VALUES (:team_id, :actor_id, 'team_member.created', 'user', :object_id)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'object_id' => (string) $newUserId,
            ]);

            $this->database->commit();
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }

        foreach ($this->listMembers($teamId) as $member) {
            if ($member['id'] === $newUserId) {
                return $member;
            }
        }

        throw new RuntimeException('Das neue Mitglied konnte nach dem Anlegen nicht geladen werden.');
    }
}
