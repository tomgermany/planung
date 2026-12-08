<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Berechnet einen vollständigen Jahresdienstplan als unverbindliche Vorschau.
 *
 * Die sechs Schichtarten und ihre Uhrzeiten sind fest. Die Vorschau verändert
 * keine Dienstplantabellen; erst commit() übernimmt genau die bestätigte
 * Vorschau, nachdem deren Hash und die aktuelle Datenlage erneut geprüft wurden.
 */
final class YearPlanningService
{
    /** Die 14-Stunden-Planungsuntergrenze liegt bewusst über dem gesetzlichen Grundwert. */
    private const MIN_REST_HOURS = 14;

    public function __construct(private readonly PDO $db)
    {
    }

    /** Stellt sicher, dass die Jahresplanung nur für Rotationsteams verwendet wird. */
    private function assertRotationTeam(int $teamId): void
    {
        $statement = $this->db->prepare('SELECT schedule_model FROM teams WHERE id = :team_id AND is_active = 1');
        $statement->execute(['team_id' => $teamId]);
        if ($statement->fetchColumn() !== 'rotation') {
            throw new RuntimeException('Die Jahresplanung steht nur für aktive Rotationsteams zur Verfügung.');
        }
    }

    /** Liefert aktive Teammitglieder ohne Teamleitungsrolle für die Platzzuordnung. */
    public function members(int $teamId): array
    {
        $this->assertRotationTeam($teamId);
        $statement = $this->db->prepare(
            "SELECT u.id, u.display_name
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             WHERE tm.team_id = :team_id AND tm.is_active = 1 AND u.is_active = 1
               AND NOT EXISTS (
                   SELECT 1 FROM user_roles ur
                   WHERE ur.team_id = tm.team_id AND ur.user_id = tm.user_id
                     AND ur.role_key = 'team_lead'
               )
             ORDER BY u.display_name, u.id"
        );
        $statement->execute(['team_id' => $teamId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Liefert die sechs gespeicherten Rotationsplätze in ihrer festen Reihenfolge. */
    public function slots(int $teamId): array
    {
        $this->assertRotationTeam($teamId);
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
        $this->assertRotationTeam($teamId);
        $ids = array_map('intval', $slotIds);
        if (count($ids) !== 6 || in_array(0, $ids, true) || count(array_unique($ids)) !== 6) {
            throw new RuntimeException('Bitte ordne genau sechs unterschiedliche Mitarbeiter den sechs Rotationsplätzen zu.');
        }

        $valid = $this->db->prepare(
            "SELECT COUNT(*)
             FROM team_memberships tm
             INNER JOIN users u ON u.id = tm.user_id
             WHERE tm.team_id = :team_id AND tm.user_id = :user_id
               AND tm.is_active = 1 AND u.is_active = 1
               AND NOT EXISTS (
                   SELECT 1 FROM user_roles ur
                   WHERE ur.team_id = tm.team_id AND ur.user_id = tm.user_id
                     AND ur.role_key = 'team_lead'
               )"
        );

        foreach ($ids as $id) {
            $valid->execute(['team_id' => $teamId, 'user_id' => $id]);
            if ((int) $valid->fetchColumn() !== 1) {
                throw new RuntimeException('Ein ausgewählter Mitarbeiter ist kein aktives Teammitglied ohne Teamleitungsrolle.');
            }
        }

        $this->db->beginTransaction();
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
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Prüft sechs mögliche Startphasen der Sechs-Wochen-Matrix und liefert die beste.
     * Die Vorschau ist vollständig schreibfrei.
     */
    public function preview(int $teamId, int $year, bool $includeProvisional = false): array
    {
        $this->assertRotationTeam($teamId);
        if ($year < 2027 || $year > 2035) {
            throw new RuntimeException('Bitte ein Kalenderjahr zwischen 2027 und 2035 auswählen.');
        }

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

        $best = null;
        $alternatives = [];
        for ($offset = 0; $offset < 6; $offset++) {
            $candidate = $this->buildPreview($teamId, $year, $includeProvisional, $slots, $offset);
            $alternatives[] = [
                'start_week' => $offset + 1,
                'score' => round($candidate['optimization_score'], 2),
                'unfilled' => count($candidate['conflicts']),
            ];
            if ($best === null || $candidate['optimization_score'] < $best['optimization_score']) {
                $best = $candidate;
            }
        }

        $best['alternatives'] = $alternatives;
        $existingQuery = $this->db->prepare(
            'SELECT COUNT(*) FROM shifts WHERE team_id = :team_id AND date_value BETWEEN :from_date AND :until_date'
        );
        $existingQuery->execute([
            'team_id' => $teamId,
            'from_date' => sprintf('%04d-01-01', $year),
            'until_date' => sprintf('%04d-12-31', $year),
        ]);
        $best['existing_shift_count'] = (int) $existingQuery->fetchColumn();
        $best['preview_hash'] = hash('sha256', json_encode([
            'year' => $best['year'],
            'start_week' => $best['selected_start_week'],
            'shifts' => $best['shifts'],
            'conflicts' => $best['conflicts'],
            'employee_report' => $best['employee_report'],
            'multiple_absences' => $best['multiple_absences'],
            'provisional_absence_dates' => $best['provisional_absence_dates'],
            'provisional_warnings' => $best['provisional_warnings'],
            'replacement_count' => $best['replacement_count'],
            'existing_shift_count' => $best['existing_shift_count'],
            'include_provisional' => $includeProvisional,
        ], JSON_THROW_ON_ERROR));

        return $best;
    }

    /** Berechnet einen einzelnen Matrixstart und bewertet Besetzung und Verteilung. */
    private function buildPreview(
        int $teamId,
        int $year,
        bool $includeProvisional,
        array $slots,
        int $weekOffset
    ): array {
        $start = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        $anchor = new DateTimeImmutable('2026-12-28');
        $totalDays = (int) $start->diff($end)->format('%a') + 1;

        $people = [];
        $ids = [];
        foreach ($slots as $slot) {
            $id = (int) $slot['employee_user_id'];
            $ids[] = $id;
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

        $shifts = [];
        $conflicts = [];
        $provisionalWarnings = [];
        $replacementCount = 0;
        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $dateKey = $date->format('Y-m-d');
            $weekday = (int) $date->format('N');
            $daysFromAnchor = (int) $anchor->diff($date)->format('%a');
            $matrixWeek = (int) floor($daysFromAnchor / 7);
            $matrixRow = YearPlanningRules::matrixRow($matrixWeek, $weekOffset);
            $dailyTasks = [];
            $dailyShifts = YearPlanningRules::dailyShifts($date, $matrixRow);
            foreach ($dailyShifts as $shiftIndex => $shift) {
                $dailyTasks[] = [
                    'date' => $dateKey,
                    'code' => $shift['code'],
                    'name' => $shift['name'],
                    'family' => $shift['family'],
                    'is_night' => $shift['is_night'],
                    'start' => $shift['start'],
                    'end' => $shift['end'],
                    'start_at' => $shift['start_at'],
                    'end_at' => $shift['end_at'],
                    'base_employee_id' => (int) $slots[array_search($shift['code'], $matrixRow, true)]['employee_user_id'],
                    'weekend_start' => YearPlanningRules::weekendStart($date, $shift['code']),
                    'credited_minutes' => $shift['is_night'] ? $nightCreditMinutes : 480,
                ];
            }

            foreach ($dailyTasks as $task) {
                $candidates = [];
                foreach ($people as $id => $person) {
                    if ($this->isAbsentForShift($absences, $id, $task['start_at'], $task['end_at'], $includeProvisional)) {
                        continue;
                    }

                    $lastEnd = $person['last_end'];
                    $previous = $person['last_shift'];
                    $sameShiftContinuation = YearPlanningRules::isSameShiftContinuation(
                        $previous,
                        $task['code'],
                        $dateKey
                    );

                    // Ein laufender fest definierter Shift darf an seinen Folgetagen fortgesetzt
                    // werden. Nach seinem Ende müssen vollständige freie Kalendertage liegen.
                    if ($previous !== null && !$sameShiftContinuation && $lastEnd instanceof DateTimeImmutable) {
                        $minimumFreeDays = YearPlanningRules::minimumFreeDaysAfter((string) $previous['code']);
                        $earliestNextDate = $lastEnd->setTime(0, 0)->modify('+' . ($minimumFreeDays + 1) . ' days');
                        if ($task['start_at']->setTime(0, 0) < $earliestNextDate) {
                            continue;
                        }
                    }

                    // Die Matrixzuordnung bleibt ein sinnvoller Startpunkt, darf aber
                    // eine gleichmäßige Gesamt- und Nachtdienstbelastung nicht überstimmen.
                    $score = $id === $task['base_employee_id'] ? 0.0 : 3.5;

                    // Vertragsstunden beeinflussen die Rotation nicht; gezählt werden reale Dienste.
                    $score += $person['assignments'] * 1.0;
                    if ($task['is_night']) {
                        $score += $person['night_assignments'] * 2.2;
                    }
                    $score += $person['family_counts'][$task['family']] * 1.0;
                    if (!$includeProvisional && $this->isProvisionallyAbsentForShift($absences, $id, $task['start_at'], $task['end_at'])) {
                        $score += 15.0; // Vorläufige Abwesenheiten werden als weiche Einschränkung berücksichtigt.
                    }

                    // Vertragsstunden sind die maßgebliche Basis; überproportionale Anrechnung wird vermieden.
                    $targetToDate = $this->targetMinutesThroughDate($contracts[$id] ?? [], $date, $year);
                    $targetFullYear = $this->targetMinutesForYear($contracts[$id] ?? [], $year);
                    $projectedDifference = $person['credited_minutes'] + $task['credited_minutes'] - $targetToDate;
                    $score += ($projectedDifference / max(600.0, $targetFullYear)) * 55.0;

                    // Wochenenddienste möglichst verteilen und mindestens zwei freie Wochenenden je Monat anstreben.
                    if ($task['weekend_start'] !== null) {
                        $weekendKey = $this->weekendKey($task['weekend_start']);
                        $alreadyThisWeekend = isset($person['weekends'][$weekendKey]);
                        $monthKey = substr($task['weekend_start'], 0, 7);
                        $weekendsThisMonth = 0;
                        foreach (array_keys($person['weekends']) as $workedWeekend) {
                            if (str_starts_with($workedWeekend, $monthKey . '|')) {
                                $weekendsThisMonth++;
                            }
                        }
                        $score += $weekendsThisMonth * 5.0;
                        if ($alreadyThisWeekend) {
                            $score -= 8.0; // Zusammenhängende Wochenendfolge nicht unnötig auf mehrere Personen verteilen.
                        }
                    }

                    // Zusammenhängende Einsätze desselben festen Shifts bilden eine Dienstserie.
                    // Nach Nachtdienstserien wird zusätzliche Erholung ausdrücklich bevorzugt.
                    if ($previous !== null) {
                        if ($sameShiftContinuation) {
                            $score -= 12.0;
                        } else {
                            $freeDays = YearPlanningRules::fullFreeDaysBetween($lastEnd, $task['start_at']);
                            if ($previous['is_night']) {
                                $score += max(0, 5 - $freeDays) * 2.0;
                            } elseif ($freeDays === 1) {
                                // Ein zweiter freier Tag ist bei Tag-/Spätdiensten wünschenswert.
                                $score += 2.5;
                            }

                            // Die gewünschte Reihenfolge FD -> SD -> ND bleibt ein weiches Ziel.
                            $order = ['FD' => 1, 'SD' => 2, 'ND' => 3];
                            if (($order[$task['family']] ?? 0) > ($order[$previous['family']] ?? 0)) {
                                $score -= 2.0;
                            } elseif (($order[$task['family']] ?? 0) < ($order[$previous['family']] ?? 0)) {
                                $score += 3.0;
                            }
                        }
                    }

                    $candidates[] = ['id' => (int) $id, 'score' => $score];
                }

                usort($candidates, static fn (array $a, array $b): int => $a['score'] <=> $b['score']);
                if ($candidates === []) {
                    $suggestion = $this->suggestSubstitute($people, $absences, $includeProvisional, $task['start_at'], $task['end_at']);
                    $conflicts[] = [
                        'date' => $dateKey,
                        'code' => $task['code'],
                        'message' => 'Keine konfliktfreie Besetzung unter Berücksichtigung von Abwesenheit und Ruhezeit möglich.',
                        'base_employee' => $people[$task['base_employee_id']]['name'],
                        'suggested_substitute' => $suggestion,
                    ];
                    continue;
                }

                $chosenId = $candidates[0]['id'];
                $person = &$people[$chosenId];
                $previous = $person['last_shift'];
                // Die Fortsetzung für die tatsächlich ausgewählte Person neu bestimmen;
                // die Kandidatenschleife kann zuletzt eine andere Person geprüft haben.
                $sameShiftContinuation = YearPlanningRules::isSameShiftContinuation(
                    $previous,
                    $task['code'],
                    $dateKey
                );
                $isNewBlock = !$sameShiftContinuation;
                if ($isNewBlock) {
                    $person['blocks']++;
                }

                $restHours = null;
                if ($previous !== null && $previous['is_night']) {
                    $restHours = ($task['start_at']->getTimestamp() - $person['last_end']->getTimestamp()) / 3600;
                    $current = $person['min_rest_after_night'];
                    $person['min_rest_after_night'] = $current === null ? $restHours : min($current, $restHours);
                }

                if ($person['last_duty_date'] === $dateKey) {
                    $person['current_consecutive_days'] = 1;
                } elseif ($person['last_duty_date'] === $date->modify('-1 day')->format('Y-m-d')) {
                    $person['current_consecutive_days']++;
                } else {
                    $person['current_consecutive_days'] = 1;
                }
                $person['max_consecutive_days'] = max($person['max_consecutive_days'], $person['current_consecutive_days']);
                $person['last_duty_date'] = $dateKey;
                $person['dates'][$dateKey] = true;
                $person['credited_minutes'] += $task['credited_minutes'];
                $person['assignments']++;
                $person['family_counts'][$task['family']]++;
                if ($task['is_night']) {
                    $person['night_assignments']++;
                }
                if ($task['weekend_start'] !== null) {
                    $weekendKey = $this->weekendKey($task['weekend_start']);
                    if (!isset($person['weekends'][$weekendKey])) {
                        $person['weekends'][$weekendKey] = ['saturday' => false, 'sunday' => false];
                    }
                    $person['weekends'][$weekendKey][$weekday === 7 ? 'sunday' : 'saturday'] = true;
                }

                $person['last_shift'] = [
                    'date' => $dateKey,
                    'code' => $task['code'],
                    'family' => $task['family'],
                    'is_night' => $task['is_night'],
                ];
                $person['last_end'] = $task['end_at'];

                if (!$includeProvisional && $this->isProvisionallyAbsentForShift($absences, $chosenId, $task['start_at'], $task['end_at'])) {
                    $provisionalWarnings[] = [
                        'date' => $dateKey,
                        'code' => $task['code'],
                        'employee_name' => $person['name'],
                        'message' => 'Der Dienst liegt in einer vorläufigen Abwesenheit.',
                    ];
                }

                $shifts[] = [
                    'date' => $dateKey,
                    'employee_id' => $chosenId,
                    'employee_name' => $person['name'],
                    'code' => $task['code'],
                    'type_name' => $task['name'],
                    'start_time' => $task['start'],
                    'end_time' => $task['end'],
                    'credited_minutes' => $task['credited_minutes'],
                    'base_employee_id' => $task['base_employee_id'],
                    'is_replacement' => $chosenId !== $task['base_employee_id'],
                ];
                if ($chosenId !== $task['base_employee_id']) {
                    $replacementCount++;
                }
                unset($person);
            }
        }

        $weekendSaturdays = $this->listWeekendSaturdays($start, $end);
        $report = [];
        $optimizationScore = count($conflicts) * 100000.0 + $replacementCount * 0.5;
        $averageAssignments = array_sum(array_column($people, 'assignments')) / max(1, count($people));
        $averageNightAssignments = array_sum(array_column($people, 'night_assignments')) / max(1, count($people));
        foreach ($people as $person) {
            $targetMinutes = $this->targetMinutesForYear($contracts[$person['id']] ?? [], $year);
            $actualMinutes = $person['credited_minutes'];
            $difference = $actualMinutes - $targetMinutes;
            $freeWeekends = 0;
            $partlyFreeWeekends = 0;
            foreach ($weekendSaturdays as $saturday) {
                $weekend = $person['weekends'][$this->weekendKey($saturday)] ?? null;
                if ($weekend === null) {
                    $freeWeekends++;
                } elseif (!$weekend['saturday'] || !$weekend['sunday']) {
                    $partlyFreeWeekends++;
                }
            }

            $monthlyWeekendShortfall = 0;
            $thirdPartlyFreeShortfall = 0;
            $weekendExceptions = [];
            foreach ($this->monthWeekendCounts($year) as $month => $count) {
                $worked = 0;
                $partlyFree = 0;
                foreach ($person['weekends'] as $weekendKey => $days) {
                    if (!str_starts_with($weekendKey, $month . '|')) {
                        continue;
                    }
                    $worked++;
                    if (!$days['saturday'] || !$days['sunday']) {
                        $partlyFree++;
                    }
                }
                $free = $count - $worked;
                $monthlyWeekendShortfall += max(0, 2 - $free);
                if ($free >= 2 && $partlyFree < 1) {
                    $thirdPartlyFreeShortfall++;
                }
                if ($free < 2 || $partlyFree < 1) {
                    $weekendExceptions[] = [
                        'month' => $month,
                        'free_weekends' => $free,
                        'partly_free_weekends' => $partlyFree,
                        'note' => $free < 2
                            ? 'Weniger als zwei vollständig freie Wochenenden.'
                            : 'Kein zusätzliches teilweise freies Wochenende.',
                    ];
                }
            }

            $targetHours = $targetMinutes / 60;
            $actualHours = $actualMinutes / 60;
            $differenceHours = $difference / 60;
            // Vertragsstunden sind bewusst kein Optimierungsziel der automatischen Grundrotation.
            // Die Differenz bleibt als Information für die spätere manuelle Ergänzung sichtbar.
            $optimizationScore += $monthlyWeekendShortfall * 4.0;
            $optimizationScore += $thirdPartlyFreeShortfall * 1.5;
            $optimizationScore += abs($person['assignments'] - $averageAssignments) * 2.0;
            $optimizationScore += abs($person['night_assignments'] - $averageNightAssignments) * 3.0;
            $optimizationScore += $person['blocks'] * 0.3;
            $optimizationScore += max(0, $person['max_consecutive_days'] - 5) * 2.0;

            $report[] = [
                'employee_id' => $person['id'],
                'employee_name' => $person['name'],
                'contract_missing' => $this->weeklyHoursAt($contracts[$person['id']] ?? [], sprintf('%04d-01', $year)) <= 0,
                'weekly_hours' => $this->weeklyHoursAt($contracts[$person['id']] ?? [], $year . '-01'),
                'target_hours' => round($targetHours, 1),
                'credited_hours' => round($actualHours, 1),
                'difference_hours' => round($differenceHours, 1),
                'assignments' => $person['assignments'],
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

        $multipleAbsences = $this->buildAbsenceOverview($absences, $start, $end, $includeProvisional);
        $provisionalAbsenceDates = $this->buildProvisionalAbsenceOverview($absences, $start, $end);
        return [
            'year' => $year,
            'selected_start_week' => $weekOffset + 1,
            'shifts' => $shifts,
            'conflicts' => $conflicts,
            'provisional_warnings' => $provisionalWarnings,
            'employee_report' => $report,
            'multiple_absences' => $multipleAbsences,
            'provisional_absence_dates' => $provisionalAbsenceDates,
            'provisional_absences' => $includeProvisional,
            'shift_count' => count($shifts),
            'replacement_count' => $replacementCount,
            'night_credit_percent' => $nightPercent,
            'optimization_score' => $optimizationScore,
            'total_days' => $totalDays,
            'min_rest_hours' => self::MIN_REST_HOURS,
        ];
    }

    /**
     * Berücksichtigt vorhandene Dienste unmittelbar vor dem Planungsjahr.
     * Das ist insbesondere für Nachtdienste wichtig, die am 1. Januar noch laufen
     * oder deren Ruhezeit in den ersten Planungstag hineinreicht.
     */
    private function seedPriorAssignments(int $teamId, array $ids, DateTimeImmutable $yearStart, array &$people): void
    {
        // Drei Vortage reichen aus, um einen ND zu erfassen, dessen zwei volle Ruhetage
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
                    $people[$id]['weekends'][$key] = ['saturday' => false, 'sunday' => false];
                }
                $people[$id]['weekends'][$key][$weekday === 7 ? 'sunday' : 'saturday'] = true;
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
    public function operationalConflicts(int $teamId, int $year): array
    {
        $this->assertRotationTeam($teamId);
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
            'from_date' => $yearStart->modify('-2 days')->format('Y-m-d'),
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
                    $minimumFreeDays = YearPlanningRules::minimumFreeDaysAfter((string) $previous['code']);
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
                    $endAt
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
        DateTimeImmutable $targetEnd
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
                if ($targetStart < $otherEnd->modify('+' . self::MIN_REST_HOURS . ' hours')
                    && $targetEnd->modify('+' . self::MIN_REST_HOURS . ' hours') > $otherStart) {
                    $available = false;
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
        string $expectedHash
    ): array {
        if (!preg_match('/^[a-f0-9]{64}$/', $expectedHash)) {
            throw new RuntimeException('Die Vorschaukennung ist ungültig. Bitte neu berechnen.');
        }

        $this->db->beginTransaction();
        try {
            // Sperrt das Team während der Übernahme gegen eine parallele zweite Übernahme.
            $teamLock = $this->db->prepare('SELECT id FROM teams WHERE id = :team_id FOR UPDATE');
            $teamLock->execute(['team_id' => $teamId]);
            if ($teamLock->fetchColumn() === false) {
                throw new RuntimeException('Das ausgewählte Team wurde nicht gefunden.');
            }

            $from = sprintf('%04d-01-01', $year);
            $until = sprintf('%04d-12-31', $year);
            $existing = $this->db->prepare(
                'SELECT id FROM shifts
                 WHERE team_id = :team_id AND date_value BETWEEN :from_date AND :until_date
                 FOR UPDATE'
            );
            $existing->execute(['team_id' => $teamId, 'from_date' => $from, 'until_date' => $until]);
            if ($existing->fetchColumn() !== false) {
                throw new RuntimeException('Im Zieljahr sind bereits Dienste vorhanden. Es wurde nichts überschrieben.');
            }

            $preview = $this->preview($teamId, $year, $includeProvisional);
            if (!hash_equals($expectedHash, $preview['preview_hash'])) {
                throw new RuntimeException('Die Planungsgrundlagen haben sich seit der Vorschau geändert. Bitte neu berechnen und erneut prüfen.');
            }
            if ($preview['conflicts'] !== []) {
                throw new RuntimeException('Die Vorschau enthält unbesetzte Dienste. Bitte zuerst die Konflikte lösen.');
            }
            foreach ($preview['employee_report'] as $employeeReport) {
                if ($employeeReport['contract_missing']) {
                    throw new RuntimeException('Für alle sechs Rotationsmitglieder müssen Wochenstunden ab Januar des Planungsjahres hinterlegt sein.');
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
                    'include_provisional' => $includeProvisional,
                    'selected_start_week' => $preview['selected_start_week'],
                    'preview_hash' => $preview['preview_hash'],
                ], JSON_THROW_ON_ERROR),
                'report_json' => json_encode([
                    'shift_count' => $preview['shift_count'],
                    'replacement_count' => $preview['replacement_count'],
                    'alternatives' => $preview['alternatives'],
                    'provisional_warnings' => $preview['provisional_warnings'],
                    'provisional_absence_dates' => $preview['provisional_absence_dates'],
                    'employee_report' => $preview['employee_report'],
                    'multiple_absences' => $preview['multiple_absences'],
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
                    'shift_count' => $preview['shift_count'],
                    'replacement_count' => $preview['replacement_count'],
                    'selected_start_week' => $preview['selected_start_week'],
                    'preview_hash' => $preview['preview_hash'],
                ], JSON_THROW_ON_ERROR),
            ]);

            $this->db->commit();
            return [
                'created' => $preview['shift_count'],
                'year' => $year,
                'selected_start_week' => $preview['selected_start_week'],
            ];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }
}
