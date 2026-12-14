<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Verwaltet die teambezogene Freigabe registrierter App-Installationen.
 *
 * Eine Teamleitung darf Geräte ausschließlich für ihr eigenes Team sperren.
 * Diese Einschränkung wird zusätzlich zur API-Rollenprüfung über die aktive
 * Teammitgliedschaft des Geräteinhabers abgesichert.
 */
final class MobileDeviceManagementService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Liefert registrierte Geräte aktiver Mitglieder des angegebenen Teams.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listTeamDevices(int $teamId): array
    {
        $statement = $this->database->prepare(
            'SELECT d.id, d.user_id, u.display_name, u.email,
                    d.device_name, d.platform, d.app_version,
                    d.created_at, d.last_seen_at, d.revoked_at,
                    r.status AS team_status, r.updated_at AS status_updated_at
             FROM mobile_devices d
             INNER JOIN users u ON u.id = d.user_id
             INNER JOIN team_memberships tm
                 ON tm.user_id = d.user_id AND tm.team_id = :team_id AND tm.is_active = 1
             LEFT JOIN mobile_device_team_restrictions r
                 ON r.device_id = d.id AND r.team_id = :restriction_team_id
             ORDER BY u.display_name, d.last_seen_at DESC, d.id DESC'
        );
        $statement->execute(['team_id' => $teamId, 'restriction_team_id' => $teamId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Sperrt, entsperrt oder widerruft eine Installation ausschließlich für ein Team.
     *
     * @return string Neuer teambezogener Status: aktiv, gesperrt oder widerrufen.
     */
    public function manageTeamDevice(int $teamId, int $actorUserId, int $deviceId, string $action): string
    {
        if (!in_array($action, ['block', 'unblock', 'revoke'], true)) {
            throw new RuntimeException('INVALID_DEVICE_ACTION');
        }

        Database::beginTransaction($this->database);
        try {
            // Der JOIN verhindert Manipulationen mit einer fremden Geräte-ID.
            $lookup = $this->database->prepare(
                'SELECT d.id, d.user_id, d.device_name, d.platform,
                        u.display_name, u.email
                 FROM mobile_devices d
                 INNER JOIN users u ON u.id = d.user_id
                 INNER JOIN team_memberships tm
                     ON tm.user_id = d.user_id AND tm.team_id = :team_id AND tm.is_active = 1
                 WHERE d.id = :device_id
                 LIMIT 1' . Database::forUpdateClause($this->database)
            );
            $lookup->execute(['team_id' => $teamId, 'device_id' => $deviceId]);
            $device = $lookup->fetch(PDO::FETCH_ASSOC);
            if (!is_array($device)) {
                throw new RuntimeException('DEVICE_NOT_FOUND');
            }

            $currentQuery = $this->database->prepare(
                'SELECT status FROM mobile_device_team_restrictions
                 WHERE team_id = :team_id AND device_id = :device_id LIMIT 1'
            );
            $currentQuery->execute(['team_id' => $teamId, 'device_id' => $deviceId]);
            $current = $currentQuery->fetchColumn();
            $currentStatus = is_string($current) ? $current : 'active';

            if ($action === 'unblock') {
                if ($currentStatus === 'revoked') {
                    throw new RuntimeException('DEVICE_ALREADY_REVOKED');
                }
                if ($currentStatus !== 'blocked') {
                    throw new RuntimeException('DEVICE_NOT_BLOCKED');
                }
                $delete = $this->database->prepare(
                    'DELETE FROM mobile_device_team_restrictions
                     WHERE team_id = :team_id AND device_id = :device_id AND status = :status'
                );
                $delete->execute(['team_id' => $teamId, 'device_id' => $deviceId, 'status' => 'blocked']);
                $newStatus = 'active';
                $event = 'mobile.device_team_unblocked';
            } elseif ($action === 'block') {
                if ($currentStatus === 'revoked') {
                    throw new RuntimeException('DEVICE_ALREADY_REVOKED');
                }
                if ($currentStatus !== 'blocked') {
                    $this->saveRestriction($teamId, $deviceId, 'blocked', $actorUserId);
                }
                $newStatus = 'blocked';
                $event = 'mobile.device_team_blocked';
            } else {
                if ($currentStatus === 'revoked') {
                    throw new RuntimeException('DEVICE_ALREADY_REVOKED');
                }
                $this->saveRestriction($teamId, $deviceId, 'revoked', $actorUserId);
                $newStatus = 'revoked';
                $event = 'mobile.device_team_revoked';
            }

            $this->writeAudit(
                $teamId,
                $actorUserId,
                $event,
                $deviceId,
                (string) $device['display_name'],
                (string) $device['email'],
                [
                    'device_name' => (string) $device['device_name'],
                    'platform' => (string) $device['platform'],
                    'previous_status' => $currentStatus,
                    'new_status' => $newStatus,
                ]
            );
            Database::commit($this->database);
            return $newStatus;
        } catch (Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }
    }

    /** Prüft vor jeder mobilen Teamdaten-Anfrage die Freigabe dieser Installation. */
    public function isDeviceAllowedInTeam(int $deviceId, int $teamId): bool
    {
        $statement = $this->database->prepare(
            'SELECT status FROM mobile_device_team_restrictions
             WHERE device_id = :device_id AND team_id = :team_id LIMIT 1'
        );
        $statement->execute(['device_id' => $deviceId, 'team_id' => $teamId]);
        $status = $statement->fetchColumn();
        return $status === false;
    }

    /** Legt eine aktuelle Restriktion an oder aktualisiert sie; Audit-Historie bleibt separat erhalten. */
    private function saveRestriction(int $teamId, int $deviceId, string $status, int $actorUserId): void
    {
        $lookup = $this->database->prepare(
            'SELECT 1 FROM mobile_device_team_restrictions
             WHERE team_id = :team_id AND device_id = :device_id LIMIT 1'
        );
        $lookup->execute(['team_id' => $teamId, 'device_id' => $deviceId]);
        if ($lookup->fetchColumn() === false) {
            $insert = $this->database->prepare(
                'INSERT INTO mobile_device_team_restrictions
                    (team_id, device_id, status, created_by, updated_by, created_at, updated_at)
                 VALUES (:team_id, :device_id, :status, :created_by, :updated_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
            );
            $insert->execute([
                'team_id' => $teamId, 'device_id' => $deviceId, 'status' => $status,
                'created_by' => $actorUserId, 'updated_by' => $actorUserId,
            ]);
            return;
        }

        $update = $this->database->prepare(
            'UPDATE mobile_device_team_restrictions
             SET status = :status, updated_by = :updated_by, updated_at = CURRENT_TIMESTAMP
             WHERE team_id = :team_id AND device_id = :device_id'
        );
        $update->execute([
            'status' => $status, 'updated_by' => $actorUserId,
            'team_id' => $teamId, 'device_id' => $deviceId,
        ]);
    }

    /** Audit-Eintrag enthält immer die identifizierte Teamleitung und den Geräteinhaber. */
    private function writeAudit(
        int $teamId,
        int $actorUserId,
        string $event,
        int $deviceId,
        string $subjectName,
        string $subjectEmail,
        array $metadata
    ): void {
        $actorQuery = $this->database->prepare(
            'SELECT display_name, email FROM users WHERE id = :user_id LIMIT 1'
        );
        $actorQuery->execute(['user_id' => $actorUserId]);
        $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($actor)) {
            throw new RuntimeException('AUDIT_ACTOR_NOT_FOUND');
        }

        $audit = $this->database->prepare(
            'INSERT INTO audit_events
                (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                 object_type, object_id, subject_display_name, subject_email, metadata_json)
             VALUES
                (:team_id, :actor_id, :actor_name, :actor_email, :event_type,
                 :object_type, :object_id, :subject_name, :subject_email, :metadata)'
        );
        $audit->execute([
            'team_id' => $teamId,
            'actor_id' => $actorUserId,
            'actor_name' => (string) $actor['display_name'],
            'actor_email' => (string) $actor['email'],
            'event_type' => $event,
            'object_type' => 'mobile_device',
            'object_id' => (string) $deviceId,
            'subject_name' => $subjectName,
            'subject_email' => $subjectEmail,
            'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }
}
