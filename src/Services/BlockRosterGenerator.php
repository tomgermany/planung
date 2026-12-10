<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use RuntimeException;

/**
 * Tagesgenauer Beam-Search-Generator für das 2-/4-Tage-Blockmodell.
 *
 * Pro Kalendertag werden Früh-, Spät- und Nachtdienst lückenlos besetzt.
 * Jede Person kann nur einen Dienst gleichzeitig übernehmen. Blöcke werden
 * ausschließlich nach zwei oder vier Einsatztagen beendet.
 */
final class BlockRosterGenerator
{
    private const FAMILIES = ['F', 'S', 'N'];
    private const BEAM_WIDTH = 150;

    /**
     * @param array<int,array{id:int,name:string,weekly_hours:float}> $employees
     * @param array<int,array{start_date:string,end_date:string,employee_user_id:int,absence_status:string}> $absences
     * @return array{shifts:array,score:float,diagnostics:array}
     */
    public function generate(
        int $year,
        array $employees,
        array $absences = [],
        bool $includeProvisional = false,
        float $nightCreditPercent = 12.5,
        array $priorShifts = []
    ): array {
        if (count($employees) !== 6) {
            throw new RuntimeException('Das Blockmodell benötigt genau sechs aktive Mitarbeiter einschließlich der Teamleitung.');
        }
        if ($year < 2027 || $year > 2035) {
            throw new RuntimeException('Das Planungsjahr muss zwischen 2027 und 2035 liegen.');
        }

        $ids = array_map(static fn(array $e): int => (int) $e['id'], $employees);
        if (count(array_unique($ids)) !== 6 || in_array(0, $ids, true)) {
            throw new RuntimeException('Die sechs Mitarbeiter müssen unterschiedliche gültige IDs besitzen.');
        }

        $targets = [];
        $contractTargetsMinutes = [];
        $totalHours = 0.0;
        foreach ($employees as $employee) {
            $hours = max(0.01, (float) ($employee['weekly_hours'] ?? 0));
            $targets[(int) $employee['id']] = $hours;
            $contractTargetsMinutes[(int) $employee['id']] = $hours * 52.142857 * 60;
            $totalHours += $hours;
        }
        foreach ($targets as $id => $hours) {
            $targets[$id] = $hours / $totalHours;
        }

        $absenceMap = $this->buildAbsenceMap($absences, $includeProvisional);
        $start = new DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));

        $initialPeople = [];
        foreach ($employees as $employee) {
            $id = (int) $employee['id'];
            $initialPeople[$id] = [
                'family' => null,
                'block_days' => 0,
                'cooldown' => 0,
                'last_family' => null,
                'load' => 0,
                'credited_minutes' => 0,
                'family_load' => ['F' => 0, 'S' => 0, 'N' => 0],
                'blocks' => 0,
                'weekend_count' => 0,
                'last_weekend_key' => null,
            ];
        }

        $this->seedPriorAssignments($initialPeople, $priorShifts, $start);

        $beam = [[
            'people' => $initialPeople,
            'assignments' => [],
            'weekend_workers' => [],
            'forced_days' => [],
            'penalty' => 0.0,
        ]];

        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $dateKey = $date->format('Y-m-d');
            $weekendKeys = [];
            foreach (self::FAMILIES as $family) {
                $weekendKeys[$family] = $this->weekendKeyForAssignment($dateKey, $family);
            }
            // Kandidaten werden direkt nach ihrem Folgezustand gruppiert. So wächst
            // kein vollständiger Tages-Kandidatenstapel (bis zu 150 x 120 Zustände)
            // mit jeweils kopierter Jahreshistorie im Arbeitsspeicher.
            $nextBeamGroups = [];

            foreach ($beam as $state) {
                // Zuerst werden vollständige, regelkonforme Tagesbelegungen gesucht.
                // Gibt es keine, erzeugt die Suche Teilbelegungen. Nicht besetzbare
                // Dienste bleiben ausdrücklich offen und werden als Kollision gemeldet.
                $options = $this->dailyOptions($state['people'], $dateKey, $absenceMap);
                $partialDay = $options === [];
                if ($partialDay) {
                    $options = $this->partialDailyOptions($state['people'], $dateKey, $absenceMap);
                }
                foreach ($options as $option) {
                    $optionForcedDay = false;
                    $people = $state['people'];
                    $dailyPenalty = 0.0;
                    $assignment = [];
                    $weekendWorkers = $state['weekend_workers'];
                    $validOption = true;
                    // Null steht für eine bewusst offen gelassene Schicht.
                    $familyByEmployee = [];
                    foreach ($option as $family => $employeeId) {
                        if ($employeeId !== null) {
                            $familyByEmployee[$employeeId] = $family;
                        } else {
                            $dailyPenalty += 100000.0;
                        }
                    }

                    // Erst alle nicht fortgesetzten Blöcke abschließen und Ruhezeiten zählen.
                    foreach ($people as $id => &$person) {
                        $family = $familyByEmployee[$id] ?? null;
                        if ($optionForcedDay && $person['family'] !== null
                            && $family !== null && $family !== $person['family']) {
                            // Eine Notbesetzung darf einen laufenden Block
                            // notfalls unterbrechen; die Verletzung wird bewertet
                            // und der Tag in der Vorschau als Konflikt markiert.
                            $dailyPenalty += 2500.0;
                            if (!in_array($person['block_days'], [2, 4], true)) {
                                $dailyPenalty += 1000.0;
                            }
                            $person['family'] = null;
                            $person['block_days'] = 0;
                            $person['cooldown'] = 0;
                        }
                        if ($person['family'] !== null && $family === null) {
                            if (!in_array($person['block_days'], [2, 4], true)) {
                                $dailyPenalty += 2500.0;
                                $optionForcedDay = true;
                            }
                            $person['cooldown'] = $person['family'] === 'N' ? 4 : 1; // Nacht: Folgetag bis 06:00 plus drei volle freie Kalendertage.
                            $person['family'] = null;
                            $person['block_days'] = 0;
                            $person['blocks']++;
                        } elseif ($person['family'] === null && $person['cooldown'] > 0) {
                            $person['cooldown']--;
                        }

                        if ($family !== null) {
                            if ($person['family'] === null) {
                                if ($person['cooldown'] > 0) {
                                    $dailyPenalty += 2000.0 + (100.0 * $person['cooldown']);
                                    $person['cooldown'] = 0;
                                    $optionForcedDay = true;
                                }
                                $person['family'] = $family;
                                $person['block_days'] = 1;
                                if ($person['last_family'] !== null) {
                                    $dailyPenalty += BlockPlanningRules::transitionPenalty(
                                        $person['last_family'],
                                        $family
                                    );
                                }
                            } else {
                                // Nach zwei Tagen ist das Beenden eines Blocks ausdrücklich
                                // eine attraktive Option. Viererblöcke bleiben möglich,
                                // werden aber nur gewählt, wenn sie die Gesamtplanung verbessern.
                                if ($person['block_days'] >= 4) {
                                    $dailyPenalty += 2500.0;
                                    $optionForcedDay = true;
                                } elseif ($person['block_days'] === 2) {
                                    $dailyPenalty += 0.75;
                                } elseif ($person['block_days'] === 3) {
                                    // Viererblöcke sind erlaubt, sollen aber nicht zu
                                    // gleichzeitigen Ruhephasen mehrerer Kräfte führen.
                                    $dailyPenalty += 3.0;
                                }
                                $person['block_days']++;
                            }
                            $person['last_family'] = $family;
                            $person['load']++;
                            $person['credited_minutes'] += $family === 'N'
                                ? (int) round(480 * $nightCreditPercent / 100)
                                : 480;
                            $person['family_load'][$family]++;
                            $weekendKey = $weekendKeys[$family];
                            if ($weekendKey !== null && $person['last_weekend_key'] !== $weekendKey) {
                                $person['weekend_count']++;
                                $person['last_weekend_key'] = $weekendKey;
                            }
                            if ($weekendKey !== null && !isset($weekendWorkers[$weekendKey][$id])) {
                                $workersAlreadyAssigned = count($weekendWorkers[$weekendKey] ?? []);
                                // Ein möglichst kleines Wochenendteam schafft mehr vollständig freie Wochenenden.
                                if ($workersAlreadyAssigned >= 3) {
                                    $dailyPenalty += 8.0 * ($workersAlreadyAssigned - 2);
                                }
                                $weekendWorkers[$weekendKey][$id] = true;
                            }
                            $assignment[$family] = $id;
                        }
                    }
                    unset($person);
                    if ($validOption) {
                        $fourthDayWorkers = 0;
                        foreach ($people as $personState) {
                            if ($personState['family'] !== null && $personState['block_days'] === 4) {
                                $fourthDayWorkers++;
                            }
                        }
                        // Blockenden staffeln, damit nicht mehrere Mitarbeiter am Folgetag
                        // gleichzeitig in ihre Ruhephase wechseln müssen.
                        $dailyPenalty += max(0, $fourthDayWorkers - 1) * 6.0;
                    }
                    if (!$validOption) {
                        continue;
                    }

                    if ($optionForcedDay) {
                        foreach ($option as $employeeId) {
                            if ($employeeId !== null && isset($absenceMap[$dateKey][$employeeId])) {
                                $dailyPenalty += 10000.0;
                            }
                        }
                    }

                    // Jede Tagesposition wird gespeichert, auch wenn sie offen bleibt.
                    $openShifts = $state['open_shifts'] ?? [];
                    foreach ($option as $family => $employeeId) {
                        $assignment[$family] = $employeeId;
                        if ($employeeId === null) {
                            $openShifts[] = [
                                'date' => $dateKey,
                                'family' => $family,
                                'reason' => 'Keine regelkonforme Besetzung aus dem vorhandenen Team möglich (Abwesenheit, Blockbindung oder Ruhezeit).',
                            ];
                        }
                    }

                    $candidate = [
                        'people' => $people,
                        'assignments' => $state['assignments'] + [$dateKey => $assignment],
                        'weekend_workers' => $weekendWorkers,
                        'open_shifts' => $openShifts,
                        'forced_days' => $optionForcedDay
                            ? array_values(array_unique(array_merge($state['forced_days'] ?? [], [$dateKey])))
                            : ($state['forced_days'] ?? []),
                        'penalty' => $state['penalty'] + $dailyPenalty
                            + $this->loadImbalancePenalty($people, $targets, $contractTargetsMinutes),
                    ];

                    // Nur die drei besten Kandidaten je identischem Verfügbarkeitszustand
                    // behalten. Die Gruppierung erfolgt sofort statt erst nach Erzeugung
                    // sämtlicher Kombinationen des Tages.
                    $signature = $this->availabilitySignature($candidate['people']);
                    if (!isset($nextBeamGroups[$signature])) {
                        $nextBeamGroups[$signature] = [$candidate];
                    } else {
                        $nextBeamGroups[$signature][] = $candidate;
                        usort(
                            $nextBeamGroups[$signature],
                            static fn(array $a, array $b): int => $a['penalty'] <=> $b['penalty']
                        );
                        $nextBeamGroups[$signature] = array_slice($nextBeamGroups[$signature], 0, 3);
                    }

                    // Begrenzung auch der Zahl unterschiedlicher Zustände. Damit bleibt
                    // der Speicherverbrauch unabhängig von der Zahl der Tageskombinationen.
                    if (count($nextBeamGroups) > self::BEAM_WIDTH * 2) {
                        uasort(
                            $nextBeamGroups,
                            static fn(array $a, array $b): int => $a[0]['penalty'] <=> $b[0]['penalty']
                        );
                        $nextBeamGroups = array_slice($nextBeamGroups, 0, self::BEAM_WIDTH, true);
                    }
                }
            }

            if ($nextBeamGroups === []) {
                // Sicherheitsnetz: Auch bei einem vollständig festgefahrenen Zustand
                // muss der Generator weiterlaufen. Drei offene Positionen sind besser
                // als ein Abbruch oder eine unzulässige Zuweisung.
                $fallback = $beam[0];
                $fallback['assignments'][$dateKey] = ['F' => null, 'S' => null, 'N' => null];
                $fallback['open_shifts'] = $fallback['open_shifts'] ?? [];
                foreach (self::FAMILIES as $family) {
                    $fallback['open_shifts'][] = [
                        'date' => $dateKey,
                        'family' => $family,
                        'reason' => 'Keine regelkonforme Besetzung aus dem vorhandenen Team möglich.',
                    ];
                }
                $fallback['forced_days'][] = $dateKey;
                $fallback['penalty'] += 300000.0;
                $beam = [$fallback];
                continue;
            }

            $diverseBeam = [];
            foreach ($nextBeamGroups as $candidates) {
                foreach ($candidates as $candidate) {
                    $diverseBeam[] = $candidate;
                }
            }
            usort($diverseBeam, static fn(array $a, array $b): int => $a['penalty'] <=> $b['penalty']);
            // Keine harte Folgetags-Vorauswahl: Ein heute guter Zustand darf
            // nicht allein deshalb verschwinden, weil morgen nur eine
            // konfliktbehaftete Notbesetzung möglich ist. Diese wird am
            // betreffenden Tag erzeugt und anschließend ausdrücklich markiert.
            $beam = array_slice($diverseBeam, 0, self::BEAM_WIDTH);
        }

        // Ein am 31.12. laufender Block darf im Folgejahr fortgesetzt werden.
        // Deshalb sind nur die inneren Blöcke zwingend abgeschlossen; die
        // Jahresgrenze ist ausdrücklich eine mögliche Blockgrenze.
        $validFinal = $beam;

        usort($validFinal, static fn(array $a, array $b): int => $a['penalty'] <=> $b['penalty']);
        $best = $validFinal[0];
        $shifts = [];
        foreach ($best['assignments'] as $date => $assignment) {
            foreach (self::FAMILIES as $family) {
                $employeeId = $assignment[$family] ?? null;
                $times = match ($family) {
                    'F' => ['06:00:00', '14:00:00', 'Frühdienst', 'FD'],
                    'S' => ['14:00:00', '22:00:00', 'Spätdienst', 'SD'],
                    'N' => ['22:00:00', '06:00:00', 'Nachtdienst', 'ND'],
                };
                $shifts[] = [
                    'date' => $date,
                    'employee_id' => $employeeId,
                    'is_open' => $employeeId === null,
                    'family' => $family,
                    'code' => $times[3],
                    'type_name' => $times[2],
                    'start_time' => $times[0],
                    'end_time' => $times[1],
                    'credited_minutes' => $employeeId === null ? 0 : ($family === 'N'
                        ? (int) round(480 * $nightCreditPercent / 100)
                        : 480),
                ];
            }
        }

        return [
            'shifts' => $shifts,
            'score' => (float) $best['penalty'],
            'diagnostics' => [
                'algorithm' => 'beam_search_daily_2_4_day_blocks',
                'beam_width' => self::BEAM_WIDTH,
                'days' => count($best['assignments']),
                'employees' => count($employees),
                'open_blocks_at_year_end' => count(array_filter(
                    $best['people'],
                    static fn(array $person): bool => $person['family'] !== null
                )),
                'forced_days' => $best['forced_days'] ?? [],
                'open_shifts' => $best['open_shifts'] ?? [],
            ],
        ];
    }

    /**
     * Übernimmt die letzten Dienste vor dem Planungsjahr in den Startzustand.
     * Dadurch werden laufende Blöcke und Ruhezeiten über den Jahreswechsel hinweg
     * nicht abgeschnitten.
     */
    private function seedPriorAssignments(array &$people, array $priorShifts, DateTimeImmutable $yearStart): void
    {
        $byEmployee = [];
        foreach ($priorShifts as $shift) {
            $id = (int) ($shift['employee_user_id'] ?? 0);
            if (!isset($people[$id])) continue;
            $code = strtoupper((string) ($shift['type_code'] ?? ''));
            $family = str_starts_with($code, 'N') ? 'N'
                : (str_starts_with($code, 'S') ? 'S'
                    : (str_starts_with($code, 'F') ? 'F' : null));
            if ($family === null) continue;
            $byEmployee[$id][] = [
                'date' => (string) $shift['date_value'],
                'family' => $family,
                'start_time' => (string) ($shift['start_time'] ?? '00:00:00'),
                'end_time' => (string) ($shift['end_time'] ?? '00:00:00'),
            ];
        }

        $previousDate = $yearStart->modify('-1 day')->format('Y-m-d');
        foreach ($byEmployee as $id => $items) {
            usort($items, static fn(array $a, array $b): int => strcmp($a['date'] . $a['start_time'], $b['date'] . $b['start_time']));
            $last = $items[count($items) - 1];
            $family = $last['family'];
            $people[$id]['last_family'] = $family;

            if ($last['date'] === $previousDate) {
                // Ein am 31.12. laufender Block muss am Jahresanfang fortgesetzt
                // oder nach seiner regulären Länge beendet werden.
                $length = 1;
                $expectedDate = (new DateTimeImmutable($last['date']))->modify('-1 day')->format('Y-m-d');
                for ($index = count($items) - 2; $index >= 0; $index--) {
                    if ($items[$index]['date'] !== $expectedDate || $items[$index]['family'] !== $family) {
                        break;
                    }
                    $length++;
                    $expectedDate = (new DateTimeImmutable($expectedDate))->modify('-1 day')->format('Y-m-d');
                }
                $people[$id]['family'] = $family;
                $people[$id]['block_days'] = min(4, $length);
                continue;
            }

            $endAt = new DateTimeImmutable($last['date'] . ' ' . $last['end_time']);
            $startAt = new DateTimeImmutable($last['date'] . ' ' . $last['start_time']);
            if ($endAt <= $startAt) {
                $endAt = $endAt->modify('+1 day');
            }
            $requiredDays = $family === 'N' ? 3 : 1;
            $earliestNext = $endAt->setTime(0, 0)->modify('+' . ($requiredDays + 1) . ' days');
            if ($earliestNext > $yearStart) {
                $people[$id]['cooldown'] = (int) $yearStart->diff($earliestNext)->format('%a');
            }
        }
    }

    /** Erstellt alle Tagesbelegungen mit je einer Person pro Schichtfamilie. */
    private function dailyOptions(array $people, string $date, array $absenceMap): array
    {
        $eligible = ['F' => [], 'S' => [], 'N' => []];
        // Datumsobjekte einmal pro Tag statt für jede Person und Schicht neu erzeugen.
        $day = new DateTimeImmutable($date);
        $tomorrow = $day->modify('+1 day')->format('Y-m-d');
        $dayAfterTomorrow = $day->modify('+2 days')->format('Y-m-d');

        foreach ($people as $id => $person) {
            $absentToday = isset($absenceMap[$date][$id]);
            $absentTomorrow = isset($absenceMap[$tomorrow][$id]);
            $absentDayAfterTomorrow = isset($absenceMap[$dayAfterTomorrow][$id]);
            if ($absentToday) {
                continue;
            }

            foreach (self::FAMILIES as $family) {
                if ($family === 'N' && $absentTomorrow) {
                    continue;
                }
                if ($person['family'] !== null) {
                    if ($person['family'] === $family && $person['block_days'] < 4) {
                        // Ein neuer Block oder die Verlängerung eines Zweierblocks
                        // braucht den Folgetag, sonst könnte ein Einzel-/Dreierblock entstehen.
                        if (in_array($person['block_days'], [0, 2], true)
                            &&  $absentTomorrow) {
                            continue;
                        }
                        // Wird ein Zweierblock auf vier Tage verlängert, müssen
                        // sowohl der dritte als auch der vierte Einsatztag verfügbar sein.
                        // Nach dem dritten Tag darf ein Block nicht vorzeitig enden.
                        if ($person['block_days'] === 2 && $absentDayAfterTomorrow) {
                            continue;
                        }
                        $eligible[$family][] = (int) $id;
                    }
                } elseif ($person['cooldown'] === 0) {
                    $canStart = !$absentTomorrow;
                    // Ein Nachtblock muss mindestens zwei Nachtdienste umfassen;
                    // der zweite endet erst am Morgen des übernächsten Tages.
                    if ($family === 'N' && isset($absenceMap[$dayAfterTomorrow][$id])) {
                        $canStart = false;
                    }
                    if ($canStart) {
                        $eligible[$family][] = (int) $id;
                    }
                }
            }
        }

        $options = [];
        foreach ($eligible['F'] as $f) {
            foreach ($eligible['S'] as $s) {
                if ($s === $f) continue;
                foreach ($eligible['N'] as $n) {
                    if ($n === $f || $n === $s) continue;
                    $options[] = ['F' => $f, 'S' => $s, 'N' => $n];
                }
            }
        }
        if ($options !== []) {
            return $options;
        }

        // Es gibt keine vollständige Tagesbesetzung. Erzeuge Kombinationen mit
        // mindestens einer offenen Position; vorhandene Kräfte werden weiterhin
        // nur dann zugeordnet, wenn sie für die jeweilige Schicht verfügbar sind.
        $choices = [];
        foreach (self::FAMILIES as $family) {
            $choices[$family] = $eligible[$family];
            $choices[$family][] = null;
        }
        $partial = [];
        foreach ($choices['F'] as $f) {
            foreach ($choices['S'] as $s) {
                if ($f !== null && $s !== null && $s === $f) continue;
                foreach ($choices['N'] as $n) {
                    $assigned = array_values(array_filter([$f, $s, $n], static fn($id): bool => $id !== null));
                    if (count($assigned) !== count(array_unique($assigned))) continue;
                    $partial[] = ['F' => $f, 'S' => $s, 'N' => $n];
                }
            }
        }
        usort($partial, static function (array $a, array $b): int {
            $countA = count(array_filter($a, static fn($id): bool => $id !== null));
            $countB = count(array_filter($b, static fn($id): bool => $id !== null));
            return $countB <=> $countA;
        });
        return $partial;
    }

    /**
     * Liefert bei einer Sackgasse alle eindeutigen Tagesbesetzungen.
     * Die Bewertung bevorzugt verfügbare Kräfte und vermeidet zusätzliche
     * Block-/Ruhezeitverletzungen so weit wie möglich.
     */
    private function emergencyDailyOptions(array $people, string $date, array $absenceMap): array
    {
        $ids = array_keys($people);
        $options = [];
        foreach ($ids as $f) {
            foreach ($ids as $s) {
                if ($s === $f) continue;
                foreach ($ids as $n) {
                    if ($n === $f || $n === $s) continue;
                    $options[] = ['F' => (int) $f, 'S' => (int) $s, 'N' => (int) $n];
                }
            }
        }

        // Zunächst nach Abwesenheit, laufendem Block und Ruhezeit sortieren.
        usort($options, static function (array $a, array $b) use ($people, $date, $absenceMap): int {
            $score = static function (array $option) use ($people, $date, $absenceMap): int {
                $penalty = 0;
                foreach ($option as $employeeId) {
                    $person = $people[$employeeId];
                    if (isset($absenceMap[$date][$employeeId])) $penalty += 10000;
                    if ($person['cooldown'] > 0) $penalty += 2000 + (100 * $person['cooldown']);
                }
                return $penalty;
            };
            return $score($a) <=> $score($b);
        });
        return $options;
    }

    /** Kompakter Schlüssel für künftige Verfügbarkeit, ohne die bisherige Historie. */
    private function availabilitySignature(array $people): string
    {
        $parts = [];
        foreach ($people as $id => $person) {
            $parts[] = implode(':', [
                $id,
                $person['family'] ?? '-',
                $person['block_days'],
                $person['cooldown'],
                $person['last_family'] ?? '-',
            ]);
        }
        return implode('|', $parts);
    }

    /** Liefert das zugehörige Samstagdatum für Wochenenddienste. */
    private function weekendKeyForAssignment(string $date, string $family): ?string
    {
        $day = new DateTimeImmutable($date);
        $weekday = (int) $day->format('N');
        if ($weekday === 7) {
            return $day->modify('-1 day')->format('Y-m-d');
        }
        if ($weekday === 6) {
            return $day->format('Y-m-d');
        }
        // Eine Freitagnacht beginnt am Freitag und läuft in den Samstag hinein.
        if ($weekday === 5 && $family === 'N') {
            return $day->modify('+1 day')->format('Y-m-d');
        }
        return null;
    }

    /** Abwesenheiten werden tagesgenau in eine schnelle Lookup-Tabelle umgewandelt. */
    private function buildAbsenceMap(array $absences, bool $includeProvisional): array
    {
        $map = [];
        foreach ($absences as $absence) {
            if (($absence['absence_status'] ?? 'fest') !== 'fest'
                && !($includeProvisional && ($absence['absence_status'] ?? '') === 'vorlaeufig')) {
                continue;
            }
            $id = (int) $absence['employee_user_id'];
            $from = new DateTimeImmutable((string) $absence['start_date']);
            $until = new DateTimeImmutable((string) $absence['end_date']);
            for ($date = $from; $date <= $until; $date = $date->modify('+1 day')) {
                $map[$date->format('Y-m-d')][$id] = true;
            }
        }
        return $map;
    }

    /** Bewertet die kumulierte Arbeitslast relativ zum individuellen Vertragsanteil. */
    private function loadImbalancePenalty(array $people, array $targets, array $contractTargetsMinutes): float
    {
        $ratios = [];
        foreach ($people as $id => $person) {
            $ratios[] = $person['load'] / max(0.0001, $targets[$id]);
        }
        $average = array_sum($ratios) / count($ratios);
        $variance = 0.0;
        foreach ($ratios as $ratio) {
            $variance += ($ratio - $average) ** 2;
        }
        $loadPenalty = $variance / count($ratios);

        // Wochenendbelastung wird ebenfalls proportional zum Vertragsumfang verteilt.
        $weekendRatios = [];
        foreach ($people as $id => $person) {
            $weekendRatios[] = $person['weekend_count'] / max(0.0001, $targets[$id]);
        }
        $weekendAverage = array_sum($weekendRatios) / count($weekendRatios);
        $weekendVariance = 0.0;
        foreach ($weekendRatios as $ratio) {
            $weekendVariance += ($ratio - $weekendAverage) ** 2;
        }
        $weekendPenalty = $weekendVariance / count($weekendRatios);

        // Früh-, Spät- und Nachtanteile sollen innerhalb der Vertragsanteile ausgewogen bleiben.
        $familyPenalty = 0.0;
        foreach (self::FAMILIES as $family) {
            $familyRatios = [];
            foreach ($people as $id => $person) {
                $familyRatios[] = $person['family_load'][$family] / max(0.0001, $targets[$id]);
            }
            $familyAverage = array_sum($familyRatios) / count($familyRatios);
            foreach ($familyRatios as $ratio) {
                $familyPenalty += (($ratio - $familyAverage) ** 2) / count($familyRatios);
            }
        }
        // Erst nach Belastung, Ruhezeiten, Wochenenden und Schichtfamilien wird
        // die Abweichung der gutgeschriebenen Vertragsstunden leicht mitbewertet.
        $creditRatios = [];
        foreach ($people as $id => $person) {
            $creditRatios[] = $person['credited_minutes'] / max(1.0, $contractTargetsMinutes[$id]);
        }
        $creditAverage = array_sum($creditRatios) / count($creditRatios);
        $creditVariance = 0.0;
        foreach ($creditRatios as $ratio) {
            $creditVariance += (($ratio - $creditAverage) ** 2) / count($creditRatios);
        }

        return $loadPenalty + (0.35 * $weekendPenalty) + (0.10 * $familyPenalty)
            + (0.01 * $creditVariance);
    }
}
