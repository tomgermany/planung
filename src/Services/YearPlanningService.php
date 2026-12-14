<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\Database;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

require_once dirname(__DIR__) . '/Services/ScheduleChangeService.php';

require_once dirname(__DIR__) . '/Services/MonthPlanService.php';

/**
 * Berechnet einen vollständigen Jahresdienstplan als unverbindliche Vorschau.
 *
 * Das neue Modell besetzt Früh-, Spät- und Nachtdienst in zusammenhängenden
 * Zwei- oder Viererblöcken. Die Vorschau verändert keine Dienstplantabellen;
 * erst commit() übernimmt den bestätigten Vorschlag nach erneuter Hash-Prüfung.
 */
final class YearPlanningService
{
    /** Die 14-Stunden-Planungsuntergrenze liegt bewusst über dem gesetzlichen Grundwert. */
    private const MIN_REST_HOURS = 14;

    public function __construct(private readonly PDO $db)
    {
    }

    /** Gespeichertes Teammodell, mit dem eine berechnete Planung übernommen werden darf. */
    private const COMMIT_TEAM_MODEL = ['rotation' => 'rotation', 'block' => 'rotation', 'pool' => 'pool'];

    /** Gültige Planungsmodelle der Teamleitung. */
    public const MODELS = ['rotation', 'block', 'pool'];

    /** Regelmodell für Ruhetage bei der Prüfung bereits gespeicherter Dienste. */
    private string $restRuleModel = 'block';

    /**
     * Stellt sicher, dass das Team aktiv ist, und liefert sein gespeichertes Dienstplanmodell.
     * Berechnungen sind für jedes Modell möglich; nur die Übernahme ist an das Teammodell gebunden.
     */
    private function assertActiveTeam(int $teamId): string
    {
        $statement = $this->db->prepare('SELECT schedule_model FROM teams WHERE id = :team_id AND is_active = 1');
        $statement->execute(['team_id' => $teamId]);
        $model = $statement->fetchColumn();
        if (!is_string($model)) {
            throw new RuntimeException('Das ausgewählte Team wurde nicht gefunden oder ist nicht aktiv.');
        }
        return $model;
    }

    /**
     * Schränkt die Mitgliederliste auf die von der Teamleitung ausgewählten Personen ein.
     * Ohne Auswahl (null) nehmen alle in Frage kommenden Mitarbeiter teil.
     *
     * @param array<int,array<string,mixed>> $candidates
     * @param array<int,mixed>|null $employeeIds
     * @return array<int,array<string,mixed>>
     */
    private function selectParticipants(array $candidates, ?array $employeeIds): array
    {
        if ($employeeIds === null) {
            return $candidates;
        }
        $wanted = array_values(array_unique(array_map('intval', $employeeIds)));
        $known = array_map(static fn(array $member): int => (int) $member['id'], $candidates);
        foreach ($wanted as $id) {
            if (!in_array($id, $known, true)) {
                throw new RuntimeException('Ein ausgewählter Mitarbeiter kann am gewählten Modell nicht teilnehmen (kein aktives Teammitglied bzw. ohne passende Rolle).');
            }
        }
        return array_values(array_filter(
            $candidates,
            static fn(array $member): bool => in_array((int) $member['id'], $wanted, true)
        ));
    }

    /** Anzahl aller gespeicherten Dienste des Teams; bei Dienstvorhandensein ist das Teammodell gesperrt. */
    public function teamShiftCount(int $teamId): int
    {
        $statement = $this->db->prepare('SELECT COUNT(*) FROM shifts WHERE team_id = :team_id');
        $statement->execute(['team_id' => $teamId]);
        return (int) $statement->fetchColumn();
    }

    /** Gespeichertes Dienstplanmodell des Teams (pending, rotation oder pool). */
    public function teamScheduleModel(int $teamId): string
    {
        return $this->assertActiveTeam($teamId);
    }

    /** Liefert alle sechs aktiven Schichtkräfte – einschließlich einer Person mit Teamleitungsrolle. */
    public function members(int $teamId): array
    {
        $this->assertActiveTeam($teamId);
        $statement = $this->db->prepare(
            "SELECT u.id, u.display_name,
                     MAX(CASE WHEN lead_role.user_id IS NOT NULL THEN 1 ELSE 0 END) AS is_team_lead
              FROM team_memberships tm
              INNER JOIN users u ON u.id = tm.user_id
              LEFT JOIN user_roles lead_role
                ON lead_role.team_id = tm.team_id
               AND lead_role.user_id = tm.user_id
               AND lead_role.role_key = 'team_lead'
              WHERE tm.team_id = :team_id AND tm.is_active = 1 AND u.is_active = 1
              GROUP BY u.id, u.display_name
              ORDER BY u.display_name, u.id"
        );
        $statement->execute(['team_id' => $teamId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Liefert die sechs gespeicherten Rotationsplätze in ihrer festen Reihenfolge. */
    public function slots(int $teamId): array
    {
        $this->assertActiveTeam($teamId);
        $statement = $this->db->prepare(
            "SELECT rs.slot_no, rs.employee_user_id, u.display_name, u.is_active AS user_active, tm.is_active AS membership_active
             FROM rotation_slots rs
             LEFT JOIN users u ON u.id = rs.employee_user_id
             LEFT JOIN team_memberships tm ON tm.team_id = rs.team_id AND tm.user_id = rs.employee_user_id
             WHERE rs.team_id = :team_id
             ORDER BY rs.slot_no"
        );
        $statement->execute(['team_id' => $teamId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Speichert eine vollständige neue Zuordnung.
     * Erst nach vollständiger Validierung werden die bisherigen Plätze ersetzt.
     */
    public function saveSlots(int $teamId, array $slotIds, int $actorId): void
    {
        $this->assertActiveTeam($teamId);
        $ids = array_map('intval', $slotIds);
        if (count($ids) !== 6 || in_array(0, $ids, true) || count(array_unique($ids)) !== 6) {
            throw new RuntimeException('Bitte ordne genau sechs unterschiedliche Mitarbeiter den sechs Rotationsplätzen zu.');
        }

        $valid = $this->db->prepare(
            "SELECT COUNT(*)
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             WHERE tm.team_id = :team_id AND tm.user_id = :user_id
               AND tm.is_active = 1 AND u.is_active = 1"
        );

        foreach ($ids as $id) {
            $valid->execute(['team_id' => $teamId, 'user_id' => $id]);
            if ((int) $valid->fetchColumn() !== 1) {
                throw new RuntimeException('Ein ausgewählter Mitarbeiter ist kein aktives Teammitglied.');
            }
        }

        Database::beginTransaction($this->db);
        try {
            // Löschen und Neuaufbau innerhalb derselben Transaktion erlaubt auch das Vertauschen von Plätzen.
            $delete = $this->db->prepare('DELETE FROM rotation_slots WHERE team_id = :team_id');
            $delete->execute(['team_id' => $teamId]);

            $insert = $this->db->prepare(
                'INSERT INTO rotation_slots (team_id, slot_no, employee_user_id, updated_by)
                 VALUES (:team_id, :slot_no, :employee_id, :actor_id)'
            );
            foreach ($ids as $index => $id) {
                $insert->execute([
                    'team_id' => $teamId,
                    'slot_no' => $index + 1,
                    'employee_id' => $id,
                    'actor_id' => $actorId,
                ]);
            }

            // Rotationsplatzänderungen werden mit dem Namen der handelnden Teamleitung protokolliert.
            $actorQuery = $this->db->prepare('SELECT display_name, email FROM users WHERE id = :actor_id');
            $actorQuery->execute(['actor_id' => $actorId]);
            $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
            if (!$actor) {
                throw new RuntimeException('Die angemeldete Teamleitung wurde nicht gefunden.');
            }
            $audit = $this->db->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, metadata_json)
                 VALUES
                    (:team_id, :actor_id, :actor_name, :actor_email, 'rotation_slots.updated',
                     'rotation_slots', 'six', :metadata)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'metadata' => json_encode(['employee_ids' => $ids], JSON_THROW_ON_ERROR),
            ]);
            Database::commit($this->db);
        } catch (Throwable $exception) {
            if (Database::inTransaction($this->db)) {
                Database::rollBack($this->db);
            }
            throw $exception;
        }
    }

    /**
     * Berechnet eine schreibfreie Vorschau für das gewählte Planungsmodell:
     *  - rotation: feste Sechs-Wochen-Matrix mit Rotationsplätzen,
     *  - block:    tagesgenaue 2-/4-Tage-Blöcke für genau sechs Schichtkräfte,
     *  - pool:     offene Dienste mit Kapazitäts- und Abwesenheitsprüfung.
     * Die Vorschau ist unabhängig vom gespeicherten Teammodell und verändert keine Daten.
     */
    public function preview(
        int $teamId,
        int $year,
        bool $includeProvisional = false,
        string $restVariant = 'current',
        string $model = 'block',
        ?array $employeeIds = null
    ): array {
        $this->assertActiveTeam($teamId);
        if (!in_array($model, self::MODELS, true)) {
            throw new RuntimeException('Das ausgewählte Planungsmodell ist ungültig.');
        }
        if (!in_array($restVariant, ['current', 'hours_24_48'], true)) {
            throw new RuntimeException('Die ausgewählte Ruhezeitvariante ist ungültig.');
        }
        if ($year < 2027 || $year > 2035) {
            throw new RuntimeException('Bitte ein Kalenderjahr zwischen 2027 und 2035 auswählen.');
        }
        if ($model === 'pool') {
            // Im Poolmodell gibt es keine Ruhezeitvarianten; es werden keine Personen fest zugeordnet.
            $restVariant = 'current';
        }

        $result = match ($model) {
            'rotation' => $this->previewRotationModel($teamId, $year, $includeProvisional, $restVariant, $employeeIds),
            'pool' => $this->previewPoolModel($teamId, $year, $includeProvisional, $employeeIds),
            default => $this->previewBlockModel($teamId, $year, $includeProvisional, $restVariant, $employeeIds),
        };
        $result['model'] = $model;

        $existingQuery = $this->db->prepare(
            'SELECT COUNT(*) FROM shifts WHERE team_id = :team_id AND date_value BETWEEN :from_date AND :until_date'
        );
        $existingQuery->execute([
            'team_id' => $teamId,
            'from_date' => sprintf('%04d-01-01', $year),
            'until_date' => sprintf('%04d-12-31', $year),
        ]);
        $result['existing_shift_count'] = (int) $existingQuery->fetchColumn();
        $result['preview_hash'] = hash('sha256', json_encode([
            'model' => $model,
            'employee_ids' => $employeeIds === null ? null : array_values(array_unique(array_map('intval', $employeeIds))),
            'year' => $year,
            'start_week' => $result['selected_start_week'] ?? null,
            'shifts' => $result['shifts'],
            'conflicts' => $result['conflicts'],
            'employee_report' => $result['employee_report'],
            'capacity_summary' => $result['capacity_summary'],
            'multiple_absences' => $result['multiple_absences'],
            'multiple_vacations' => $result['multiple_vacations'],
            'provisional_absence_dates' => $result['provisional_absence_dates'],
            'provisional_warnings' => $result['provisional_warnings'],
            'replacement_count' => $result['replacement_count'] ?? 0,
            'night_credit_percent' => $result['night_credit_percent'] ?? null,
            'include_provisional' => $includeProvisional,
            'rest_variant' => $restVariant,
            'existing_shift_count' => $result['existing_shift_count'],
        ], JSON_THROW_ON_ERROR));
        return $result;
    }

    /**
     * Sechs-Wochen-Rotationsmatrix: prüft sechs Startphasen und liefert die beste.
     * Verwendet die sechs gespeicherten Rotationsplätze.
     */
    private function previewRotationModel(
        int $teamId,
        int $year,
        bool $includeProvisional,
        string $restVariant,
        ?array $employeeIds = null
    ): array {
        $slots = $this->slots($teamId);
        if (count($slots) !== 6) {
            throw new RuntimeException('Bitte zuerst alle sechs Rotationsplätze in der Jahresplanung zuordnen.');
        }
        foreach ($slots as $slot) {
            if ($slot['employee_user_id'] === null || $slot['display_name'] === null
                || (int) $slot['user_active'] !== 1 || (int) $slot['membership_active'] !== 1) {
                throw new RuntimeException('Mindestens ein Rotationsplatz ist keinem aktiven Mitarbeiter zugeordnet.');
            }
        }
        if ($employeeIds !== null) {
            $selected = array_map('intval', $employeeIds);
            foreach ($slots as $slot) {
                if (!in_array((int) $slot['employee_user_id'], $selected, true)) {
                    throw new RuntimeException('Ein Rotationsplatz ist mit einem Mitarbeiter belegt, der nicht für die Berechnung ausgewählt ist.');
                }
            }
        }

        $best = null;
        $bestOffset = 0;
        $alternatives = [];

        // Zuerst werden nur die sechs unveränderten Matrixstarts verglichen.
        // Die teure Blocktausch-Suche läuft anschließend genau einmal für den besten Start.
        for ($offset = 0; $offset < 6; $offset++) {
            $candidate = $this->buildPreview($teamId, $year, $includeProvisional, $slots, $offset, false, $restVariant);
            $alternatives[] = [
                'start_week' => $offset + 1,
                'score' => round($candidate['optimization_score'], 2),
                'conflicts' => count($candidate['conflicts']),
            ];

            if ($best === null
                || $this->compareBlockObjectives(
                    $candidate['optimization']['objective'],
                    $best['optimization']['objective']
                ) < 0
                || ($this->compareBlockObjectives(
                    $candidate['optimization']['objective'],
                    $best['optimization']['objective']
                ) === 0 && $candidate['optimization_score'] < $best['optimization_score'])) {
                $best = $candidate;
                $bestOffset = $offset;
            }
        }

        // Nur den aussichtsreichsten Matrixstart lokal verbessern.
        $best = $this->buildPreview($teamId, $year, $includeProvisional, $slots, $bestOffset, true, $restVariant);
        $alternatives[$bestOffset] = [
            'start_week' => $bestOffset + 1,
            'score' => round($best['optimization_score'], 2),
            'conflicts' => count($best['conflicts']),
        ];
        $best['alternatives'] = $alternatives;

        return $best;
    }

    /**
     * Erstellt die Vorschau des neuen tagesgenauen 2-/4-Tage-Blockmodells.
     * Die vorhandenen Vertragsstunden-, Abwesenheits- und Übernahmeprozesse bleiben erhalten.
     */
    private function previewBlockModel(
        int $teamId,
        int $year,
        bool $includeProvisional,
        string $restVariant,
        ?array $employeeIds = null
    ): array {
        $members = $this->selectParticipants($this->members($teamId), $employeeIds);
        if (count($members) !== 6) {
            throw new RuntimeException('Für das Blockmodell müssen genau sechs Mitarbeiter ausgewählt sein (aktuell ' . count($members) . '). Die Teamleitung nimmt teil, wenn sie ausgewählt ist.');
        }

        $ids = array_map(static fn(array $member): int => (int) $member['id'], $members);
        $contracts = $this->loadContracts($teamId, $ids, $year);
        $absences = $this->loadAbsences($teamId, $year);
        $nightPercent = $this->loadNightCreditPercent($teamId);
        $priorQuery = $this->db->prepare(
            'SELECT employee_user_id, date_value, start_time, end_time, type_code
             FROM shifts
             WHERE team_id = ? AND employee_user_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
               AND date_value BETWEEN ? AND ?
             ORDER BY date_value, start_time'
        );
        $priorQuery->execute(array_merge(
            [$teamId],
            $ids,
            [(new DateTimeImmutable(sprintf('%04d-01-01', $year)))->modify('-7 days')->format('Y-m-d'),
             (new DateTimeImmutable(sprintf('%04d-01-01', $year)))->modify('-1 day')->format('Y-m-d')]
        ));
        $priorShifts = $priorQuery->fetchAll(PDO::FETCH_ASSOC);
        $employees = [];
        $targetMinutes = [];
        $contractMissing = [];

        foreach ($members as $member) {
            $id = (int) $member['id'];
            $history = $contracts[$id] ?? [];
            $annualTarget = $this->targetMinutesForYear($history, $year);
            $weeklyHours = $this->weeklyHoursAt($history, sprintf('%04d-01', $year));
            $employees[] = [
                'id' => $id,
                'name' => (string) $member['display_name'],
                // Jahresdurchschnitt berücksichtigt unterjährige Vertragsänderungen.
                'weekly_hours' => $annualTarget > 0
                    ? $annualTarget / 60 / 52.142857
                    : $weeklyHours,
            ];
            $targetMinutes[$id] = $annualTarget;
            $contractMissing[$id] = $weeklyHours <= 0;
        }

        $generated = (new BlockRosterGenerator())->generate(
            $year,
            $employees,
            $absences,
            $includeProvisional,
            $nightPercent,
            $priorShifts
        );

        $names = [];
        foreach ($members as $member) {
            $names[(int) $member['id']] = (string) $member['display_name'];
        }

        $reportById = [];
        $weekendWork = [];
        foreach ($members as $member) {
            $id = (int) $member['id'];
            $reportById[$id] = [
                'employee_id' => $id,
                'employee_name' => $names[$id],
                'contract_missing' => $contractMissing[$id],
                'weekly_hours' => round($this->weeklyHoursAt($contracts[$id] ?? [], sprintf('%04d-01', $year)), 2),
                'target_hours' => round($targetMinutes[$id] / 60, 1),
                'credited_hours' => 0.0,
                'difference_hours' => 0.0,
                'assignments' => 0,
                'target_workload_units' => 0.0,
                'workload_difference' => 0.0,
                'night_assignments' => 0,
                'duty_blocks' => 0,
                'max_consecutive_days' => 4,
                'min_rest_after_night_hours' => null,
                'free_weekends' => 0,
                'partly_free_weekends' => 0,
                'weekend_exceptions' => [],
                'family_counts' => ['FD' => 0, 'SD' => 0, 'ND' => 0],
            ];
        }

        $totalTargetMinutes = array_sum($targetMinutes);
        $provisionalWarnings = [];
        foreach ($generated['shifts'] as &$shift) {
            $id = (int) $shift['employee_id'];
            $shiftDate = new DateTimeImmutable($shift['date']);
            $weekday = (int) $shiftDate->format('N');
            if ($weekday >= 6 || ($weekday === 5 && $shift['family'] === 'N')) {
                $saturday = $weekday === 7
                    ? $shiftDate->modify('-1 day')->format('Y-m-d')
                    : ($weekday === 5 ? $shiftDate->modify('+1 day')->format('Y-m-d') : $shiftDate->format('Y-m-d'));
                $weekendWork[$id][$saturday][$weekday === 7 ? 'sunday' : ($weekday === 6 ? 'saturday' : 'friday_night')] = true;
            }
            $shift['employee_name'] = $names[$id];
            $shift['base_employee_id'] = $id;
            $shift['is_replacement'] = false;
            $shift['credited_minutes'] = (int) $shift['credited_minutes'];
            $shiftStart = new DateTimeImmutable($shift['date'] . ' ' . $shift['start_time']);
            $shiftEnd = new DateTimeImmutable($shift['date'] . ' ' . $shift['end_time']);
            if ($shiftEnd <= $shiftStart) $shiftEnd = $shiftEnd->modify('+1 day');
            if (!$includeProvisional && $this->isProvisionallyAbsentForShift($absences, $id, $shiftStart, $shiftEnd)) {
                $provisionalWarnings[] = [
                    'date' => $shift['date'],
                    'code' => $shift['code'],
                    'employee_name' => $names[$id],
                    'message' => 'Der zugewiesene Dienst überschneidet sich mit einer vorläufigen Abwesenheit.',
                ];
            }
            $reportById[$id]['assignments']++;
            $reportById[$id]['credited_hours'] += $shift['credited_minutes'] / 60;
            $familyKey = ['F' => 'FD', 'S' => 'SD', 'N' => 'ND'][$shift['family']];
            $reportById[$id]['family_counts'][$familyKey]++;
            if ($shift['family'] === 'N') {
                $reportById[$id]['night_assignments']++;
            }
        }
        unset($shift);

        $weekendSaturdays = $this->listWeekendSaturdays($start = new DateTimeImmutable(sprintf('%04d-01-01', $year)), $end = new DateTimeImmutable(sprintf('%04d-12-31', $year)));
        foreach ($reportById as $id => &$report) {
            $workedWeekends = $weekendWork[$id] ?? [];
            $fullyFree = 0;
            $partlyFree = 0;
            foreach ($weekendSaturdays as $saturday) {
                $daysWorked = $workedWeekends[$saturday] ?? [];
                if ($daysWorked === []) {
                    $fullyFree++;
                } elseif (count($daysWorked) === 1) {
                    $partlyFree++;
                }
            }
            $report['free_weekends'] = $fullyFree;
            $report['partly_free_weekends'] = $partlyFree;
            $report['credited_hours'] = round($report['credited_hours'], 1);
            $report['difference_hours'] = round($report['credited_hours'] - $report['target_hours'], 1);
            $report['target_workload_units'] = $totalTargetMinutes > 0
                ? round(1095 * $targetMinutes[$id] / $totalTargetMinutes, 1)
                : round(1095 / 6, 1);
            $report['workload_difference'] = round($report['assignments'] - $report['target_workload_units'], 1);
            $report['duty_blocks'] = $this->countGeneratedBlocks($generated['shifts'], (int) $id);
        }
        unset($report);

        $start = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        $multipleAbsences = $this->buildAbsenceOverview($absences, $start, $end, $includeProvisional);
        $multipleVacations = $this->buildVacationOverlapOverview($absences, $start, $end, $includeProvisional);
        $provisionalAbsenceDates = $this->buildProvisionalAbsenceOverview($absences, $start, $end);

        $requiredHours = count($generated['shifts']) * 8;
        $capacityHours = $totalTargetMinutes / 60;
        $conflicts = [];

        // Tage, an denen die reguläre Blocksuche keine regelkonforme
        // Besetzung mehr fand, bleiben im Plan sichtbar und werden als
        // Konflikt an die Jahresvorschau/Besetzungsprüfung übergeben.
        foreach (($generated['diagnostics']['forced_days'] ?? []) as $forcedDate) {
            $assignedNames = [];
            foreach ($generated['shifts'] as $generatedShift) {
                if ($generatedShift['date'] === $forcedDate) {
                    $assignedNames[] = $generatedShift['employee_name'];
                }
            }
            $conflicts[] = [
                'date' => $forcedDate,
                'code' => 'Blockmodell',
                'message' => 'Notbesetzung erforderlich: Die regulären Block-/Ruhezeitregeln ließen keine vollständige Folgebesetzung zu. Zugeordnet: '
                    . implode(', ', array_unique($assignedNames))
                    . '. Abwesenheiten und Regelverletzungen bitte in der Besetzungsprüfung kontrollieren.',
                'suggested_substitute' => null,
            ];
        }

        return [
            'year' => $year,
            'selected_start_week' => 1,
            'shifts' => $generated['shifts'],
            'conflicts' => $conflicts,
            'provisional_warnings' => $provisionalWarnings,
            'employee_report' => array_values($reportById),
            'capacity_summary' => [
                'contract_capacity_hours' => round($capacityHours, 1),
                'required_service_hours' => round($requiredHours, 1),
                'reserve_hours' => round($capacityHours - $requiredHours, 1),
                'sufficient' => $capacityHours >= $requiredHours,
            ],
            'multiple_absences' => $multipleAbsences,
            'multiple_vacations' => $multipleVacations,
            'provisional_absence_dates' => $provisionalAbsenceDates,
            'provisional_absences' => $includeProvisional,
            'shift_count' => count($generated['shifts']),
            'replacement_count' => 0,
            'night_credit_percent' => $nightPercent,
            'optimization_score' => round($generated['score'], 2),
            'total_days' => (int) $start->diff($end)->format('%a') + 1,
            'min_rest_hours' => self::MIN_REST_HOURS,
            'rest_variant' => $restVariant,
            'rest_rule_description' => BlockPlanningRules::description(),
            'alternatives' => [[
                'start_week' => 1,
                'score' => round($generated['score'], 2),
                'conflicts' => count($conflicts),
            ]],
            'optimization' => [
                'method' => $generated['diagnostics']['algorithm'],
                'passes' => 1,
                'absence_reassignments' => 0,
                'weekend_balance_moves' => 0,
                'objective' => [],
                'block_exchanges' => 0,
                'diagnostics' => $generated['diagnostics'],
            ],
        ];
    }

    /** Aktive Mitarbeiter mit Mitarbeiterrolle: Nur sie können im Poolmodell offene Dienste übernehmen. */
    private function poolMembers(int $teamId): array
    {
        $statement = $this->db->prepare(
            "SELECT u.id, u.display_name,
                    MAX(CASE WHEN lead_role.user_id IS NOT NULL THEN 1 ELSE 0 END) AS is_team_lead
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             INNER JOIN user_roles emp_role
                ON emp_role.team_id = tm.team_id AND emp_role.user_id = tm.user_id
               AND emp_role.role_key = 'employee'
             LEFT JOIN user_roles lead_role
                ON lead_role.team_id = tm.team_id AND lead_role.user_id = tm.user_id
               AND lead_role.role_key = 'team_lead'
             WHERE tm.team_id = :team_id AND tm.is_active = 1 AND u.is_active = 1
             GROUP BY u.id, u.display_name
             ORDER BY u.display_name, u.id"
        );
        $statement->execute(['team_id' => $teamId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Poolmodell: Es werden keine Personen zugeordnet. Berechnet werden die offenen Dienste des
     * Jahres sowie – auf Basis der Mitarbeiter, ihrer Wochenstunden und Abwesenheiten – die
     * Tage und Monate, an denen die Besetzung nicht gedeckt werden kann.
     */
    private function previewPoolModel(int $teamId, int $year, bool $includeProvisional, ?array $employeeIds = null): array
    {
        $members = $this->selectParticipants($this->poolMembers($teamId), $employeeIds);
        if ($members === []) {
            throw new RuntimeException('Für das Poolmodell wird mindestens ein aktiver Mitarbeiter mit Mitarbeiterrolle benötigt.');
        }
        $ids = array_map(static fn(array $member): int => (int) $member['id'], $members);
        $names = [];
        foreach ($members as $member) {
            $names[(int) $member['id']] = (string) $member['display_name'];
        }
        $contracts = $this->loadContracts($teamId, $ids, $year);
        $absences = $this->loadAbsences($teamId, $year);
        $nightPercent = $this->loadNightCreditPercent($teamId);
        $start = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));

        // Abwesende Personen je Kalendertag (fest; vorläufig nur auf Wunsch).
        $absentByDay = [];
        $absenceDays = array_fill_keys($ids, 0);
        foreach ($absences as $absence) {
            $id = (int) $absence['employee_user_id'];
            if (!isset($names[$id])
                || ($absence['absence_status'] !== 'fest' && !$includeProvisional)) {
                continue;
            }
            $from = max($start, new DateTimeImmutable($absence['start_date']));
            $to = min($end, new DateTimeImmutable($absence['end_date']));
            for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
                $key = $day->format('Y-m-d');
                if (!isset($absentByDay[$key][$id])) {
                    $absentByDay[$key][$id] = true;
                    $absenceDays[$id]++;
                }
            }
        }

        $types = [
            'FD' => ['Frühdienst', '06:00:00', '14:00:00', 'F'],
            'SD' => ['Spätdienst', '14:00:00', '22:00:00', 'S'],
            'ND' => ['Nachtdienst', '22:00:00', '06:00:00', 'N'],
            'FD-WE' => ['Frühdienst Wochenende', '06:00:00', '14:00:00', 'F'],
            'SD-WE' => ['Spätdienst Wochenende', '14:00:00', '22:00:00', 'S'],
            'ND-WE' => ['Nachtdienst Wochenende', '22:00:00', '06:00:00', 'N'],
        ];

        $shifts = [];
        $conflicts = [];
        $run = null; // zusammenhängende Tage mit gleicher, unzureichender Verfügbarkeit
        $headcount = count($ids);
        $totalDays = (int) $start->diff($end)->format('%a') + 1;
        for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
            $key = $day->format('Y-m-d');
            $codes = (int) $day->format('N') >= 6 ? ['FD-WE', 'SD-WE', 'ND-WE'] : ['FD', 'SD', 'ND'];
            foreach ($codes as $code) {
                [$typeName, $startTime, $endTime, $family] = $types[$code];
                $shifts[] = [
                    'date' => $key,
                    'code' => $code,
                    'family' => $family,
                    'type_name' => $typeName,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'employee_id' => null,
                    'employee_name' => null,
                    'is_open' => true,
                    'credited_minutes' => 0,
                ];
            }

            $available = $headcount - count($absentByDay[$key] ?? []);
            if ($available < 3) {
                if ($run !== null && $run['available'] === $available) {
                    $run['end'] = $key;
                } else {
                    if ($run !== null) {
                        $conflicts[] = $this->poolCoverageConflict($run);
                    }
                    $run = ['start' => $key, 'end' => $key, 'available' => $available, 'headcount' => $headcount];
                }
            } elseif ($run !== null) {
                $conflicts[] = $this->poolCoverageConflict($run);
                $run = null;
            }
        }
        if ($run !== null) {
            $conflicts[] = $this->poolCoverageConflict($run);
        }

        // Monatliche Kapazitätsprüfung anhand der vertraglichen Wochenstunden abzüglich Abwesenheiten.
        $monthNames = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli',
            'August', 'September', 'Oktober', 'November', 'Dezember'];
        for ($month = 1; $month <= 12; $month++) {
            $monthStart = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
            $daysInMonth = (int) $monthStart->format('t');
            $capacity = 0.0;
            foreach ($ids as $id) {
                $absentDays = 0;
                for ($d = 0; $d < $daysInMonth; $d++) {
                    if (isset($absentByDay[$monthStart->modify('+' . $d . ' days')->format('Y-m-d')][$id])) {
                        $absentDays++;
                    }
                }
                $weekly = $this->weeklyHoursAt($contracts[$id] ?? [], $monthStart->format('Y-m'));
                $capacity += $weekly * ($daysInMonth - $absentDays) / 7;
            }
            $required = $daysInMonth * 24.0;
            if ($capacity + 0.05 < $required) {
                $conflicts[] = [
                    'date' => $monthStart->format('Y-m-d'),
                    'code' => 'Pool-Kapazität',
                    'message' => 'Im ' . $monthNames[$month] . ' stehen vertraglich nur '
                        . round($capacity, 1) . ' Stunden zur Verfügung; der Dienstbedarf beträgt '
                        . round($required, 1) . ' Stunden (Fehlbetrag ' . round($required - $capacity, 1) . ' Stunden).',
                    'suggested_substitute' => null,
                ];
            }
        }
        usort($conflicts, static fn(array $a, array $b): int => strcmp($a['date'], $b['date']));

        $targetMinutes = [];
        $weeklyAtStart = [];
        $contractMissing = [];
        foreach ($ids as $id) {
            $history = $contracts[$id] ?? [];
            $targetMinutes[$id] = $this->targetMinutesForYear($history, $year);
            $weeklyAtStart[$id] = $this->weeklyHoursAt($history, sprintf('%04d-01', $year));
            $contractMissing[$id] = $weeklyAtStart[$id] <= 0;
        }
        $totalTargetMinutes = array_sum($targetMinutes);
        $dutyTotal = count($shifts);
        $weightSum = 0.0;
        $weights = [];
        foreach ($ids as $id) {
            $weights[$id] = $weeklyAtStart[$id] * max(0, $totalDays - $absenceDays[$id]);
            $weightSum += $weights[$id];
        }

        $report = [];
        foreach ($ids as $id) {
            $report[] = [
                'employee_id' => $id,
                'employee_name' => $names[$id],
                'contract_missing' => $contractMissing[$id],
                'weekly_hours' => round($weeklyAtStart[$id], 2),
                'target_hours' => round($targetMinutes[$id] / 60, 1),
                'credited_hours' => 0.0,
                'difference_hours' => 0.0,
                'assignments' => 0,
                'target_workload_units' => $totalTargetMinutes > 0
                    ? round($dutyTotal * $targetMinutes[$id] / $totalTargetMinutes, 1)
                    : round($dutyTotal / $headcount, 1),
                'workload_difference' => 0.0,
                'absence_days' => $absenceDays[$id],
                'fair_share_duties' => $weightSum > 0
                    ? round($dutyTotal * $weights[$id] / $weightSum, 1)
                    : round($dutyTotal / $headcount, 1),
                'night_assignments' => 0,
                'duty_blocks' => 0,
                'max_consecutive_days' => 0,
                'min_rest_after_night_hours' => null,
                'free_weekends' => 0,
                'partly_free_weekends' => 0,
                'weekend_exceptions' => [],
                'family_counts' => ['FD' => 0, 'SD' => 0, 'ND' => 0],
            ];
        }

        $requiredHours = $dutyTotal * 8;
        $capacityHours = $totalTargetMinutes / 60;
        return [
            'year' => $year,
            'selected_start_week' => 1,
            'shifts' => $shifts,
            'conflicts' => $conflicts,
            'provisional_warnings' => [],
            'employee_report' => $report,
            'capacity_summary' => [
                'contract_capacity_hours' => round($capacityHours, 1),
                'required_service_hours' => round($requiredHours, 1),
                'reserve_hours' => round($capacityHours - $requiredHours, 1),
                'sufficient' => $capacityHours >= $requiredHours,
            ],
            'multiple_absences' => $this->buildAbsenceOverview($absences, $start, $end, $includeProvisional),
            'multiple_vacations' => $this->buildVacationOverlapOverview($absences, $start, $end, $includeProvisional),
            'provisional_absence_dates' => $this->buildProvisionalAbsenceOverview($absences, $start, $end),
            'provisional_absences' => $includeProvisional,
            'shift_count' => $dutyTotal,
            'replacement_count' => 0,
            'night_credit_percent' => $nightPercent,
            'optimization_score' => 0.0,
            'total_days' => $totalDays,
            'min_rest_hours' => self::MIN_REST_HOURS,
            'rest_variant' => 'current',
            'rest_rule_description' => 'Poolmodell: Es werden keine Personen fest zugeordnet; Ruhezeiten und Abwesenheiten prüft das System erst, wenn ein Mitarbeiter einen offenen Dienst übernimmt.',
            'alternatives' => [],
            'optimization' => [
                'method' => 'pool_capacity_check',
                'passes' => 0,
                'absence_reassignments' => 0,
                'weekend_balance_moves' => 0,
                'objective' => [],
                'block_exchanges' => 0,
            ],
        ];
    }

    /** Formuliert einen Besetzungskonflikt für einen zusammenhängenden Zeitraum im Poolmodell. */
    private function poolCoverageConflict(array $run): array
    {
        $from = (new DateTimeImmutable($run['start']))->format('d.m.Y');
        $until = (new DateTimeImmutable($run['end']))->format('d.m.Y');
        $period = $run['start'] === $run['end'] ? 'Am ' . $from : 'Vom ' . $from . ' bis ' . $until;
        return [
            'date' => $run['start'],
            'code' => 'Pool-Besetzung',
            'message' => $period . ' sind nur ' . $run['available'] . ' von ' . $run['headcount']
                . ' Mitarbeitern verfügbar; für Früh-, Spät- und Nachtdienst werden täglich drei benötigt. '
                . 'Mindestens ' . (3 - $run['available']) . ' Dienst(e) pro Tag können nicht übernommen werden.',
            'suggested_substitute' => null,
        ];
    }

    /** Zählt zusammenhängende Schichtblöcke pro Mitarbeiter aus dem erzeugten Plan. */
    private function countGeneratedBlocks(array $shifts, int $employeeId): int
    {
        $items = array_values(array_filter(
            $shifts,
            static fn(array $shift): bool => (int) $shift['employee_id'] === $employeeId
        ));
        usort($items, static fn(array $a, array $b): int => strcmp($a['date'], $b['date']));
        $blocks = 0;
        $previous = null;
        foreach ($items as $item) {
            $date = new DateTimeImmutable($item['date']);
            if ($previous === null
                || $previous['family'] !== $item['family']
                || (new DateTimeImmutable($previous['date']))->modify('+1 day')->format('Y-m-d') !== $item['date']) {
                $blocks++;
            }
            $previous = $item;
        }
        return $blocks;
    }

    /** Berechnet einen einzelnen Matrixstart und bewertet Besetzung und Verteilung. */
    /**
     * Erstellt den Jahresplan aus vollständigen Wochenblöcken.
     *
     * Ausgangspunkt ist die Sechs-Wochen-Matrix. Abwesenheitskonflikte werden
     * zuerst durch die Umverteilung vollständiger Wochenblöcke reduziert; danach
     * verbessert eine lokale Blocktausch-Suche die übrige Verteilung. Nach jeder
     * Änderung wird der gesamte Jahresplan erneut geprüft.
     */
    private function buildPreview(
        int $teamId,
        int $year,
        bool $includeProvisional,
        array $slots,
        int $weekOffset,
        bool $runOptimization = true,
        string $restVariant = 'current'
    ): array {
        $start = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        $anchor = new DateTimeImmutable('2026-12-28');
        $ids = array_map(static fn(array $slot): int => (int) $slot['employee_user_id'], $slots);
        $people = [];
        foreach ($slots as $slot) {
            $id = (int) $slot['employee_user_id'];
            $people[$id] = [
                'id' => $id,
                'name' => (string) $slot['display_name'],
                'credited_minutes' => 0,
                'assignments' => 0,
                'night_assignments' => 0,
                'blocks' => 0,
                'dates' => [],
                'weekends' => [],
                'last_shift' => null,
                'last_end' => null,
                'min_rest_after_night' => null,
                'max_consecutive_days' => 0,
                'current_consecutive_days' => 0,
                'last_duty_date' => null,
                'family_counts' => ['FD' => 0, 'SD' => 0, 'ND' => 0],
            ];
        }

        $contracts = $this->loadContracts($teamId, $ids, $year);
        $this->seedPriorAssignments($teamId, $ids, $start, $people);
        $absences = $this->loadAbsences($teamId, $year);
        $nightPercent = $this->loadNightCreditPercent($teamId);
        $nightCreditMinutes = (int) round(480 * $nightPercent / 100);

        // Jede Kalenderwoche erhält genau sechs vollständige Blöcke, je einen pro Mitarbeiter.
        $weekAssignments = [];
        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $monday = $date->modify('-' . ((int) $date->format('N') - 1) . ' days')->format('Y-m-d');
            if (isset($weekAssignments[$monday])) {
                continue;
            }
            $daysFromAnchor = (int) $anchor->diff(new DateTimeImmutable($monday))->format('%r%a');
            $matrixWeek = (int) floor($daysFromAnchor / 7);
            $row = YearPlanningRules::matrixRow($matrixWeek, $weekOffset);
            $assignment = [];
            foreach ($row as $slotIndex => $code) {
                $assignment[$code] = $ids[$slotIndex];
            }
            $weekAssignments[$monday] = $assignment;
        }
        ksort($weekAssignments);

        // Lokale Suche: nur ganze Blöcke tauschen. Feste Abwesenheiten (und bei
        // aktivierter Auswahl auch vorläufige Abwesenheiten) haben Vorrang vor allen
        // Verteilungszielen. Erst wenn die Abwesenheitskonflikte minimiert sind,
        // folgen Belastung, Ruhezeiten und freie Wochenenden.
        $current = $this->evaluateBlockPlan(
            $weekAssignments, $start, $end, $anchor, $weekOffset, $people,
            $absences, $includeProvisional, $nightCreditMinutes, $contracts, $year, $restVariant
        );

        // Feste Abwesenheiten werden zuerst durch die Umverteilung ganzer Blöcke
        // auf andere Rotationsmitglieder beseitigt. Anders als ein reiner Tausch
        // erlaubt dieser Schritt ausdrücklich auch zwei Blöcke für eine Person
        // und keinen Block für eine andere Person in derselben Matrixwoche.
        $absenceReassignments = 0;
        if ($runOptimization) {
            // Die sechs Startphasen werden zunächst kostengünstig unverändert verglichen.
            // Die aufwendige Abwesenheits-Umverteilung läuft nur für den ausgewählten Start.
            $absenceOptimization = $this->optimizeAbsenceAssignments(
                $weekAssignments, $current, $start, $end, $anchor, $weekOffset, $people,
                $absences, $includeProvisional, $nightCreditMinutes, $contracts, $year, $restVariant
            );
            $weekAssignments = $absenceOptimization['assignments'];
            $current = $absenceOptimization['evaluation'];
            $absenceReassignments = $absenceOptimization['moves'];
        }

        $passes = 0;
        // Die Suche läuft nur für den zuvor ausgewählten Start und nur einen Durchlauf.
        // So bleibt die Jahresvorschau auch auf einfachem PHP-Webhosting ausführbar.
        $maxPasses = $runOptimization ? 1 : 0;
        $changed = true;
        while ($changed && $passes < $maxPasses) {
            $changed = false;
            $passes++;
            foreach (array_keys($weekAssignments) as $weekKey) {
                $codes = array_keys($weekAssignments[$weekKey]);
                for ($i = 0; $i < count($codes); $i++) {
                    for ($j = $i + 1; $j < count($codes); $j++) {
                        $codeA = $codes[$i];
                        $codeB = $codes[$j];
                        $candidateAssignments = $weekAssignments;
                        $employeeA = $candidateAssignments[$weekKey][$codeA];
                        $candidateAssignments[$weekKey][$codeA] = $candidateAssignments[$weekKey][$codeB];
                        $candidateAssignments[$weekKey][$codeB] = $employeeA;
                        $candidate = $this->evaluateBlockPlan(
                            $candidateAssignments, $start, $end, $anchor, $weekOffset, $people,
                            $absences, $includeProvisional, $nightCreditMinutes, $contracts, $year, $restVariant
                        );
                        // Die Wochenend-Mindestgrenze bleibt ein Optimierungsziel,
                        // darf aber eine Verringerung von Abwesenheitskonflikten nicht blockieren.
                        // Die lexikografische Bewertung priorisiert Abwesenheiten ausdrücklich.
                        if ($this->compareBlockObjectives($candidate['objective'], $current['objective']) < 0) {
                            $weekAssignments = $candidateAssignments;
                            $current = $candidate;
                            $changed = true;
                        }
                    }
                }
            }
        }

        // Wochenendblöcke werden über das ganze Jahr hinweg verteilt.
        // Maßstab ist dabei der Vertragsumfang: Beschäftigte mit mehr Wochenstunden
        // übernehmen anteilig mehr Wochenendblöcke als Beschäftigte mit Teilzeit.
        // Jede Änderung wird weiterhin gegen den vollständigen Jahresplan geprüft.
        $weekendBalanceMoves = 0;
        if ($runOptimization) {
            for ($balancePass = 0; $balancePass < 6; $balancePass++) {
                $weekendLoads = [];
                $contractTargets = [];
                $totalContractTarget = 0.0;
                foreach ($current['people'] as $employeeId => $person) {
                    $weekendLoads[(int) $employeeId] = count($person['weekends']);
                    $target = (float) $this->targetMinutesForYear($contracts[$employeeId] ?? [], $year);
                    $contractTargets[(int) $employeeId] = $target;
                    $totalContractTarget += $target;
                }
                if (count($weekendLoads) < 2) {
                    break;
                }

                // Alle sinnvollen Paarungen berücksichtigen, nicht nur den
                // Mitarbeiter mit dem absoluten Maximum und Minimum.
                $employeeIds = array_keys($weekendLoads);
                $bestAssignments = null;
                $bestEvaluation = null;
                foreach ($employeeIds as $fromEmployee) {
                    foreach ($employeeIds as $toEmployee) {
                        if ($fromEmployee === $toEmployee) {
                            continue;
                        }
                        $fromShare = $totalContractTarget > 0
                            ? $contractTargets[$fromEmployee] / $totalContractTarget
                            : 1 / count($employeeIds);
                        $toShare = $totalContractTarget > 0
                            ? $contractTargets[$toEmployee] / $totalContractTarget
                            : 1 / count($employeeIds);
                        $fromLoad = $weekendLoads[$fromEmployee] / max(0.0001, $fromShare);
                        $toLoad = $weekendLoads[$toEmployee] / max(0.0001, $toShare);

                        // Nur von relativ stärker zu relativ schwächer belasteten
                        // Mitarbeitern übertragen.
                        if ($fromLoad <= $toLoad) {
                            continue;
                        }

                        $candidateWeeks = [];
                        foreach ($weekAssignments as $weekKey => $assignment) {
                            $fromCode = null;
                            $recipientAlreadyWorks = false;
                            foreach (['FD-WE', 'SD-WE', 'ND-WE'] as $weekendCode) {
                                $assignedEmployee = $assignment[$weekendCode] ?? null;
                                if (!is_array($assignedEmployee) && (int) $assignedEmployee === (int) $fromEmployee) {
                                    $fromCode = $weekendCode;
                                }
                                if (!is_array($assignedEmployee) && (int) $assignedEmployee === (int) $toEmployee) {
                                    $recipientAlreadyWorks = true;
                                }
                            }
                            if ($fromCode !== null && !$recipientAlreadyWorks) {
                                $candidateWeeks[] = [$weekKey, $fromCode];
                            }
                        }

                        // Über das Jahr verteilte Stichprobe statt einer Beschränkung
                        // auf die ersten Wochen; so werden Urlaube und Ruhezeiten
                        // in unterschiedlichen Jahresabschnitten mitgeprüft.
                        $candidateCount = count($candidateWeeks);
                        if ($candidateCount > 8) {
                            $sampled = [];
                            for ($sample = 0; $sample < 8; $sample++) {
                                $sampleIndex = (int) round($sample * ($candidateCount - 1) / 7);
                                $sampled[$sampleIndex] = $candidateWeeks[$sampleIndex];
                            }
                            $candidateWeeks = array_values($sampled);
                        }

                        foreach ($candidateWeeks as [$weekKey, $weekendCode]) {
                            $candidateAssignments = $weekAssignments;
                            $candidateAssignments[$weekKey][$weekendCode] = (int) $toEmployee;
                            $candidateEvaluation = $this->evaluateBlockPlan(
                                $candidateAssignments, $start, $end, $anchor, $weekOffset, $people,
                                $absences, $includeProvisional, $nightCreditMinutes, $contracts, $year, $restVariant
                            );

                            // Harte Abwesenheits- und Ruhezeitziele sowie die
                            // proportionale Gesamtbelastung bleiben vorrangig.
                            if ($candidateEvaluation['objective'][6] >= $current['objective'][6]
                                || $this->compareBlockObjectives(
                                    $candidateEvaluation['objective'],
                                    $current['objective']
                                ) >= 0) {
                                continue;
                            }
                            if ($bestEvaluation === null
                                || $this->compareBlockObjectives(
                                    $candidateEvaluation['objective'],
                                    $bestEvaluation['objective']
                                ) < 0) {
                                $bestAssignments = $candidateAssignments;
                                $bestEvaluation = $candidateEvaluation;
                            }
                        }
                    }
                }

                if ($bestAssignments === null || $bestEvaluation === null) {
                    break;
                }
                $weekAssignments = $bestAssignments;
                $current = $bestEvaluation;
                $weekendBalanceMoves++;
            }
        }

        $shifts = $current['shifts'];
        $conflicts = $current['conflicts'];
        $provisionalWarnings = $current['provisional_warnings'];
        $report = [];
        $totalContractMinutes = 0;
        $weekendSaturdays = $this->listWeekendSaturdays($start, $end);
        $weekendCycles = $this->listSixWeekWeekendCycles($start, $end);
        $optimizationScore = $this->objectiveAsScore($current['objective']);
        $totalWorkloadUnits = array_sum(array_map(
            static fn(array $person): int => (int) $person['assignments'],
            $current['people']
        ));
        $totalContractTargetMinutes = 0;
        foreach ($people as $id => $_person) {
            $totalContractTargetMinutes += $this->targetMinutesForYear($contracts[$id] ?? [], $year);
        }
        foreach ($people as $id => $person) {
            $person = $current['people'][$id];
            $targetMinutes = $this->targetMinutesForYear($contracts[$id] ?? [], $year);
            $totalContractMinutes += $targetMinutes;
            $workloadShare = $totalContractTargetMinutes > 0
                ? $targetMinutes / $totalContractTargetMinutes
                : 1 / max(1, count($people));
            $targetWorkloadUnits = $totalWorkloadUnits * $workloadShare;
            $freeWeekends = 0;
            $partlyFreeWeekends = 0;
            foreach ($weekendSaturdays as $saturday) {
                $weekend = $person['weekends'][$this->weekendKey($saturday)] ?? null;
                if ($weekend === null) {
                    $freeWeekends++;
                } elseif (!$weekend['friday'] || !$weekend['saturday'] || !$weekend['sunday']) {
                    $partlyFreeWeekends++;
                }
            }

            // Freie Wochenenden werden je vollständigem Sechs-Wochen-Zyklus bewertet,
            // passend zur Rotationsperiode (nicht fälschlich als Monatsquote).
            $weekendExceptions = [];
            foreach ($weekendCycles as $cycleIndex => $cycleWeekends) {
                $worked = 0;
                foreach ($cycleWeekends as $saturday) {
                    if (isset($person['weekends'][$this->weekendKey($saturday)])) {
                        $worked++;
                    }
                }
                $free = count($cycleWeekends) - $worked;
                if ($free < 2) {
                    $weekendExceptions[] = [
                        'period' => 'Zyklus ' . ($cycleIndex + 1),
                        'free_weekends' => $free,
                        'note' => 'Weniger als zwei vollständig freie Wochenenden im Sechs-Wochen-Zyklus.',
                    ];
                }
            }
            $report[] = [
                'employee_id' => $id,
                'employee_name' => $person['name'],
                'contract_missing' => $this->weeklyHoursAt($contracts[$id] ?? [], sprintf('%04d-01', $year)) <= 0,
                'weekly_hours' => $this->weeklyHoursAt($contracts[$id] ?? [], $year . '-01'),
                'target_hours' => round($targetMinutes / 60, 1),
                'credited_hours' => round($person['credited_minutes'] / 60, 1),
                'difference_hours' => round(($person['credited_minutes'] - $targetMinutes) / 60, 1),
                'assignments' => $person['assignments'],
                'target_workload_units' => round($targetWorkloadUnits, 1),
                'workload_difference' => round($person['assignments'] - $targetWorkloadUnits, 1),
                'night_assignments' => $person['night_assignments'],
                'duty_blocks' => $person['blocks'],
                'max_consecutive_days' => $person['max_consecutive_days'],
                'min_rest_after_night_hours' => $person['min_rest_after_night'] === null
                    ? null : round($person['min_rest_after_night'], 1),
                'free_weekends' => $freeWeekends,
                'partly_free_weekends' => $partlyFreeWeekends,
                'weekend_exceptions' => $weekendExceptions,
                'family_counts' => $person['family_counts'],
            ];
        }

        // Prüft nur die Gesamtdeckung: Vertragsstunden werden ausdrücklich nicht
        // proportional auf einzelne Mitarbeiter oder Schichtarten verteilt.
        // Für die Besetzung zählt die reale Dauer jeder Schicht (8 Stunden),
        // nicht die reduzierte ND-Gutschrift.
        $requiredServiceMinutes = count($shifts) * 480;
        $capacitySummary = [
            'contract_capacity_hours' => round($totalContractMinutes / 60, 1),
            'required_service_hours' => round($requiredServiceMinutes / 60, 1),
            'reserve_hours' => round(($totalContractMinutes - $requiredServiceMinutes) / 60, 1),
            'sufficient' => $totalContractMinutes >= $requiredServiceMinutes,
        ];

        $multipleAbsences = $this->buildAbsenceOverview($absences, $start, $end, $includeProvisional);
        $multipleVacations = $this->buildVacationOverlapOverview($absences, $start, $end, $includeProvisional);
        $provisionalAbsenceDates = $this->buildProvisionalAbsenceOverview($absences, $start, $end);
        return [
            'year' => $year,
            'selected_start_week' => $weekOffset + 1,
            'shifts' => $shifts,
            'conflicts' => $conflicts,
            'provisional_warnings' => $provisionalWarnings,
            'employee_report' => $report,
            'capacity_summary' => $capacitySummary,
            'multiple_absences' => $multipleAbsences,
            'multiple_vacations' => $multipleVacations,
            'provisional_absence_dates' => $provisionalAbsenceDates,
            'provisional_absences' => $includeProvisional,
            'shift_count' => count($shifts),
            'replacement_count' => $current['replacement_count'],
            'night_credit_percent' => $nightPercent,
            'optimization_score' => $optimizationScore,
            'total_days' => (int) $start->diff($end)->format('%a') + 1,
            'min_rest_hours' => self::MIN_REST_HOURS,
            'rest_variant' => $restVariant,
            'rest_rule_description' => $restVariant === 'hours_24_48'
                ? 'Mindestens 24 Stunden nach Früh-/Spätdienst und 48 Stunden nach Nachtdienst.'
                : 'Bisherige Regel: ein vollständiger freier Kalendertag nach Früh-/Spätdienst und zwei nach Nachtdienst.',
            'optimization' => [
                'method' => 'whole_block_reassignment_exchange_and_weekend_balance',
                'passes' => $passes,
                'absence_reassignments' => $absenceReassignments,
                'weekend_balance_moves' => $weekendBalanceMoves,
                'objective' => $current['objective'],
                'block_exchanges' => $current['exchange_count'],
            ],
        ];
    }

    /**
     * Verteilt abwesenheitsbedingt betroffene vollständige Dienstblöcke neu.
     *
     * Die normale Rotationsmatrix weist jedem Mitarbeiter genau einen Block pro
     * Woche zu. Bei Abwesenheiten können ganze Blöcke umverteilt oder Werktags-
     * blöcke (Montag bis Donnerstag) in zwei zusammenhängende Zweiergruppen
     * geteilt werden. Wochenendblöcke bleiben ungeteilt. Es werden nur Änderungen
     * akzeptiert, die die Zahl der festen (und optional aktivierten vorläufigen)
     * Abwesenheitskonflikte tatsächlich verringern. Die übrigen Optimierungsziele
     * bewertet evaluateBlockPlan() in der festgelegten Reihenfolge.
     */
    private function optimizeAbsenceAssignments(
        array $weekAssignments,
        array $current,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        DateTimeImmutable $anchor,
        int $weekOffset,
        array $peopleTemplate,
        array $absences,
        bool $includeProvisional,
        int $nightCreditMinutes,
        array $contracts,
        int $year,
        string $restVariant
    ): array {
        // Betroffene Blöcke einmalig aus der aktuellen Bewertung sammeln.
        // Ein Block kann mehrere tägliche Konflikte erzeugen und wird deshalb dedupliziert.
        $affectedBlocks = [];
        foreach ($current['conflicts'] as $conflict) {
            if (!str_contains((string) ($conflict['message'] ?? ''), 'Abwesenheit')) {
                continue;
            }
            $conflictDate = new DateTimeImmutable((string) $conflict['date']);
            $monday = $conflictDate
                ->modify('-' . ((int) $conflictDate->format('N') - 1) . ' days')
                ->format('Y-m-d');
            $code = (string) $conflict['code'];
            if (isset($weekAssignments[$monday][$code])) {
                $affectedBlocks[$monday . '|' . $code] = [$monday, $code];
            }
        }

        $moves = 0;
        // Jeder betroffene Block wird höchstens einmal neu zugeordnet. Das hält
        // die Zahl der vollständigen Jahresbewertungen auf maximal 30 pro Blockwoche
        // (sechs Blöcke, fünf Alternativen) und ist damit hostingfreundlicher als
        // eine wiederholte globale Suche über alle bereits geprüften Blöcke.
        foreach ($affectedBlocks as [$weekKey, $code]) {
            // Ein Block kann wegen einer beliebigen Teilüberschneidung noch Konflikte
            // enthalten, obwohl die erste Umverteilung bereits einige Tage entlastet hat.
            // Deshalb wird derselbe Block bei Bedarf mehrfach weitergegeben, bis keine
            // Verbesserung mehr möglich ist. Jede akzeptierte Änderung senkt strikt die
            // Gesamtzahl der Abwesenheitskonflikte; dadurch entstehen keine Tauschschleifen.
            $attempts = 0;
            $maxAttempts = count($peopleTemplate) - 1;

            while ($attempts < $maxAttempts) {
                // Bereits geteilte 2+2-Zuordnungen werden nicht erneut als Ganzes umverteilt.
                $currentAssignment = $weekAssignments[$weekKey][$code];
                if (is_array($currentAssignment)) {
                    break;
                }
                $currentEmployee = (int) $currentAssignment;

                // Frühere Umverteilungen können den Konflikt bereits vollständig beseitigt haben.
                $stillConflicted = false;
                foreach ($current['conflicts'] as $conflict) {
                    if (!str_contains((string) ($conflict['message'] ?? ''), 'Abwesenheit')
                        || (string) $conflict['code'] !== $code) {
                        continue;
                    }
                    $conflictDate = new DateTimeImmutable((string) $conflict['date']);
                    $conflictMonday = $conflictDate
                        ->modify('-' . ((int) $conflictDate->format('N') - 1) . ' days')
                        ->format('Y-m-d');
                    if ($conflictMonday === $weekKey) {
                        $stillConflicted = true;
                        break;
                    }
                }
                if (!$stillConflicted) {
                    break;
                }

                $bestAssignments = null;
                $bestEvaluation = null;
                foreach (array_keys($peopleTemplate) as $candidateEmployee) {
                    $candidateEmployee = (int) $candidateEmployee;
                    if ($candidateEmployee === $currentEmployee) {
                        continue;
                    }

                    // Einzelne vollständige Blöcke dürfen auf bereits belastete
                    // Mitarbeiter wechseln; die Rotationsplätze bleiben unverändert.
                    // Die Abwesenheitsprüfung erfolgt anhand der tatsächlichen Tages-
                    // und Schichtintervalle, nicht anhand eines pauschalen Monatswertes.
                    $candidateAssignments = $weekAssignments;
                    $candidateAssignments[$weekKey][$code] = $candidateEmployee;
                    $candidateEvaluation = $this->evaluateBlockPlan(
                        $candidateAssignments, $start, $end, $anchor, $weekOffset, $peopleTemplate,
                        $absences, $includeProvisional, $nightCreditMinutes, $contracts, $year, $restVariant
                    );

                    // Nur eine echte Verringerung der Abwesenheitskonflikte zählt.
                    if ($candidateEvaluation['objective'][0] >= $current['objective'][0]) {
                        continue;
                    }
                    if ($bestEvaluation === null
                        || $this->compareBlockObjectives(
                            $candidateEvaluation['objective'],
                            $bestEvaluation['objective']
                        ) < 0) {
                        $bestAssignments = $candidateAssignments;
                        $bestEvaluation = $candidateEvaluation;
                    }
                }

                // Werktagsblöcke (Montag bis Donnerstag) können bei längeren
                // Abwesenheiten in zwei zusammenhängende Zweiergruppen geteilt
                // werden. Wochenendblöcke bleiben ausdrücklich ungeteilt.
                if (!str_ends_with($code, '-WE')) {
                    $blockDates = [];
                    for ($day = 0; $day < 4; $day++) {
                        $date = (new DateTimeImmutable($weekKey))->modify('+' . $day . ' days');
                        if ($date >= $start && $date <= $end) {
                            $blockDates[] = $date->format('Y-m-d');
                        }
                    }

                    if (count($blockDates) === 4) {
                        foreach (array_keys($peopleTemplate) as $candidateEmployee) {
                            $candidateEmployee = (int) $candidateEmployee;
                            if ($candidateEmployee === $currentEmployee) {
                                continue;
                            }

                            // Beide Aufteilungen prüfen: Rückkehr nach zwei Tagen
                            // oder Abwesenheit in den ersten beiden Tagen.
                            foreach ([true, false] as $currentTakesFirstHalf) {
                                $splitAssignment = $weekAssignments;
                                $splitAssignment[$weekKey][$code] = [];
                                foreach ($blockDates as $index => $dateKey) {
                                    $keepCurrent = ($index < 2) === $currentTakesFirstHalf;
                                    $splitAssignment[$weekKey][$code][$dateKey] = $keepCurrent
                                        ? $currentEmployee
                                        : $candidateEmployee;
                                }

                                $splitEvaluation = $this->evaluateBlockPlan(
                                    $splitAssignment, $start, $end, $anchor, $weekOffset, $peopleTemplate,
                                    $absences, $includeProvisional, $nightCreditMinutes, $contracts, $year, $restVariant
                                );
                                if ($splitEvaluation['objective'][0] >= $current['objective'][0]) {
                                    continue;
                                }
                                if ($bestEvaluation === null
                                    || $this->compareBlockObjectives(
                                        $splitEvaluation['objective'],
                                        $bestEvaluation['objective']
                                    ) < 0) {
                                    $bestAssignments = $splitAssignment;
                                    $bestEvaluation = $splitEvaluation;
                                }
                            }
                        }
                    }
                }

                if ($bestEvaluation === null || $bestAssignments === null) {
                    // Kein anderer Mitarbeiter kann diesen Block weiter konfliktärmer übernehmen.
                    break;
                }

                $weekAssignments = $bestAssignments;
                $current = $bestEvaluation;
                $moves++;
                $attempts++;
            }
        }

        return [
            'assignments' => $weekAssignments,
            'evaluation' => $current,
            'moves' => $moves,
        ];
    }

    /**
     * Baut und prüft einen kompletten Jahresplan aus Wochenblock-Zuordnungen.
     * Die Prüfung erfolgt je Mitarbeiter chronologisch über alle Blockgrenzen.
     */
    private function evaluateBlockPlan(
        array $weekAssignments,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        DateTimeImmutable $anchor,
        int $weekOffset,
        array $peopleTemplate,
        array $absences,
        bool $includeProvisional,
        int $nightCreditMinutes,
        array $contracts,
        int $year,
        string $restVariant = 'current'
    ): array {
        $people = $peopleTemplate;
        $intervalsByEmployee = [];
        $shifts = [];
        $provisionalWarnings = [];
        $conflicts = [];
        $changedBlockAssignments = 0;
        $baseAssignments = [];

        foreach ($weekAssignments as $monday => $assignment) {
            $daysFromAnchor = (int) $anchor->diff(new DateTimeImmutable($monday))->format('%r%a');
            $matrixWeek = (int) floor($daysFromAnchor / 7);
            $baseRow = YearPlanningRules::matrixRow($matrixWeek, $weekOffset);
            foreach ($baseRow as $slotIndex => $code) {
                $baseAssignments[$monday][$code] = (int) array_values($peopleTemplate)[$slotIndex]['id'];
                if (($assignment[$code] ?? null) !== $baseAssignments[$monday][$code]) {
                    $changedBlockAssignments++;
                }
            }
        }

        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $dateKey = $date->format('Y-m-d');
            $monday = $date->modify('-' . ((int) $date->format('N') - 1) . ' days')->format('Y-m-d');
            $daysFromAnchor = (int) $anchor->diff($date)->format('%r%a');
            $matrixWeek = (int) floor($daysFromAnchor / 7);
            $row = YearPlanningRules::matrixRow($matrixWeek, $weekOffset);
            foreach (YearPlanningRules::dailyShifts($date, $row) as $task) {
                // Reguläre Blöcke speichern eine Mitarbeiter-ID; geteilte
                // Werktagsblöcke enthalten eine tagesgenaue 2+2-Zuordnung.
                $blockAssignment = $weekAssignments[$monday][$task['code']] ?? 0;
                $employeeId = is_array($blockAssignment)
                    ? (int) ($blockAssignment[$dateKey] ?? 0)
                    : (int) $blockAssignment;
                if (!isset($people[$employeeId])) {
                    continue;
                }
                $startAt = $task['start_at'];
                $endAt = $task['end_at'];
                $interval = [
                    'date' => $dateKey,
                    'code' => $task['code'],
                    'family' => $task['family'],
                    'is_night' => $task['is_night'],
                    'start_at' => $startAt,
                    'end_at' => $endAt,
                    'name' => $task['name'],
                    'start_time' => $task['start'],
                    'end_time' => $task['end'],
                    'employee_id' => $employeeId,
                    'weekend_start' => YearPlanningRules::weekendStart($date, $task['code']),
                    'credited_minutes' => $task['is_night'] ? $nightCreditMinutes : 480,
                ];
                $intervalsByEmployee[$employeeId][] = $interval;
                $people[$employeeId]['assignments']++;
                $people[$employeeId]['credited_minutes'] += $interval['credited_minutes'];
                $people[$employeeId]['family_counts'][$task['family']]++;
                if ($task['is_night']) {
                    $people[$employeeId]['night_assignments']++;
                }
                if ($interval['weekend_start'] !== null) {
                    $key = $this->weekendKey($interval['weekend_start']);
                    if (!isset($people[$employeeId]['weekends'][$key])) {
                        $people[$employeeId]['weekends'][$key] = ['friday' => false, 'saturday' => false, 'sunday' => false];
                    }
                    $weekday = (int) $date->format('N');
                    $dayKey = [5 => 'friday', 6 => 'saturday', 7 => 'sunday'][$weekday] ?? null;
                    if ($dayKey !== null) {
                        $people[$employeeId]['weekends'][$key][$dayKey] = true;
                    }
                }
                if ($this->isAbsentForShift($absences, $employeeId, $startAt, $endAt, $includeProvisional)) {
                    $conflicts[] = [
                        'date' => $dateKey,
                        'code' => $task['code'],
                        'message' => 'Der zugeordnete vollständige Dienstblock überschneidet sich mit einer Abwesenheit.',
                        'base_employee' => $people[$employeeId]['name'],
                        'suggested_substitute' => null,
                    ];
                } elseif (!$includeProvisional
                    && $this->isProvisionallyAbsentForShift($absences, $employeeId, $startAt, $endAt)) {
                    $provisionalWarnings[] = [
                        'date' => $dateKey,
                        'code' => $task['code'],
                        'employee_name' => $people[$employeeId]['name'],
                        'message' => 'Der Dienst liegt in einer vorläufigen Abwesenheit.',
                    ];
                }
                $shifts[] = [
                    'date' => $dateKey,
                    'employee_id' => $employeeId,
                    'employee_name' => $people[$employeeId]['name'],
                    'code' => $task['code'],
                    'type_name' => $task['name'],
                    'start_time' => $task['start'],
                    'end_time' => $task['end'],
                    'credited_minutes' => $interval['credited_minutes'],
                    'base_employee_id' => (int) $baseAssignments[$monday][$task['code']],
                    'is_replacement' => $employeeId !== (int) $baseAssignments[$monday][$task['code']],
                ];
            }
        }

        // Vorjahresdienste einbeziehen, damit Ruhezeiten am Jahresanfang stimmen.
        foreach ($peopleTemplate as $id => $person) {
            if ($person['last_end'] instanceof DateTimeImmutable && $person['last_shift'] !== null) {
                $intervalsByEmployee[$id][] = [
                    'date' => $person['last_shift']['date'],
                    'code' => $person['last_shift']['code'],
                    'family' => $person['last_shift']['family'],
                    'is_night' => $person['last_shift']['is_night'],
                    'start_at' => $person['last_end']->modify('-8 hours'),
                    'end_at' => $person['last_end'],
                    'employee_id' => $id,
                    'weekend_start' => null,
                    'credited_minutes' => 0,
                ];
            }
        }

        $nightRestViolations = 0;
        $otherRecoveryViolations = 0;
        // Weiche Präferenz: Nach FD/SD sind zwei freie Tage besser als das Minimum von einem.
        $preferredRecoveryShortfall = 0;
        foreach ($intervalsByEmployee as $employeeId => $employeeIntervals) {
            usort($employeeIntervals, static fn(array $a, array $b): int => $a['start_at'] <=> $b['start_at']);
            $last = null;
            $lastDutyDate = null;
            $consecutive = 0;
            foreach ($employeeIntervals as $interval) {
                $sameBlockContinuation = $last !== null
                    && $last['code'] === $interval['code']
                    && $last['end_at'] <= $interval['start_at']
                    && $last['date'] !== null
                    && (new DateTimeImmutable($last['date']))->modify('+1 day')->format('Y-m-d') === $interval['date'];
                if ($last !== null && !$sameBlockContinuation) {
                    $freeDays = YearPlanningRules::fullFreeDaysBetween($last['end_at'], $interval['start_at']);
                    $isNightBlock = in_array($last['code'], ['ND', 'ND-WE'], true);
                    $restHours = ($interval['start_at']->getTimestamp() - $last['end_at']->getTimestamp()) / 3600;
                    $requiredHours = YearPlanningRules::minimumRestHoursAfter((string) $last['code']);
                    $requiredDays = YearPlanningRules::minimumFreeDaysAfter((string) $last['code'], 'rotation');
                    if (!$isNightBlock && $freeDays === 1) {
                        // Die bisherige weiche Präferenz für zwei freie Tage bleibt in beiden Varianten erhalten.
                        $preferredRecoveryShortfall++;
                    }
                    if ($isNightBlock) {
                        $currentMinimum = $people[$employeeId]['min_rest_after_night'];
                        $people[$employeeId]['min_rest_after_night'] = $currentMinimum === null
                            ? $restHours : min($currentMinimum, $restHours);
                    }
                    $restViolation = $restVariant === 'hours_24_48'
                        ? $restHours < $requiredHours
                        : $freeDays < $requiredDays;
                    if ($restViolation) {
                        if (in_array($last['code'], ['ND', 'ND-WE'], true)) {
                            $nightRestViolations++;
                            $conflicts[] = [
                                'date' => $interval['date'],
                                'code' => $interval['code'],
                                'message' => $restVariant === 'hours_24_48'
                                    ? 'Nach ' . $last['code'] . ' liegen nur ' . round($restHours, 1) . ' Stunden Ruhezeit; erforderlich sind mindestens ' . $requiredHours . ' Stunden.'
                                    : 'Nach ' . $last['code'] . ' liegen nur ' . $freeDays . ' vollständig dienstfreie Tage; erforderlich sind ' . $requiredDays . '.',
                                'base_employee' => $people[$employeeId]['name'],
                                'suggested_substitute' => null,
                            ];
                        } else {
                            $otherRecoveryViolations++;
                            $conflicts[] = [
                                'date' => $interval['date'],
                                'code' => $interval['code'],
                                'message' => $restVariant === 'hours_24_48'
                                    ? 'Nach ' . $last['code'] . ' liegen nur ' . round($restHours, 1) . ' Stunden Ruhezeit; erforderlich sind mindestens ' . $requiredHours . ' Stunden.'
                                    : 'Nach ' . $last['code'] . ' liegen nur ' . $freeDays . ' vollständig dienstfreie Tage; erforderlich ist mindestens ' . $requiredDays . '.',
                                'base_employee' => $people[$employeeId]['name'],
                                'suggested_substitute' => null,
                            ];
                        }
                    }
                }
                if ($lastDutyDate === $interval['date']) {
                    $consecutive = 1;
                } elseif ($lastDutyDate === (new DateTimeImmutable($interval['date']))->modify('-1 day')->format('Y-m-d')) {
                    $consecutive++;
                } else {
                    $consecutive = 1;
                }
                $people[$employeeId]['max_consecutive_days'] = max($people[$employeeId]['max_consecutive_days'], $consecutive);
                $lastDutyDate = $interval['date'];
                $last = $interval;
            }
            if ($last !== null) {
                $people[$employeeId]['blocks'] = 0;
            }
        }

        // Die nachrangigen Verteilungsziele werden erst nach Belastung, Abwesenheiten und Ruhezeiten bewertet.
        $blockCounts = [];
        $nightCounts = [];
        $weekendCounts = [];
        foreach ($weekAssignments as $assignment) {
            foreach ($assignment as $code => $employeeAssignment) {
                // Ein geteilter Block zählt bei beiden beteiligten Mitarbeitern
                // als übernommener Block; die Tagesbelastung wird separat gezählt.
                $blockEmployees = is_array($employeeAssignment)
                    ? array_values(array_unique(array_map('intval', $employeeAssignment)))
                    : [(int) $employeeAssignment];
                foreach ($blockEmployees as $employeeId) {
                    if (!isset($people[$employeeId])) {
                        continue;
                    }
                    $blockCounts[$employeeId][$code] = ($blockCounts[$employeeId][$code] ?? 0) + 1;
                    $people[$employeeId]['blocks']++;
                }
            }
        }
        foreach ($people as $id => $person) {
            $nightCounts[$id] = $person['night_assignments'];
            $weekendCounts[$id] = count($person['weekends']);
        }
        $weekendShortfall = 0;
        $weekendCycles = $this->listSixWeekWeekendCycles($start, $end);
        foreach ($people as $person) {
            foreach ($weekendCycles as $cycle) {
                $worked = 0;
                foreach ($cycle as $saturday) {
                    if (isset($person['weekends'][$this->weekendKey($saturday)])) {
                        $worked++;
                    }
                }
                $weekendShortfall += max(0, 2 - (count($cycle) - $worked));
            }
        }
        // 1. Belastung: Die Zahl der tatsächlich geleisteten Schichttage zählt.
        //    Eine Nachtschicht ist dabei genauso eine Belastungseinheit wie FD oder SD.
        //    Die Vertragsstunden bestimmen nur den proportionalen Zielanteil.
        $totalWorkload = array_sum(array_map(
            static fn(array $person): int => (int) $person['assignments'],
            $people
        ));
        $totalContractTarget = 0;
        $contractTargets = [];
        foreach ($people as $id => $_person) {
            $target = $this->targetMinutesForYear($contracts[$id] ?? [], $year);
            $contractTargets[$id] = $target;
            $totalContractTarget += $target;
        }
        $workloadDeviation = 0.0;
        foreach ($people as $id => $person) {
            $share = $totalContractTarget > 0
                ? $contractTargets[$id] / $totalContractTarget
                : 1 / max(1, count($people));
            $workloadDeviation += abs($person['assignments'] - ($totalWorkload * $share));
        }

        // 2. Abwesenheiten und Ruhezeiten: möglichst vermeiden, aber als
        //    dokumentierte Konflikte nicht die Erzeugung des Vorschlags verhindern.
        $absenceViolations = count(array_filter(
            $conflicts,
            static fn(array $conflict): bool => str_contains($conflict['message'], 'Abwesenheit')
        ));

        // 3. Wochenenden proportional zum Vertragsumfang verteilen.
        //    Die Kennzahl misst die Abweichung vom erwarteten Anteil an allen
        //    gearbeiteten Wochenenden; Teilzeitkräfte werden dadurch nicht wie
        //    Vollzeitkräfte auf dieselbe absolute Wochenendzahl verpflichtet.
        $weekendFairness = 0.0;
        $totalWeekendAssignments = array_sum($weekendCounts);
        foreach ($people as $id => $_person) {
            $share = $totalContractTarget > 0
                ? $contractTargets[$id] / $totalContractTarget
                : 1 / max(1, count($people));
            $expectedWeekends = $totalWeekendAssignments * $share;
            $weekendFairness += abs(($weekendCounts[$id] ?? 0) - $expectedWeekends);
        }

        // 4. Früh-, Spät- und Nachtdienst möglichst gleichmäßig verteilen.
        //    Die Nachtanrechnung fließt ausdrücklich NICHT in diese Belastungswerte ein.
        $familyFairness = 0.0;
        foreach (['FD', 'SD', 'ND'] as $family) {
            $values = [];
            foreach ($people as $person) {
                $values[] = (int) ($person['family_counts'][$family] ?? 0);
            }
            $familyFairness += $this->rangeOfValues($values);
        }

        // 5. Erst zuletzt wird die rechnerische Stundenabweichung berücksichtigt.
        //    Nachtdienste fließen hier nur mit dem konfigurierten Gutschrift-Prozentsatz ein.
        $hoursDeviation = 0.0;
        foreach ($people as $id => $person) {
            $hoursDeviation += abs($person['credited_minutes'] - $contractTargets[$id]);
        }

        $replacementCount = count(array_filter(
            $shifts,
            static fn(array $shift): bool => $shift['is_replacement']
        ));

        return [
            'shifts' => $shifts,
            'people' => $people,
            'conflicts' => $conflicts,
            'provisional_warnings' => $provisionalWarnings,
            'replacement_count' => $replacementCount,
            'exchange_count' => (int) floor($changedBlockAssignments / 2),
            'weekend_floor_violations' => $weekendShortfall,
            // Feste Abwesenheiten sind eine vorrangige Ausschlussbedingung.
            // Bei vorläufigen Abwesenheiten gilt dies nur, wenn die Teamleitung
            // deren Berücksichtigung in der Vorschau aktiviert hat.
            // Danach bleibt die vereinbarte Reihenfolge der Optimierungsziele bestehen.
            'objective' => [
                $absenceViolations,
                $workloadDeviation,
                $nightRestViolations,
                $otherRecoveryViolations,
                $preferredRecoveryShortfall,
                $weekendShortfall,
                $weekendFairness,
                $familyFairness,
                $hoursDeviation,
            ],
        ];
    }

    /** Vergleicht die Planungsziele strikt nach ihrer Priorität. */
    private function compareBlockObjectives(array $left, array $right): int
    {
        foreach ($left as $index => $value) {
            if ($value == $right[$index]) {
                continue;
            }
            return $value <=> $right[$index];
        }
        return 0;
    }

    /** Wandelt die lexikografische Zielgröße nur für die bestehende Anzeige in eine Zahl um. */
    private function objectiveAsScore(array $objective): float
    {
        return $objective[0] * 10000000000000.0
            + $objective[1] * 100000000000.0
            + $objective[2] * 1000000000.0
            + $objective[3] * 10000000.0
            + $objective[4] * 100000.0
            + $objective[5] * 10000.0
            + $objective[6] * 1000.0
            + $objective[7] * 100.0
            + $objective[8];
    }

    /** Liefert die Spannweite einer Belastungsverteilung. */
    private function rangeOfValues(array $values): int
    {
        if ($values === []) {
            return 0;
        }
        return max($values) - min($values);
    }

    private function seedPriorAssignments(int $teamId, array $ids, DateTimeImmutable $yearStart, array &$people): void
    {
        // Drei Vortage reichen aus, um einen ND zu erfassen, dessen volle Ruhetage
        // bis in den Jahresbeginn hineinreichen können.
        $from = $yearStart->modify('-3 days')->format('Y-m-d');
        $until = $yearStart->modify('-1 day')->format('Y-m-d');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->db->prepare(
            "SELECT employee_user_id, date_value, start_time, end_time, type_code
             FROM shifts
             WHERE team_id = ? AND employee_user_id IN ($placeholders)
               AND date_value BETWEEN ? AND ?
             ORDER BY date_value, start_time"
        );
        $statement->execute(array_merge([$teamId], $ids, [$from, $until]));

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int) $row['employee_user_id'];
            if (!isset($people[$id])) {
                continue;
            }
            $start = new DateTimeImmutable($row['date_value'] . ' ' . $row['start_time']);
            $end = new DateTimeImmutable($row['date_value'] . ' ' . $row['end_time']);
            if ($end <= $start) {
                $end = $end->modify('+1 day');
            }
            if ($people[$id]['last_end'] instanceof DateTimeImmutable
                && $end <= $people[$id]['last_end']) {
                continue;
            }

            $code = (string) ($row['type_code'] ?? '');
            $family = str_starts_with($code, 'N') ? 'ND'
                : (str_starts_with($code, 'S') ? 'SD' : 'FD');
            $isNight = $family === 'ND';
            $date = new DateTimeImmutable($row['date_value']);
            $weekday = (int) $date->format('N');
            $weekendStart = YearPlanningRules::weekendStart($date, $code);

            $people[$id]['last_end'] = $end;
            $people[$id]['last_shift'] = [
                'date' => $date->format('Y-m-d'),
                'code' => $code,
                'family' => $family,
                'is_night' => $isNight,
            ];
            $people[$id]['last_duty_date'] = $date->format('Y-m-d');
            $people[$id]['current_consecutive_days'] = 1;
            $people[$id]['max_consecutive_days'] = max(1, $people[$id]['max_consecutive_days']);

            if ($weekendStart !== null) {
                $key = $this->weekendKey($weekendStart);
                if (!isset($people[$id]['weekends'][$key])) {
                    $people[$id]['weekends'][$key] = ['friday' => false, 'saturday' => false, 'sunday' => false];
                }
                $dayKey = [5 => 'friday', 6 => 'saturday', 7 => 'sunday'][$weekday] ?? null;
                if ($dayKey !== null) {
                    $people[$id]['weekends'][$key][$dayKey] = true;
                }
            }
        }
    }

    /** Liest alle vertraglichen Wochenstundenänderungen bis zum Jahresende. */
    private function loadContracts(int $teamId, array $ids, int $year): array
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->db->prepare(
            "SELECT employee_user_id, effective_month, weekly_hundredths
             FROM employee_contract_hours
             WHERE team_id = ? AND employee_user_id IN ($placeholders)
               AND effective_month <= ?
             ORDER BY employee_user_id, effective_month"
        );
        $statement->execute(array_merge([$teamId], $ids, [sprintf('%04d-12', $year)]));
        $history = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['weekly_hundredths'] === null) {
                continue;
            }
            $history[(int) $row['employee_user_id']][] = [
                'effective_month' => (string) $row['effective_month'],
                'weekly_hundredths' => (int) $row['weekly_hundredths'],
            ];
        }
        return $history;
    }

    /** Lädt Abwesenheitszeiträume des Jahres, einschließlich vorläufiger Einträge. */
    private function loadAbsences(int $teamId, int $year): array
    {
        $statement = $this->db->prepare(
            "SELECT a.employee_user_id, a.start_date, a.end_date, a.absence_status, a.absence_category,
                    u.display_name AS employee_name
             FROM team_absences a
             INNER JOIN users u ON u.id = a.employee_user_id
             WHERE a.team_id = :team_id AND a.start_date <= :year_end AND a.end_date >= :year_start"
        );
        $statement->execute([
            'team_id' => $teamId,
            'year_start' => (new DateTimeImmutable(sprintf('%04d-01-01', $year)))->modify('-1 day')->format('Y-m-d'),
            'year_end' => (new DateTimeImmutable(sprintf('%04d-12-31', $year)))->modify('+1 day')->format('Y-m-d'),
        ]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Liest die teamweite prozentuale Anrechnung von Nachtdiensten. */
    private function loadNightCreditPercent(int $teamId): float
    {
        $statement = $this->db->prepare(
            'SELECT night_shift_credit_percent FROM team_settings WHERE team_id = :team_id'
        );
        $statement->execute(['team_id' => $teamId]);
        $value = $statement->fetchColumn();
        return is_numeric($value) ? (float) $value : 12.5;
    }

    /** Prüft die tatsächliche Schichtspanne gegen feste und optional vorläufige Abwesenheiten. */
    private function isAbsentForShift(
        array $absences,
        int $employeeId,
        DateTimeImmutable $shiftStart,
        DateTimeImmutable $shiftEnd,
        bool $includeProvisional
    ): bool {
        foreach ($absences as $absence) {
            if ((int) $absence['employee_user_id'] !== $employeeId
                || ($absence['absence_status'] !== 'fest' && !$includeProvisional)) {
                continue;
            }
            $absenceStart = new DateTimeImmutable($absence['start_date'] . ' 00:00:00');
            $absenceEnd = (new DateTimeImmutable($absence['end_date'] . ' 00:00:00'))->modify('+1 day');
            if ($shiftStart < $absenceEnd && $shiftEnd > $absenceStart) {
                return true;
            }
        }
        return false;
    }

    /** Erkennt vorläufige Abwesenheiten als weiche Einschränkung in der Vorschau. */
    private function isProvisionallyAbsentForShift(
        array $absences,
        int $employeeId,
        DateTimeImmutable $shiftStart,
        DateTimeImmutable $shiftEnd
    ): bool {
        foreach ($absences as $absence) {
            if ((int) $absence['employee_user_id'] !== $employeeId
                || $absence['absence_status'] !== 'vorlaeufig') {
                continue;
            }
            $absenceStart = new DateTimeImmutable($absence['start_date'] . ' 00:00:00');
            $absenceEnd = (new DateTimeImmutable($absence['end_date'] . ' 00:00:00'))->modify('+1 day');
            if ($shiftStart < $absenceEnd && $shiftEnd > $absenceStart) {
                return true;
            }
        }
        return false;
    }

    /** Schlägt eine Person vor, die am Tag nicht abwesend ist und am frühesten wieder verfügbar wird. */
    private function suggestSubstitute(
        array $people,
        array $absences,
        bool $includeProvisional,
        DateTimeImmutable $shiftStart,
        DateTimeImmutable $shiftEnd
    ): ?string {
        $available = [];
        foreach ($people as $person) {
            if ($this->isAbsentForShift($absences, $person['id'], $shiftStart, $shiftEnd, $includeProvisional)) {
                continue;
            }
            $lastEnd = $person['last_end'];
            $readyAt = $lastEnd instanceof DateTimeImmutable
                ? $lastEnd->modify('+' . self::MIN_REST_HOURS . ' hours')
                : $shiftStart;
            $available[] = [
                'name' => $person['name'],
                'ready' => $readyAt,
                'available' => $readyAt <= $shiftStart,
            ];
        }
        usort($available, static fn (array $a, array $b): int => $a['ready'] <=> $b['ready']);
        foreach ($available as $candidate) {
            if ($candidate['available']) {
                return $candidate['name'];
            }
        }
        return null;
    }

    /** Erzeugt eine stabile Kennung für das Wochenende ab Samstag. */
    private function weekendKey(string $saturday): string
    {
        $date = new DateTimeImmutable($saturday);
        return $date->format('Y-m') . '|' . $date->format('Y-m-d');
    }

    /**
     * Gruppiert die Wochenenden anhand des festen Rotationsankers in vollständige Sechs-Wochen-Zyklen.
     * Randzyklen mit weniger als sechs Wochenenden werden nicht als Mindestziel bewertet.
     */
    private function listSixWeekWeekendCycles(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $anchor = new DateTimeImmutable('2026-12-28');
        $groups = [];
        foreach ($this->listWeekendSaturdays($start, $end) as $saturday) {
            $weekMonday = (new DateTimeImmutable($saturday))->modify('-5 days');
            $daysFromAnchor = (int) $anchor->diff($weekMonday)->format('%r%a');
            $cycleIndex = (int) floor($daysFromAnchor / 42);
            $groups[$cycleIndex][] = $saturday;
        }
        ksort($groups);
        return array_values(array_filter(
            $groups,
            static fn(array $cycle): bool => count($cycle) === 6
        ));
    }

    /**
     * Markiert Tage, an denen mehr als eine Person gleichzeitig Urlaub hat.
     * Andere Abwesenheitsarten werden bewusst nicht als Urlaub gezählt.
     */
    private function buildVacationOverlapOverview(
        array $absences,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        bool $includeProvisional
    ): array {
        $result = [];
        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            $vacationers = [];
            foreach ($absences as $absence) {
                if (($absence['absence_category'] ?? '') !== 'urlaub'
                    || $key < $absence['start_date'] || $key > $absence['end_date']) {
                    continue;
                }
                if ($absence['absence_status'] === 'fest'
                    || ($includeProvisional && $absence['absence_status'] === 'vorlaeufig')) {
                    $vacationers[(int) $absence['employee_user_id']] = (string) $absence['employee_name'];
                }
            }
            if (count($vacationers) > 1) {
                $result[] = [
                    'date' => $key,
                    'vacationer_count' => count($vacationers),
                    'employee_names' => array_values($vacationers),
                ];
            }
        }
        return $result;
    }

    /** Listet alle Samstage, deren Wochenende im gewählten Jahr beginnt. */
    private function listWeekendSaturdays(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $first = $start;
        while ((int) $first->format('N') !== 6) {
            $first = $first->modify('+1 day');
        }
        $result = [];
        for ($date = $first; $date <= $end; $date = $date->modify('+7 days')) {
            $result[] = $date->format('Y-m-d');
        }
        return $result;
    }

    /** Liefert die Anzahl der Wochenenden je Monat anhand des Samstagsdatums. */
    private function monthWeekendCounts(int $year): array
    {
        $counts = [];
        foreach ($this->listWeekendSaturdays(
            new DateTimeImmutable(sprintf('%04d-01-01', $year)),
            new DateTimeImmutable(sprintf('%04d-12-31', $year))
        ) as $saturday) {
            $month = substr($saturday, 0, 7);
            $counts[$month] = ($counts[$month] ?? 0) + 1;
        }
        return $counts;
    }

    /** Summiert die Sollminuten bis einschließlich des angegebenen Datums. */
    private function targetMinutesThroughDate(array $history, DateTimeImmutable $date, int $year): float
    {
        $total = 0.0;
        $month = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $lastMonth = new DateTimeImmutable($date->format('Y-m-01'));
        while ($month <= $lastMonth) {
            $monthKey = $month->format('Y-m');
            $weekly = $this->weeklyHoursAt($history, $monthKey);
            $monthStart = $month;
            $monthEnd = $month->modify('last day of this month');
            if ($monthEnd > $date) {
                $monthEnd = $date;
            }
            $days = (int) $monthStart->diff($monthEnd)->format('%a') + 1;
            $total += ($weekly * 60.0 / 7.0) * $days;
            $month = $month->modify('first day of next month');
        }
        return $total;
    }

    /** Summiert die Jahressollminuten unter Berücksichtigung unterjähriger Vertragsänderungen. */
    private function targetMinutesForYear(array $history, int $year): float
    {
        return $this->targetMinutesThroughDate(
            $history,
            new DateTimeImmutable(sprintf('%04d-12-31', $year)),
            $year
        );
    }

    /** Liefert die ab einem Monat gültigen Wochenstunden aus der Historie. */
    private function weeklyHoursAt(array $history, string $month): float
    {
        $weekly = 0.0;
        foreach ($history as $entry) {
            if ($entry['effective_month'] <= $month) {
                $weekly = $entry['weekly_hundredths'] / 100;
            } else {
                break;
            }
        }
        return $weekly;
    }

    /** Ermittelt Tage mit mehr als einer gleichzeitig abwesenden Person. */
    private function buildAbsenceOverview(
        array $absences,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        bool $includeProvisional
    ): array {
        $result = [];
        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            $absent = [];
            foreach ($absences as $absence) {
                if ($key < $absence['start_date'] || $key > $absence['end_date']) {
                    continue;
                }
                if ($absence['absence_status'] === 'fest'
                    || ($includeProvisional && $absence['absence_status'] === 'vorlaeufig')) {
                    $absent[(int) $absence['employee_user_id']] = (string) $absence['employee_name'];
                }
            }
            if (count($absent) > 1) {
                $result[] = ['date' => $key, 'absent_count' => count($absent), 'employee_names' => array_values($absent)];
            }
        }
        return $result;
    }

    /** Listet auch einzelne vorläufige Abwesenheiten als mögliche Einschränkungen auf. */
    private function buildProvisionalAbsenceOverview(
        array $absences,
        DateTimeImmutable $start,
        DateTimeImmutable $end
    ): array {
        $result = [];
        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            $absent = [];
            foreach ($absences as $absence) {
                if ($absence['absence_status'] === 'vorlaeufig'
                    && $key >= $absence['start_date'] && $key <= $absence['end_date']) {
                    $absent[(int) $absence['employee_user_id']] = (string) $absence['employee_name'];
                }
            }
            if ($absent !== []) {
                $result[] = ['date' => $key, 'absent_count' => count($absent), 'employee_names' => array_values($absent)];
            }
        }
        return $result;
    }

    /**
     * Prüft einen bereits bestehenden Jahresdienstplan auf Abwesenheits- und Ruhezeitkonflikte.
     * Für jeden Konflikt wird eine aktuell konfliktfreie Ersatzperson vorgeschlagen, sofern vorhanden.
     */
    public function operationalConflicts(
        int $teamId,
        int $year,
        string $restVariant = 'current',
        ?string $model = null
    ): array {
        $storedModel = $this->assertActiveTeam($teamId);
        // Ohne Angabe gilt das Modell des Teams; Rotation und Pool nutzen die Matrixregel (2 Tage nach ND),
        // das Blockmodell die strengere Blockregel (3 Tage nach ND).
        $model ??= $storedModel === 'pool' || $storedModel === 'pending' ? 'rotation' : 'block';
        if (!in_array($model, self::MODELS, true)) {
            throw new RuntimeException('Das ausgewählte Planungsmodell ist ungültig.');
        }
        $this->restRuleModel = $model === 'block' ? 'block' : 'rotation';
        if (!in_array($restVariant, ['current', 'hours_24_48'], true)) {
            throw new RuntimeException('Die ausgewählte Ruhezeitvariante ist ungültig.');
        }
        if ($year < 2027 || $year > 2035) {
            throw new RuntimeException('Bitte ein Kalenderjahr zwischen 2027 und 2035 auswählen.');
        }

        $yearStart = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $yearEnd = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        $query = $this->db->prepare(
            "SELECT s.id, s.employee_user_id, s.employee_id, s.date_value,
                    s.start_time, s.end_time, s.type_code, s.type_name,
                    COALESCE(u.display_name, s.employee_id) AS employee_name
             FROM shifts s
             LEFT JOIN users u ON u.id = s.employee_user_id
             WHERE s.team_id = :team_id
               AND s.date_value BETWEEN :from_date AND :until_date
               AND s.employee_user_id IS NOT NULL
             ORDER BY s.date_value, s.start_time, s.id"
        );
        $query->execute([
            'team_id' => $teamId,
            'from_date' => $yearStart->modify('-3 days')->format('Y-m-d'),
            'until_date' => $yearEnd->modify('+1 day')->format('Y-m-d'),
        ]);

        $intervals = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $startAt = new DateTimeImmutable($row['date_value'] . ' ' . $row['start_time']);
            $endAt = new DateTimeImmutable($row['date_value'] . ' ' . $row['end_time']);
            if ($endAt <= $startAt) {
                $endAt = $endAt->modify('+1 day');
            }
            $intervals[] = $row + ['start_at' => $startAt, 'end_at' => $endAt];
        }

        $absences = $this->loadAbsences($teamId, $year);
        $memberQuery = $this->db->prepare(
            "SELECT u.id, u.display_name
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             WHERE tm.team_id = :team_id AND tm.is_active = 1 AND u.is_active = 1
             ORDER BY u.display_name, u.id"
        );
        $memberQuery->execute(['team_id' => $teamId]);
        $members = $memberQuery->fetchAll(PDO::FETCH_ASSOC);

        $lastByEmployee = [];
        $conflicts = [];
        $provisionalWarnings = [];
        foreach ($intervals as $index => $shift) {
            $employeeId = (int) $shift['employee_user_id'];
            $startAt = $shift['start_at'];
            $endAt = $shift['end_at'];
            $previous = $lastByEmployee[$employeeId] ?? null;
            $reasons = [];

            if ($this->isAbsentForShift($absences, $employeeId, $startAt, $endAt, false)) {
                $reasons[] = 'Der Dienst überschneidet sich mit einer festen Abwesenheit.';
            }
            if ($previous !== null) {
                $sameContinuation = YearPlanningRules::isSameShiftContinuation(
                    ['date' => $previous['date'], 'code' => $previous['code']],
                    (string) ($shift['type_code'] ?? ''),
                    (string) $shift['date_value']
                );

                if ($sameContinuation) {
                    // Innerhalb eines fest definierten Shift-Blocks gilt weiterhin die reale Ruhezeit.
                    if ($startAt < $previous['end_at']->modify('+' . self::MIN_REST_HOURS . ' hours')) {
                        $rest = ($startAt->getTimestamp() - $previous['end_at']->getTimestamp()) / 3600;
                        $reasons[] = 'Die Ruhezeit innerhalb des Shift-Blocks beträgt nur ' . round($rest, 1) . ' Stunden.';
                    }
                } else {
                    $minimumFreeDays = YearPlanningRules::minimumFreeDaysAfter((string) $previous['code'], $this->restRuleModel);
                    $restHours = ($startAt->getTimestamp() - $previous['end_at']->getTimestamp()) / 3600;
                    if ($restVariant === 'hours_24_48') {
                        $requiredHours = YearPlanningRules::minimumRestHoursAfter((string) $previous['code']);
                        if ($restHours < $requiredHours) {
                            $reasons[] = 'Nach dem vorherigen Shift liegen nur ' . round($restHours, 1)
                                . ' Stunden Ruhezeit; erforderlich sind mindestens ' . $requiredHours . ' Stunden.';
                        }
                    } else {
                        $earliestNextDate = $previous['end_at']->setTime(0, 0)
                            ->modify('+' . ($minimumFreeDays + 1) . ' days');
                        if ($startAt->setTime(0, 0) < $earliestNextDate) {
                            $actualFreeDays = YearPlanningRules::fullFreeDaysBetween($previous['end_at'], $startAt);
                            $reasons[] = 'Nach dem vorherigen Shift liegen nur ' . $actualFreeDays
                                . ' vollständig dienstfreie Tage; erforderlich sind mindestens '
                                . $minimumFreeDays . '.';
                        }
                    }
                }
            }
            if ($shift['date_value'] >= $yearStart->format('Y-m-d')
                && $shift['date_value'] <= $yearEnd->format('Y-m-d')
                && !$this->isAbsentForShift($absences, $employeeId, $startAt, $endAt, false)
                && $this->isProvisionallyAbsentForShift($absences, $employeeId, $startAt, $endAt)) {
                $provisionalWarnings[] = [
                    'date' => (string) $shift['date_value'],
                    'code' => (string) ($shift['type_code'] ?? ''),
                    'employee_name' => (string) $shift['employee_name'],
                    'message' => 'Der bestehende Dienst liegt in einer vorläufigen Abwesenheit.',
                ];
            }

            $shiftDate = new DateTimeImmutable($shift['date_value']);
            $currentInYear = $shiftDate >= $yearStart && $shiftDate <= $yearEnd;
            $previousInYear = $previous !== null
                && $previous['date'] >= $yearStart->format('Y-m-d')
                && $previous['date'] <= $yearEnd->format('Y-m-d');
            if (($currentInYear || $previousInYear) && $reasons !== []) {
                $suggestion = $this->findOperationalSubstitute(
                    $members,
                    $intervals,
                    $absences,
                    (int) $shift['id'],
                    $startAt,
                    $endAt,
                    (string) ($shift['type_code'] ?? ''),
                    $restVariant
                );
                $conflicts[] = [
                    'shift_id' => (int) $shift['id'],
                    'date' => (string) $shift['date_value'],
                    'code' => (string) ($shift['type_code'] ?? ''),
                    'employee_name' => (string) $shift['employee_name'],
                    'reasons' => $reasons,
                    'suggested_substitute' => $suggestion,
                ];
            }

            if ($previous === null || $endAt > $previous['end_at']) {
                $lastByEmployee[$employeeId] = [
                    'end_at' => $endAt,
                    'shift_id' => (int) $shift['id'],
                    'date' => (string) $shift['date_value'],
                    'code' => (string) ($shift['type_code'] ?? ''),
                ];
            }
        }

        return [
            'year' => $year,
            'conflicts' => $conflicts,
            'provisional_warnings' => $provisionalWarnings,
            'checked_shifts' => count(array_filter(
                $intervals,
                fn (array $shift): bool => $shift['date_value'] >= $yearStart->format('Y-m-d')
                    && $shift['date_value'] <= $yearEnd->format('Y-m-d')
            )),
        ];
    }

    /** Findet eine aktive Person ohne Abwesenheits-, Überschneidungs- oder Ruhezeitkonflikt. */
    private function findOperationalSubstitute(
        array $members,
        array $intervals,
        array $absences,
        int $currentShiftId,
        DateTimeImmutable $targetStart,
        DateTimeImmutable $targetEnd,
        string $targetCode,
        string $restVariant = 'current'
    ): ?array {
        $candidates = [];
        foreach ($members as $member) {
            $candidateId = (int) $member['id'];
            if ($this->isAbsentForShift($absences, $candidateId, $targetStart, $targetEnd, true)) {
                continue;
            }

            $available = true;
            $workload = 0;
            foreach ($intervals as $otherShift) {
                if ((int) $otherShift['id'] === $currentShiftId
                    || (int) $otherShift['employee_user_id'] !== $candidateId) {
                    continue;
                }
                $workload++;
                $otherStart = $otherShift['start_at'];
                $otherEnd = $otherShift['end_at'];
                if ($otherEnd <= $targetStart) {
                    $sameContinuation = YearPlanningRules::isSameShiftContinuation(
                        ['date' => $otherShift['date_value'], 'code' => $otherShift['type_code']],
                        $targetCode,
                        $targetStart->format('Y-m-d')
                    );
                    if ($sameContinuation) {
                        $readyAt = $otherEnd->modify('+' . self::MIN_REST_HOURS . ' hours');
                        $available = $available && $readyAt <= $targetStart;
                    } elseif ($restVariant === 'hours_24_48') {
                        $requiredHours = YearPlanningRules::minimumRestHoursAfter((string) $otherShift['type_code']);
                        $available = $available
                            && ($targetStart->getTimestamp() - $otherEnd->getTimestamp()) >= $requiredHours * 3600;
                    } else {
                        $requiredDays = YearPlanningRules::minimumFreeDaysAfter((string) $otherShift['type_code'], $this->restRuleModel);
                        $earliest = $otherEnd->setTime(0, 0)->modify('+' . ($requiredDays + 1) . ' days');
                        $available = $available && $targetStart->setTime(0, 0) >= $earliest;
                    }
                } elseif ($otherStart >= $targetEnd) {
                    $sameContinuation = YearPlanningRules::isSameShiftContinuation(
                        ['date' => $targetStart->format('Y-m-d'), 'code' => $targetCode],
                        (string) $otherShift['type_code'],
                        (string) $otherShift['date_value']
                    );
                    if ($sameContinuation) {
                        $readyAt = $targetEnd->modify('+' . self::MIN_REST_HOURS . ' hours');
                        $available = $available && $readyAt <= $otherStart;
                    } elseif ($restVariant === 'hours_24_48') {
                        $requiredHours = YearPlanningRules::minimumRestHoursAfter($targetCode);
                        $available = $available
                            && ($otherStart->getTimestamp() - $targetEnd->getTimestamp()) >= $requiredHours * 3600;
                    } else {
                        $requiredDays = YearPlanningRules::minimumFreeDaysAfter($targetCode, $this->restRuleModel);
                        $earliest = $targetEnd->setTime(0, 0)->modify('+' . ($requiredDays + 1) . ' days');
                        $available = $available && $otherStart->setTime(0, 0) >= $earliest;
                    }
                } else {
                    $available = false;
                }
                if (!$available) {
                    break;
                }
            }

            if ($available) {
                $candidates[] = [
                    'id' => $candidateId,
                    'name' => (string) $member['display_name'],
                    'existing_assignments' => $workload,
                ];
            }
        }

        usort($candidates, static fn (array $a, array $b): int =>
            ($a['existing_assignments'] <=> $b['existing_assignments'])
            ?: strcasecmp($a['name'], $b['name'])
        );
        return $candidates[0] ?? null;
    }

    /**
     * Übernimmt genau die bestätigte Vorschau. Bei veränderten Abwesenheiten,
     * Vertragsdaten oder Rotationsplätzen muss die Teamleitung neu berechnen.
     */
    public function commit(
        int $teamId,
        int $actorId,
        int $year,
        bool $includeProvisional,
        string $expectedHash,
        string $restVariant = 'current',
        string $model = 'block',
        ?array $employeeIds = null
    ): array {
        if (!preg_match('/^[a-f0-9]{64}$/', $expectedHash)) {
            throw new RuntimeException('Die Vorschaukennung ist ungültig. Bitte neu berechnen.');
        }
        if (!in_array($model, self::MODELS, true)) {
            throw new RuntimeException('Das ausgewählte Planungsmodell ist ungültig.');
        }
        if ($model === 'pool') {
            $restVariant = 'current';
        }

        // Mit der Übernahme entscheidet sich die Teamleitung für ein Modell: Das Teammodell wird dabei
        // auf das gewählte Modell gesetzt – solange im Team noch keine Dienste existieren.
        $requiredTeamModel = self::COMMIT_TEAM_MODEL[$model];
        $storedModel = $this->assertActiveTeam($teamId);
        if ($storedModel !== $requiredTeamModel && $this->teamShiftCount($teamId) > 0) {
            throw new RuntimeException(
                'Das Team ist auf das Dienstplanmodell „' . ($storedModel === 'pool' ? 'Pool' : 'Rotation/Block')
                . '“ festgelegt und enthält bereits Dienste. Ein Modellwechsel ist dann gesperrt; '
                . 'der gewählte Plan kann nur berechnet, aber nicht übernommen werden.'
            );
        }

        if ($model === 'pool') {
            // Pool: Hash der aktuellen Berechnung prüfen und danach die offenen Dienste über den
            // PoolService anlegen (eigene Transaktion, überschreibt keine vorhandenen Dienste).
            $existing = $this->db->prepare(
                'SELECT COUNT(*) FROM shifts WHERE team_id = :team_id AND date_value BETWEEN :from_date AND :until_date'
            );
            $existing->execute([
                'team_id' => $teamId,
                'from_date' => sprintf('%04d-01-01', $year),
                'until_date' => sprintf('%04d-12-31', $year),
            ]);
            if ((int) $existing->fetchColumn() > 0) {
                throw new RuntimeException('Im Zieljahr sind bereits Dienste vorhanden. Es wurde nichts überschrieben.');
            }
            $preview = $this->preview($teamId, $year, $includeProvisional, 'current', 'pool', $employeeIds);
            if (!hash_equals($expectedHash, $preview['preview_hash'])) {
                throw new RuntimeException('Die Planungsgrundlagen haben sich seit der Vorschau geändert. Bitte neu berechnen und erneut prüfen.');
            }
            if ($storedModel !== 'pool') {
                (new TeamService($this->db))->setScheduleModel($teamId, $actorId, 'pool');
            }
            $created = (new PoolService($this->db))->generateYear($teamId, $actorId, $year);
            return [
                'created' => (int) ($created['created'] ?? $preview['shift_count']),
                'year' => $year,
                'selected_start_week' => 1,
                'model' => 'pool',
            ];
        }

        Database::beginTransaction($this->db);
        try {
            // Sperrt das Team während der Übernahme gegen eine parallele zweite Übernahme.
            $teamLock = $this->db->prepare('SELECT id FROM teams WHERE id = :team_id' . Database::forUpdateClause($this->db));
            $teamLock->execute(['team_id' => $teamId]);
            if ($teamLock->fetchColumn() === false) {
                throw new RuntimeException('Das ausgewählte Team wurde nicht gefunden.');
            }
            if ($storedModel !== 'rotation') {
                $this->db->prepare("UPDATE teams SET schedule_model = 'rotation' WHERE id = :team_id")
                    ->execute(['team_id' => $teamId]);
                $modelAudit = $this->db->prepare(
                    "INSERT INTO audit_events
                        (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                         object_type, object_id, metadata_json)
                     SELECT :team_id, u.id, u.display_name, u.email, 'team.schedule_model_updated',
                            'team', :object_id, :metadata
                     FROM users u WHERE u.id = :actor_id"
                );
                $modelAudit->execute([
                    'team_id' => $teamId,
                    'object_id' => (string) $teamId,
                    'actor_id' => $actorId,
                    'metadata' => json_encode(['previous_model' => $storedModel, 'new_model' => 'rotation', 'via' => 'year_plan'], JSON_THROW_ON_ERROR),
                ]);
            }

            $from = sprintf('%04d-01-01', $year);
            $until = sprintf('%04d-12-31', $year);
            $existing = $this->db->prepare(
                'SELECT id FROM shifts
                 WHERE team_id = :team_id AND date_value BETWEEN :from_date AND :until_date
                ' . Database::forUpdateClause($this->db)
            );
            $existing->execute(['team_id' => $teamId, 'from_date' => $from, 'until_date' => $until]);
            if ($existing->fetchColumn() !== false) {
                throw new RuntimeException('Im Zieljahr sind bereits Dienste vorhanden. Es wurde nichts überschrieben.');
            }

            $preview = $this->preview($teamId, $year, $includeProvisional, $restVariant, $model, $employeeIds);
            if (!hash_equals($expectedHash, $preview['preview_hash'])) {
                throw new RuntimeException('Die Planungsgrundlagen haben sich seit der Vorschau geändert. Bitte neu berechnen und erneut prüfen.');
            }
            // Planungskonflikte sind Hinweise für die Teamleitung, kein technisches Übernahmeverbot.
            // Die Teamleitung bestätigt die Übernahme ausdrücklich in der Oberfläche.
            if (!$preview['capacity_summary']['sufficient']) {
                throw new RuntimeException('Die vertragliche Gesamtstundenkapazität reicht nicht aus, um alle geplanten Dienststunden abzudecken.');
            }
            foreach ($preview['employee_report'] as $employeeReport) {
                if ($employeeReport['contract_missing']) {
                    throw new RuntimeException('Für alle beteiligten Schichtkräfte müssen Wochenstunden ab Januar des Planungsjahres hinterlegt sein.');
                }
            }

            $insert = $this->db->prepare(
                'INSERT INTO shifts
                    (team_id, employee_id, employee_user_id, date_value, start_time, end_time,
                     type_code, type_name, note, created_by)
                 VALUES
                    (:team_id, :employee_key, :employee_user_id, :date_value, :start_time, :end_time,
                     :type_code, :type_name, NULL, :created_by)'
            );
            foreach ($preview['shifts'] as $shift) {
                $insert->execute([
                    'team_id' => $teamId,
                    'employee_key' => 'user-' . $shift['employee_id'],
                    'employee_user_id' => $shift['employee_id'],
                    'date_value' => $shift['date'],
                    'start_time' => $shift['start_time'],
                    'end_time' => $shift['end_time'],
                    'type_code' => $shift['code'],
                    'type_name' => $shift['type_name'],
                    'created_by' => $actorId,
                ]);
                $newShiftId = (int) $this->db->lastInsertId();
                (new ScheduleChangeService($this->db))->record(
                    $teamId,
                    $actorId,
                    (string) $shift['date'],
                    'created',
                    null,
                    [
                        'date' => (string) $shift['date'],
                        'start' => substr((string) $shift['start_time'], 0, 5),
                        'end' => substr((string) $shift['end_time'], 0, 5),
                        'typeCode' => (string) $shift['code'],
                        'typeName' => (string) $shift['type_name'],
                        'employeeId' => (int) $shift['employee_id'],
                        'isPoolOpen' => false,
                    ],
                    $newShiftId
                );
                (new MonthPlanService($this->db))->reopenAfterChange(
                    $teamId,
                    $actorId,
                    substr((string) $shift['date'], 0, 7),
                    'year_plan_changed_after_completion'
                );
            }

            $run = $this->db->prepare(
                "INSERT INTO year_plan_runs
                    (team_id, plan_year, created_by, status, options_json, report_json)
                 VALUES
                    (:team_id, :plan_year, :created_by, 'uebernommen', :options_json, :report_json)"
            );
            $run->execute([
                'team_id' => $teamId,
                'plan_year' => $year,
                'created_by' => $actorId,
                'options_json' => json_encode([
                    'model' => $model,
                    'employee_ids' => $employeeIds,
                    'include_provisional' => $includeProvisional,
                    'rest_variant' => $restVariant,
                    'selected_start_week' => $preview['selected_start_week'],
                    'preview_hash' => $preview['preview_hash'],
                ], JSON_THROW_ON_ERROR),
                'report_json' => json_encode([
                    'shift_count' => $preview['shift_count'],
                    'replacement_count' => $preview['replacement_count'],
                    'capacity_summary' => $preview['capacity_summary'],
                    'alternatives' => $preview['alternatives'],
                    'provisional_warnings' => $preview['provisional_warnings'],
                    'provisional_absence_dates' => $preview['provisional_absence_dates'],
                    'employee_report' => $preview['employee_report'],
                    'multiple_absences' => $preview['multiple_absences'],
                    'multiple_vacations' => $preview['multiple_vacations'],
                ], JSON_THROW_ON_ERROR),
            ]);

            $actorQuery = $this->db->prepare('SELECT display_name, email FROM users WHERE id = :actor_id');
            $actorQuery->execute(['actor_id' => $actorId]);
            $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
            if (!$actor) {
                throw new RuntimeException('Die angemeldete Teamleitung wurde nicht gefunden.');
            }
            $audit = $this->db->prepare(
                "INSERT INTO audit_events
                    (team_id, actor_user_id, actor_display_name, actor_email, event_type,
                     object_type, object_id, metadata_json)
                 VALUES
                    (:team_id, :actor_id, :actor_name, :actor_email, 'year_plan.generated',
                     'year_plan', :year, :metadata)"
            );
            $audit->execute([
                'team_id' => $teamId,
                'actor_id' => $actorId,
                'actor_name' => $actor['display_name'],
                'actor_email' => $actor['email'],
                'year' => (string) $year,
                'metadata' => json_encode([
                    'model' => $model,
                    'shift_count' => $preview['shift_count'],
                    'replacement_count' => $preview['replacement_count'],
                    'capacity_summary' => $preview['capacity_summary'],
                    'selected_start_week' => $preview['selected_start_week'],
                    'preview_hash' => $preview['preview_hash'],
                ], JSON_THROW_ON_ERROR),
            ]);

            Database::commit($this->db);
            return [
                'created' => $preview['shift_count'],
                'year' => $year,
                'selected_start_week' => $preview['selected_start_week'],
                'model' => $model,
            ];
        } catch (Throwable $exception) {
            if (Database::inTransaction($this->db)) {
                Database::rollBack($this->db);
            }
            throw $exception;
        }
    }
}
