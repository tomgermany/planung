<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Legacy-Regeln für die bisherige Matrix sowie gemeinsame Schicht-Hilfsfunktionen.
 * Das neue 2-/4-Tage-Modell verwendet ergänzend BlockPlanningRules.
 */
final class YearPlanningRules
{
    /** Sechs-Wochen-Matrix; Spalten entsprechen den sechs Rotationsplätzen. */
    public const MATRIX = [
        ['ND-WE', 'FD-WE', 'ND', 'FD', 'SD', 'SD-WE'],
        ['FD-WE', 'ND', 'FD', 'SD', 'SD-WE', 'ND-WE'],
        ['ND', 'FD', 'SD', 'SD-WE', 'ND-WE', 'FD-WE'],
        ['FD', 'SD', 'SD-WE', 'ND-WE', 'FD-WE', 'ND'],
        ['SD', 'SD-WE', 'ND-WE', 'FD-WE', 'ND', 'FD'],
        ['SD-WE', 'ND-WE', 'FD-WE', 'ND', 'FD', 'SD'],
    ];

    /** Schichtdaten: Code => Name, Beginn, Ende, Familie, ist Nachtdienst. */
    public const SHIFT_TYPES = [
        'FD'    => ['Frühdienst', '06:00:00', '14:00:00', 'FD', false],
        'SD'    => ['Spätdienst', '14:00:00', '22:00:00', 'SD', false],
        'ND'    => ['Nachtdienst', '22:00:00', '06:00:00', 'ND', true],
        'FD-WE' => ['Frühdienst Wochenende', '06:00:00', '14:00:00', 'FD', false],
        'SD-WE' => ['Spätdienst Wochenende', '14:00:00', '22:00:00', 'SD', false],
        'ND-WE' => ['Nachtdienst Wochenende', '22:00:00', '06:00:00', 'ND', true],
    ];

    /** Liefert die Matrixzeile für eine Kalenderwoche und eine Startphase. */
    public static function matrixRow(int $weekIndex, int $weekOffset = 0): array
    {
        return self::MATRIX[($weekIndex + $weekOffset) % count(self::MATRIX)];
    }

    /** Prüft, an welchen Wochentagen eine Schichtart anfällt. ISO: Montag=1 bis Sonntag=7. */
    public static function isScheduled(string $code, int $weekday): bool
    {
        return match ($code) {
            // Werktagsblöcke laufen künftig Montag bis Donnerstag.
            'FD', 'SD', 'ND' => $weekday >= 1 && $weekday <= 4,
            // Wochenendblöcke umfassen Freitag bis Sonntag und bleiben ungeteilt.
            'FD-WE', 'SD-WE', 'ND-WE' => $weekday >= 5 && $weekday <= 7,
            default => false,
        };
    }

    /**
     * Ordnet einen Wochenenddienst dem Wochenende ab Samstag zu.
     * Im neuen Modell gehören Freitag bis Sonntag zum selben Wochenendblock.
     * Alte Freitagnächte bleiben für die Auswertung vorhandener Pläne erkennbar.
     */
    public static function weekendStart(DateTimeImmutable $date, string $code): ?string
    {
        $weekday = (int) $date->format('N');
        if ($weekday === 5 && (str_ends_with($code, '-WE') || str_starts_with($code, 'N'))) {
            return $date->modify('+1 day')->format('Y-m-d');
        }
        if ($weekday === 6) {
            return $date->format('Y-m-d');
        }
        if ($weekday === 7) {
            return $date->modify('-1 day')->format('Y-m-d');
        }
        return null;
    }

    /**
     * Mindestzahl vollständig dienstfreier Kalendertage nach einem abgeschlossenen Shift.
     * Blockmodell: nach einem Nachtdienstblock drei vollständig freie Kalendertage.
     * Rotationsmatrix: nach ND/ND-WE zwei vollständig freie Kalendertage (Regel aus main).
     */
    public static function minimumFreeDaysAfter(string $code, string $model = 'block'): int
    {
        if (!in_array($code, ['ND', 'ND-WE'], true)) {
            return 1;
        }
        return $model === 'rotation' ? 2 : 3;
    }

    /**
     * Liefert die Mindest-Ruhezeit der alternativen Stundenvariante.
     * Früh- und Spätdienste benötigen 24, Nachtdienste 48 Stunden Abstand.
     */
    public static function minimumRestHoursAfter(string $code): int
    {
        return in_array($code, ['ND', 'ND-WE'], true) ? 48 : 24;
    }

    /**
     * Prüft, ob zwei aufeinanderfolgende Kalendertage zum selben fest definierten Shift gehören.
     */
    public static function isSameShiftContinuation(?array $previous, string $code, string $date): bool
    {
        if ($previous === null || ($previous['code'] ?? null) !== $code) {
            return false;
        }
        $previousDate = new DateTimeImmutable((string) $previous['date']);
        return $previousDate->modify('+1 day')->format('Y-m-d') === $date;
    }

    /**
     * Zählt vollständig freie Kalendertage zwischen dem Ende eines Shifts
     * und dem Beginn des nächsten Shifts.
     */
    public static function fullFreeDaysBetween(DateTimeImmutable $previousEnd, DateTimeImmutable $nextStart): int
    {
        $endDate = $previousEnd->setTime(0, 0);
        $nextDate = $nextStart->setTime(0, 0);
        return max(0, (int) $endDate->diff($nextDate)->format('%a') - 1);
    }

    /**
     * Liefert die drei festen Tagesdienste in zeitlicher Reihenfolge.
     * ND-WE wird an Freitag, Samstag und Sonntag erzeugt.
     */
    public static function dailyShifts(DateTimeImmutable $date, array $matrixRow): array
    {
        $weekday = (int) $date->format('N');
        $result = [];
        foreach ($matrixRow as $code) {
            if (!self::isScheduled($code, $weekday)) {
                continue;
            }
            [$name, $start, $end, $family, $isNight] = self::SHIFT_TYPES[$code];
            $startAt = new DateTimeImmutable($date->format('Y-m-d') . ' ' . $start);
            $endAt = new DateTimeImmutable($date->format('Y-m-d') . ' ' . $end);
            if ($endAt <= $startAt) {
                $endAt = $endAt->modify('+1 day');
            }
            $result[] = [
                'code' => $code,
                'name' => $name,
                'start' => $start,
                'end' => $end,
                'family' => $family,
                'is_night' => $isNight,
                'start_at' => $startAt,
                'end_at' => $endAt,
            ];
        }
        usort($result, static fn (array $a, array $b): int => $a['start_at'] <=> $b['start_at']);
        return $result;
    }
}
