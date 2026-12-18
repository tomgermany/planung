<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

use PDO;
use RuntimeException;

require_once dirname(__DIR__) . '/Services/ScheduleChangeService.php';

require_once dirname(__DIR__) . '/Services/MonthPlanService.php';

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
             INNER JOIN users u ON u.id = ur.user_id AND u.is_active = 1
             INNER JOIN teams t ON t.id = ur.team_id AND t.is_active = 1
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
            "SELECT u.id, u.email, u.display_name,
                    u.is_active AS account_is_active,
                    tm.is_active AS membership_is_active,
                    CASE WHEN tm.calendar_color IS NULL OR UPPER(tm.calendar_color) = '#3971B9'
                         THEN CASE MOD(u.id, 8)
                         WHEN 0 THEN '#3971B9'
                         WHEN 1 THEN '#26856B'
                         WHEN 2 THEN '#9A6B18'
                         WHEN 3 THEN '#8055A3'
                         WHEN 4 THEN '#B65C32'
                         WHEN 5 THEN '#547A34'
                         WHEN 6 THEN '#A04468'
                         ELSE '#4D697D'
                     END
                         ELSE tm.calendar_color END AS calendar_color,
                    GROUP_CONCAT(ur.role_key) AS roles
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             LEFT JOIN user_roles ur ON ur.user_id = tm.user_id AND ur.team_id = tm.team_id
             WHERE tm.team_id = :team_id
             GROUP BY u.id, u.email, u.display_name, u.is_active, tm.is_active, tm.calendar_color
             ORDER BY u.display_name"
        );
        $statement->execute(['team_id' => $teamId]);

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'email' => (string) $row['email'],
                'display_name' => (string) $row['display_name'],
                // Der effektive Teamzugang hängt sowohl vom globalen Konto als auch
                // von der Aktivierung dieser konkreten Teammitgliedschaft ab.
                'is_active' => (bool) $row['account_is_active'] && (bool) $row['membership_is_active'],
                'account_is_active' => (bool) $row['account_is_active'],
                'membership_is_active' => (bool) $row['membership_is_active'],
                'calendar_color' => (string) $row['calendar_color'],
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

        Database::beginTransaction($this->database);

        try {
            $userStatement = $this->database->prepare(
                'INSERT INTO users (email, password_hash, display_name, must_change_password)
                 VALUES (:email, :password_hash, :display_name, 1)'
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

            // Neue Mitglieder erhalten anhand ihrer ID eine stabile, unterscheidbare Startfarbe.
            $palette = ['#3971B9', '#26856B', '#9A6B18', '#8055A3', '#B65C32', '#547A34', '#A04468', '#4D697D'];
            $colorUpdate = $this->database->prepare(
                'UPDATE team_memberships SET calendar_color = :color WHERE team_id = :team_id AND user_id = :user_id'
            );
            $colorUpdate->execute([
                'color' => $palette[($newUserId - 1) % count($palette)],
                'team_id' => $teamId,
                'user_id' => $newUserId,
            ]);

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

            $newMember = $this->findMember($teamId, $newUserId);
            if ($newMember === null) {
                throw new RuntimeException('Das neue Mitglied konnte für das Audit nicht geladen werden.');
            }
            $this->writeMemberAudit($teamId, $actorUserId, $newMember, 'team_member.created');

            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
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

    /**
     * Aktiviert oder deaktiviert ein Mitglied. Das Konto wird global gesperrt,
     * damit auch bereits bestehende Sitzungen bei der nächsten API-Anfrage enden.
     */
    public function setMemberActive(int $teamId, int $actorUserId, int $memberId, bool $active): void
    {
        if ($memberId === $actorUserId && !$active) {
            throw new RuntimeException('Die eigene Teamleitung kann sich nicht selbst deaktivieren.');
        }

        Database::beginTransaction($this->database);
        try {
            // Die Teamsperre serialisiert parallele Änderungen, damit nicht zwei
            // Teamleitungen gleichzeitig jeweils die vermeintlich letzte andere deaktivieren.
            $teamLock = $this->database->prepare(
                'SELECT id FROM teams WHERE id = :team_id AND is_active = 1' . Database::forUpdateClause($this->database)
            );
            $teamLock->execute(['team_id' => $teamId]);
            if ($teamLock->fetchColumn() === false) {
                throw new RuntimeException('Das Team wurde nicht gefunden oder ist deaktiviert.');
            }

            $member = $this->findMember($teamId, $memberId);
            if (!$member) {
                throw new RuntimeException('Das Teammitglied wurde nicht gefunden.');
            }
            // Eine Teamleitung darf nur den Zugang im ausgewählten Team ändern.
            // Ein global deaktiviertes Konto kann nicht durch eine Teamleitung reaktiviert werden.
            if ($active && !$member['account_is_active']) {
                throw new RuntimeException('Das Benutzerkonto ist global deaktiviert. Eine Teamleitung kann diese Kontosperre nicht aufheben.');
            }
            if ($member['membership_is_active'] === $active) {
                Database::commit($this->database);
                return;
            }
            if (!$active && in_array('team_lead', $member['roles'], true)
                && $this->isLastActiveTeamLeadInTeam($teamId, $memberId)) {
                throw new RuntimeException('Die letzte aktive Teamleitung dieses Teams kann nicht deaktiviert werden.');
            }

            $update = $this->database->prepare(
                'UPDATE team_memberships SET is_active = :active WHERE team_id = :team_id AND user_id = :id'
            );
            $update->execute([
                'active' => $active ? 1 : 0,
                'team_id' => $teamId,
                'id' => $memberId,
            ]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Die Teammitgliedschaft konnte nicht geändert werden.');
            }
            $this->writeMemberAudit(
                $teamId,
                $actorUserId,
                $member,
                $active ? 'team_member.activated' : 'team_member.deactivated',
                ['scope' => 'team_membership']
            );
            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /**
     * Setzt ein neues temporäres Passwort und erzwingt dessen Änderung beim nächsten Login.
     */
    public function resetMemberPassword(int $teamId, int $actorUserId, int $memberId, string $temporaryPassword): void
    {
        if (strlen($temporaryPassword) < 14 || strlen($temporaryPassword) > 1024) {
            throw new RuntimeException('Das temporäre Passwort muss mindestens 14 Zeichen lang sein.');
        }
        if (!defined('PASSWORD_ARGON2ID')) {
            throw new RuntimeException('Diese PHP-Installation unterstützt Argon2id nicht.');
        }
        $hash = password_hash($temporaryPassword, PASSWORD_ARGON2ID);
        if (!is_string($hash)) {
            throw new RuntimeException('Das Passwort konnte nicht sicher verarbeitet werden.');
        }

        Database::beginTransaction($this->database);
        try {
            // Der Teamkontext wird bis zum globalen Passwort-Update gesperrt geprüft.
            $membership = $this->database->prepare(
                'SELECT tm.user_id
                 FROM team_memberships tm
                 INNER JOIN teams t ON t.id = tm.team_id AND t.is_active = 1
                 WHERE tm.team_id = :team_id AND tm.user_id = :member_id
                ' . Database::forUpdateClause($this->database)
            );
            $membership->execute(['team_id' => $teamId, 'member_id' => $memberId]);
            if ($membership->fetchColumn() === false) {
                throw new RuntimeException('Das Teammitglied wurde nicht gefunden.');
            }

            // Das globale Benutzerkonto darf nur aktualisiert werden, solange
            // die konkrete Mitgliedschaft im angefragten Team weiterhin besteht.
            $update = $this->database->prepare(
                'UPDATE users
                 SET password_hash = :hash, must_change_password = 1
                 WHERE id = :id
                   AND EXISTS (
                       SELECT 1
                       FROM team_memberships tm
                       WHERE tm.team_id = :team_id AND tm.user_id = users.id
                   )'
            );
            $update->execute([
                'hash' => $hash,
                'id' => $memberId,
                'team_id' => $teamId,
            ]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Das globale Benutzerkonto konnte nicht aktualisiert werden.');
            }

            // Der Passwort-Reset ist global für das Benutzerkonto: Alle vorhandenen
            // App-Tokens werden ungültig. Die Installationen bleiben registriert,
            // damit der Benutzer sich nach dem erzwungenen Passwortwechsel mit
            // derselben Installation erneut anmelden kann.
            $revokedAt = gmdate('Y-m-d H:i:s');
            foreach (['mobile_refresh_tokens', 'mobile_access_tokens'] as $table) {
                $tokens = $this->database->prepare(
                    'UPDATE ' . $table . '
                     SET revoked_at = COALESCE(revoked_at, :revoked_at)
                     WHERE device_id IN (
                         SELECT id FROM mobile_devices WHERE user_id = :user_id
                     )'
                );
                $tokens->execute(['revoked_at' => $revokedAt, 'user_id' => $memberId]);
            }

            $member = $this->findMember($teamId, $memberId);
            if (!$member) {
                throw new RuntimeException('Das Teammitglied wurde während des Vorgangs entfernt.');
            }
            $this->writeMemberAudit($teamId, $actorUserId, $member, 'team_member.password_reset', [
                // Das Passwort ist Teil des globalen Benutzerkontos, nicht nur der Teammitgliedschaft.
                'scope' => 'global_user_account',
            ]);
            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /** Ändert die Kalenderfarbe eines Mitglieds innerhalb des Teams. */
    public function setMemberColor(int $teamId, int $actorUserId, int $memberId, string $color): void
    {
        $member = $this->findMember($teamId, $memberId);
        if (!$member) throw new RuntimeException('Das Teammitglied wurde nicht gefunden.');
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            throw new RuntimeException('Bitte eine gültige sechsstellige HTML-Farbe auswählen.');
        }
        Database::beginTransaction($this->database);
        try {
            $update = $this->database->prepare(
                'UPDATE team_memberships SET calendar_color = :color WHERE team_id = :team_id AND user_id = :user_id'
            );
            $update->execute(['color' => strtoupper($color), 'team_id' => $teamId, 'user_id' => $memberId]);
            $this->writeMemberAudit($teamId, $actorUserId, $member, 'team_member.color_changed', ['calendar_color' => strtoupper($color)]);
            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /**
     * Entfernt ein Mitglied ausschließlich aus dem ausgewählten Team.
     * Das globale Benutzerkonto und Mitgliedschaften in anderen Teams bleiben bestehen.
     * Nur wenn danach keine weitere Teammitgliedschaft existiert, wird das Konto
     * endgültig gelöscht. Audit-Einträge behalten den Personen-Schnappschuss.
     */
    public function deleteMember(int $teamId, int $actorUserId, int $memberId): void
    {
        if ($memberId === $actorUserId) {
            throw new RuntimeException('Die eigene Teamleitung kann nicht aus dem Team entfernt werden.');
        }

        Database::beginTransaction($this->database);
        try {
            // Dieselbe Teamsperre wie bei der Deaktivierung verhindert, dass
            // parallele Teamleitungsänderungen das Team ohne Leitung zurücklassen.
            $teamLock = $this->database->prepare(
                'SELECT id FROM teams WHERE id = :team_id AND is_active = 1' . Database::forUpdateClause($this->database)
            );
            $teamLock->execute(['team_id' => $teamId]);
            if ($teamLock->fetchColumn() === false) {
                throw new RuntimeException('Das Team wurde nicht gefunden oder ist deaktiviert.');
            }

            $member = $this->findMember($teamId, $memberId);
            if (!$member) {
                throw new RuntimeException('Das Teammitglied wurde nicht gefunden.');
            }
            if (in_array('team_lead', $member['roles'], true)
                && $this->isLastActiveTeamLeadInTeam($teamId, $memberId)) {
                throw new RuntimeException('Die letzte aktive Teamleitung dieses Teams kann nicht entfernt werden.');
            }

            // Vor dem Entfernen werden betroffene Dienste gesichert und – falls ihr Monat
            // bereits veröffentlicht war – in der fachlichen Änderungshistorie festgehalten.
            $memberShiftsQuery = $this->database->prepare(
                'SELECT id, date_value, start_time, end_time, type_code, type_name, is_pool_open
                 FROM shifts WHERE team_id = :team_id AND employee_user_id = :user_id
                 ORDER BY date_value, start_time, id'
            );
            $memberShiftsQuery->execute(['team_id' => $teamId, 'user_id' => $memberId]);
            $memberShifts = $memberShiftsQuery->fetchAll(PDO::FETCH_ASSOC);
            foreach ($memberShifts as $memberShift) {
                (new ScheduleChangeService($this->database))->record(
                    $teamId,
                    $actorUserId,
                    (string) $memberShift['date_value'],
                    'deleted',
                    [
                        'date' => (string) $memberShift['date_value'],
                        'start' => substr((string) $memberShift['start_time'], 0, 5),
                        'end' => substr((string) $memberShift['end_time'], 0, 5),
                        'typeCode' => (string) ($memberShift['type_code'] ?? ''),
                        'typeName' => (string) ($memberShift['type_name'] ?? ''),
                        'employeeId' => $memberId,
                        'employeeName' => (string) ($member['display_name'] ?? ''),
                        'isPoolOpen' => (bool) $memberShift['is_pool_open'],
                    ],
                    null,
                    (int) $memberShift['id']
                );
            }

            $monthPlan = new MonthPlanService($this->database);
            $affectedMonths = array_values(array_unique(array_map(
                static fn (array $shift): string => substr((string) $shift['date_value'], 0, 7),
                $memberShifts
            )));
            foreach ($affectedMonths as $month) {
                $monthPlan->reopenAfterChange($teamId, $actorUserId, $month, 'team_member_removed');
            }

            // Nur Dienste dieses Teams werden entfernt; Dienste anderer Teams bleiben erhalten.
            $removeShifts = $this->database->prepare(
                'DELETE FROM shifts WHERE team_id = :team_id AND employee_user_id = :user_id'
            );
            $removeShifts->execute(['team_id' => $teamId, 'user_id' => $memberId]);
            $removedShiftCount = $removeShifts->rowCount();

            $this->writeMemberAudit($teamId, $actorUserId, $member, 'team_member.removed_from_team', [
                'deleted_assigned_shifts' => $removedShiftCount,
                'removed_from_team' => true,
            ]);

            $removeMembership = $this->database->prepare(
                'DELETE FROM team_memberships WHERE team_id = :team_id AND user_id = :user_id'
            );
            $removeMembership->execute(['team_id' => $teamId, 'user_id' => $memberId]);
            if ($removeMembership->rowCount() !== 1) {
                throw new RuntimeException('Die Teammitgliedschaft konnte nicht entfernt werden.');
            }

            // Ein Benutzerkonto ohne weitere Teamzugehörigkeit wird vollständig aufgeräumt.
            $remainingMemberships = $this->database->prepare(
                'SELECT COUNT(*) FROM team_memberships WHERE user_id = :user_id'
            );
            $remainingMemberships->execute(['user_id' => $memberId]);
            if ((int) $remainingMemberships->fetchColumn() === 0) {
                // Sicherheitsnetz direkt beim Löschen: Das globale Konto darf nur
                // verschwinden, wenn tatsächlich keine Teammitgliedschaft mehr existiert.
                $deleteUser = $this->database->prepare(
                    'DELETE FROM users
                     WHERE id = :user_id
                       AND NOT EXISTS (
                           SELECT 1 FROM team_memberships tm WHERE tm.user_id = users.id
                       )'
                );
                $deleteUser->execute(['user_id' => $memberId]);
            }

            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /**
     * Erstellt ein weiteres Team und ordnet die anlegende Teamleitung diesem zu.
     * Das Team startet ohne festgelegtes Dienstplanmodell. Die Teamleitung des
     * neuen Teams entscheidet später selbst zwischen Rotation und Pool.
     *
     * @param int $actorUserId Angemeldete Teamleitung.
     * @param string $name Anzeigename des neuen Teams.
     * @return int ID des neu angelegten Teams.
     */
    public function createTeam(int $actorUserId, string $name): int
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 120) {
            throw new RuntimeException('Bitte einen Teamnamen mit höchstens 120 Zeichen angeben.');
        }

        Database::beginTransaction($this->database);
        try {
            $insertTeam = $this->database->prepare(
                "INSERT INTO teams (name, schedule_model) VALUES (:name, 'pending')"
            );
            $insertTeam->execute(['name' => $name]);
            $teamId = (int) $this->database->lastInsertId();

            $membership = $this->database->prepare(
                'INSERT INTO team_memberships (team_id, user_id) VALUES (:team_id, :user_id)'
            );
            $membership->execute(['team_id' => $teamId, 'user_id' => $actorUserId]);

            $role = $this->database->prepare(
                'INSERT INTO user_roles (user_id, team_id, role_key)
                 VALUES (:user_id, :team_id, :role_key)'
            );
            foreach (['team_lead'] as $roleKey) {
                $role->execute([
                    'user_id' => $actorUserId,
                    'team_id' => $teamId,
                    'role_key' => $roleKey,
                ]);
            }

            $settings = $this->database->prepare(
                'INSERT INTO team_settings (team_id) VALUES (:team_id)'
            );
            $settings->execute(['team_id' => $teamId]);

            $identity = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id');
            $identity->execute(['id' => $actorUserId]);
            $actor = $identity->fetch(PDO::FETCH_ASSOC) ?: ['display_name' => 'Unbekannt', 'email' => ''];
            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, metadata_json)
                 VALUES (:team_id, :actor_id, :actor_name, :actor_email, 'team.created',
                         'team', :object_id, :metadata)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'object_id' => (string) $teamId,
                'metadata' => json_encode([
                    'name' => $name,
                    'schedule_model' => 'pending',
                ], JSON_THROW_ON_ERROR),
            ]);

            Database::commit($this->database);
            return $teamId;
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /**
     * Liefert den aktuellen Modellstatus. Die Dienste werden teamweit geprüft,
     * nicht nur für den aktuell angezeigten Monat.
     *
     * @return array{schedule_model:string,has_shifts:bool,shift_count:int}
     */
    public function getScheduleModelStatus(int $teamId): array
    {
        $teamQuery = $this->database->prepare(
            'SELECT schedule_model FROM teams WHERE id = :team_id AND is_active = 1 LIMIT 1'
        );
        $teamQuery->execute(['team_id' => $teamId]);
        $scheduleModel = $teamQuery->fetchColumn();
        if (!is_string($scheduleModel)) {
            throw new RuntimeException('Das Team wurde nicht gefunden oder ist nicht aktiv.');
        }

        $shiftQuery = $this->database->prepare(
            'SELECT COUNT(*) FROM shifts WHERE team_id = :team_id'
        );
        $shiftQuery->execute(['team_id' => $teamId]);
        $shiftCount = (int) $shiftQuery->fetchColumn();

        return [
            'schedule_model' => $scheduleModel,
            'has_shifts' => $shiftCount > 0,
            'shift_count' => $shiftCount,
        ];
    }

    /**
     * Speichert die Modellentscheidung der Teamleitung.
     * Ein Wechsel bleibt nur möglich, solange im Team noch kein einziger Dienst existiert.
     * Die Prüfung erfolgt serverseitig innerhalb einer Transaktion.
     */
    public function setScheduleModel(int $teamId, int $actorUserId, string $scheduleModel): void
    {
        if (!in_array($scheduleModel, ['rotation', 'pool'], true)) {
            throw new RuntimeException('Bitte Rotationsmodell oder Poolmodell auswählen.');
        }

        Database::beginTransaction($this->database);
        try {
            // Die Teamzeile wird gesperrt, damit zwei parallele Modelländerungen nicht kollidieren.
            $teamQuery = $this->database->prepare(
                'SELECT schedule_model FROM teams WHERE id = :team_id AND is_active = 1' . Database::forUpdateClause($this->database)
            );
            $teamQuery->execute(['team_id' => $teamId]);
            $previousModel = $teamQuery->fetchColumn();
            if (!is_string($previousModel)) {
                throw new RuntimeException('Das Team wurde nicht gefunden oder ist nicht aktiv.');
            }

            $shiftQuery = $this->database->prepare(
                'SELECT COUNT(*) FROM shifts WHERE team_id = :team_id'
            );
            $shiftQuery->execute(['team_id' => $teamId]);
            if ((int) $shiftQuery->fetchColumn() > 0) {
                throw new RuntimeException(
                    'Das Dienstplanmodell ist gesperrt, weil in diesem Team bereits Dienste angelegt wurden.'
                );
            }

            $update = $this->database->prepare(
                'UPDATE teams SET schedule_model = :schedule_model WHERE id = :team_id'
            );
            $update->execute(['schedule_model' => $scheduleModel, 'team_id' => $teamId]);

            $identity = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id');
            $identity->execute(['id' => $actorUserId]);
            $actor = $identity->fetch(PDO::FETCH_ASSOC) ?: ['display_name' => 'Unbekannt', 'email' => ''];
            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, metadata_json)
                 VALUES (:team_id, :actor_id, :actor_name, :actor_email, 'team.schedule_model_updated',
                         'team', :object_id, :metadata)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'object_id' => (string) $teamId,
                'metadata' => json_encode([
                    'previous_model' => (string) $previousModel,
                    'new_model' => $scheduleModel,
                ], JSON_THROW_ON_ERROR),
            ]);

            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) Database::rollBack($this->database);
            throw $exception;
        }
    }

    /** Liefert ein Mitglied nur dann, wenn es dem angegebenen Team angehört. */
    private function findMember(int $teamId, int $memberId): ?array
    {
        $query = $this->database->prepare(
            "SELECT u.id, u.email, u.display_name,
                    u.is_active AS account_is_active,
                    tm.is_active AS membership_is_active,
                    GROUP_CONCAT(ur.role_key) AS roles
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             LEFT JOIN user_roles ur ON ur.user_id = tm.user_id AND ur.team_id = tm.team_id
             WHERE tm.team_id = :team_id AND tm.user_id = :user_id
             GROUP BY u.id, u.email, u.display_name, u.is_active, tm.is_active"
        );
        $query->execute(['team_id' => $teamId, 'user_id' => $memberId]);
        $row = $query->fetch();
        if (!is_array($row)) return null;
        return [
            'id' => (int) $row['id'],
            'email' => (string) $row['email'],
            'display_name' => (string) $row['display_name'],
            'is_active' => (bool) $row['account_is_active'] && (bool) $row['membership_is_active'],
            'account_is_active' => (bool) $row['account_is_active'],
            'membership_is_active' => (bool) $row['membership_is_active'],
            'roles' => $row['roles'] ? explode(',', (string) $row['roles']) : [],
        ];
    }

    /** Schreibt ein Audit-Ereignis mit unveränderlichem Personen-Schnappschuss. */
    private function writeMemberAudit(
        int $teamId,
        int $actorUserId,
        array $member,
        string $eventType,
        array $extra = []
    ): void {
        $actorQuery = $this->database->prepare('SELECT display_name, email FROM users WHERE id = :id');
        $actorQuery->execute(['id' => $actorUserId]);
        $actor = $actorQuery->fetch() ?: ['display_name' => 'Unbekannt', 'email' => ''];

        $audit = $this->database->prepare(
            "INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email,
                 event_type, object_type, object_id, subject_display_name, subject_email, metadata_json)
             VALUES
                (:team_id, :actor_id, :actor_name, :actor_email,
                 :event_type, 'user', :object_id, :subject_name, :subject_email, :metadata)"
        );
        $audit->execute([
            'team_id' => $teamId,
            'actor_id' => $actorUserId,
            'actor_name' => (string) $actor['display_name'],
            'actor_email' => (string) $actor['email'],
            'event_type' => $eventType,
            'object_id' => (string) $member['id'],
            'subject_name' => (string) $member['display_name'],
            'subject_email' => (string) $member['email'],
            'metadata' => json_encode($extra, JSON_THROW_ON_ERROR),
        ]);
    }


    /**
     * Prüft, ob ein Mitglied die letzte aktive Teamleitung des angegebenen Teams ist.
     */
    private function isLastActiveTeamLeadInTeam(int $teamId, int $memberId): bool
    {
        $query = $this->database->prepare(
            "SELECT COUNT(*)
             FROM team_memberships target_membership
             INNER JOIN users target_user
                 ON target_user.id = target_membership.user_id AND target_user.is_active = 1
             INNER JOIN user_roles target_role
                 ON target_role.user_id = target_membership.user_id
                AND target_role.team_id = target_membership.team_id
                AND target_role.role_key = 'team_lead'
             WHERE target_membership.team_id = :team_id
               AND target_membership.user_id = :member_id
               AND target_membership.is_active = 1
               AND (
                   SELECT COUNT(*)
                   FROM team_memberships active_membership
                   INNER JOIN users active_user
                       ON active_user.id = active_membership.user_id AND active_user.is_active = 1
                   INNER JOIN user_roles active_role
                       ON active_role.user_id = active_membership.user_id
                      AND active_role.team_id = active_membership.team_id
                      AND active_role.role_key = 'team_lead'
                   WHERE active_membership.team_id = :count_team_id
                     AND active_membership.is_active = 1
               ) <= 1"
        );
        $query->execute([
            'team_id' => $teamId,
            'member_id' => $memberId,
            'count_team_id' => $teamId,
        ]);
        return (int) $query->fetchColumn() > 0;
    }


}
