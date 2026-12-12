<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

use PDO;
use RuntimeException;

/**
 * Verwaltet die teambezogene Historie der vertraglichen Sollstunden.
 *
 * Stundenwerte werden als Hundertstelstunden gespeichert. Wochenwerte bleiben
 * dadurch exakt (z. B. 20,00 h/Woche) und werden erst bei der Monatsberechnung
 * mit dem Faktor 52/12 umgerechnet. Es wird nicht vorzeitig gerundet.
 */
final class ContractHoursService
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * Liefert alle Sollstundenänderungen eines Teams chronologisch.
     *
     * @return list<array<string, int|string|null>>
     */
    public function listForTeam(int $teamId): array
    {
        $statement = $this->database->prepare(
            'SELECT employee_user_id, effective_month, weekly_hundredths, monthly_hundredths
             FROM employee_contract_hours
             WHERE team_id = :team_id
             ORDER BY effective_month, employee_user_id'
        );
        $statement->execute(['team_id' => $teamId]);

        return array_map(static fn (array $row): array => [
            'employeeId' => (string) $row['employee_user_id'],
            'effectiveMonth' => (string) $row['effective_month'],
            'weeklyHundredths' => $row['weekly_hundredths'] === null
                ? null : (int) $row['weekly_hundredths'],
            'monthlyHundredths' => $row['monthly_hundredths'] === null
                ? null : (int) $row['monthly_hundredths'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Speichert eine Sollstundenänderung ab einem Monat.
     *
     * Genau eine Grundlage muss angegeben werden: Wochenstunden oder
     * ein abweichendes festes Monatssoll. Beide Werte werden als
     * Hundertstelstunden übertragen, damit keine Float-Rundung entsteht.
     *
     * @return array<string, int|string|null> Gespeicherter Historieneintrag.
     */
    public function save(
        int $teamId,
        int $actorUserId,
        int $employeeUserId,
        string $effectiveMonth,
        ?int $weeklyHundredths,
        ?int $monthlyHundredths
    ): array {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $effectiveMonth)) {
            throw new RuntimeException('Der Gültigkeitsmonat ist ungültig.');
        }
        if (($weeklyHundredths === null) === ($monthlyHundredths === null)) {
            throw new RuntimeException('Bitte genau eine Stundenbasis angeben.');
        }
        if ($weeklyHundredths !== null && ($weeklyHundredths < 1 || $weeklyHundredths > 10000)) {
            throw new RuntimeException('Die Wochenstunden müssen zwischen 0,01 und 100,00 liegen.');
        }
        if ($monthlyHundredths !== null && ($monthlyHundredths < 1 || $monthlyHundredths > 30000)) {
            throw new RuntimeException('Die Monatsstunden müssen zwischen 0,01 und 300,00 liegen.');
        }

        // Nur aktive Mitarbeiterkonten des gewählten Teams dürfen ein Sollstundenkonto erhalten.
        $member = $this->database->prepare(
            "SELECT u.display_name, u.email
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             INNER JOIN user_roles ur ON ur.user_id = tm.user_id AND ur.team_id = tm.team_id
             WHERE tm.team_id = :team_id AND tm.user_id = :employee_id
               AND tm.is_active = 1 AND u.is_active = 1 AND ur.role_key = 'employee'
             LIMIT 1"
        );
        $member->execute(['team_id' => $teamId, 'employee_id' => $employeeUserId]);
        $subject = $member->fetch(PDO::FETCH_ASSOC);
        if (!$subject) {
            throw new RuntimeException('Der ausgewählte Mitarbeiter gehört nicht aktiv zu diesem Team.');
        }

        Database::beginTransaction($this->database);
        try {
            $upsertSql = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? 'INSERT INTO employee_contract_hours
                    (team_id, employee_user_id, effective_month, weekly_hundredths,
                     monthly_hundredths, updated_by)
                   VALUES
                    (:team_id, :employee_id, :effective_month, :weekly_hundredths,
                     :monthly_hundredths, :updated_by)
                   ON CONFLICT(team_id, employee_user_id, effective_month) DO UPDATE SET
                    weekly_hundredths = excluded.weekly_hundredths,
                    monthly_hundredths = excluded.monthly_hundredths,
                    updated_by = excluded.updated_by,
                    updated_at = CURRENT_TIMESTAMP'
                : 'INSERT INTO employee_contract_hours
                    (team_id, employee_user_id, effective_month, weekly_hundredths,
                     monthly_hundredths, updated_by)
                   VALUES
                    (:team_id, :employee_id, :effective_month, :weekly_hundredths,
                     :monthly_hundredths, :updated_by)
                   ON DUPLICATE KEY UPDATE
                    weekly_hundredths = VALUES(weekly_hundredths),
                    monthly_hundredths = VALUES(monthly_hundredths),
                    updated_by = VALUES(updated_by),
                    updated_at = CURRENT_TIMESTAMP';
            $upsert = $this->database->prepare($upsertSql);
            $upsert->execute([
                'team_id' => $teamId,
                'employee_id' => $employeeUserId,
                'effective_month' => $effectiveMonth,
                'weekly_hundredths' => $weeklyHundredths,
                'monthly_hundredths' => $monthlyHundredths,
                'updated_by' => $actorUserId,
            ]);

            $identity = $this->database->prepare(
                'SELECT display_name, email FROM users WHERE id = :id LIMIT 1'
            );
            $identity->execute(['id' => $actorUserId]);
            $actor = $identity->fetch(PDO::FETCH_ASSOC) ?: ['display_name' => 'Unbekannt', 'email' => ''];

            $audit = $this->database->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, subject_display_name, subject_email, metadata_json)
                 VALUES
                    (:team_id, :actor_id, :actor_name, :actor_email, 'employee.contract_hours_updated',
                     'employee_contract_hours', :object_id, :subject_name, :subject_email, :metadata)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorUserId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'object_id' => $employeeUserId . ':' . $effectiveMonth,
                'subject_name' => $subject['display_name'],
                'subject_email' => $subject['email'],
                'metadata' => json_encode([
                    'effective_month' => $effectiveMonth,
                    'weekly_hundredths' => $weeklyHundredths,
                    'monthly_hundredths' => $monthlyHundredths,
                ], JSON_THROW_ON_ERROR),
            ]);
            Database::commit($this->database);
        } catch (\Throwable $exception) {
            if (Database::inTransaction($this->database)) {
                Database::rollBack($this->database);
            }
            throw $exception;
        }

        return [
            'employeeId' => (string) $employeeUserId,
            'effectiveMonth' => $effectiveMonth,
            'weeklyHundredths' => $weeklyHundredths,
            'monthlyHundredths' => $monthlyHundredths,
        ];
    }
}
