<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Reine, datenbankunabhängige Regeln für die feste Sechs-Wochen-Rotation.
 * Diese Klasse kann deshalb ohne MySQL separat getestet werden.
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
            'FD', 'SD', 'ND' => $weekday >= 1 && $weekday <= 5,
            'FD-WE', 'SD-WE', 'ND-WE' => $weekday === 6 || $weekday === 7,
            default => false,
        };
    }

    /**
     * Ordnet eine Schicht dem Wochenende zu, wenn sie Samstag oder Sonntag beginnt
     * oder als Freitagnacht in den Samstag hineinragt.
     */
    public static function weekendStart(DateTimeImmutable $date, string $code): ?string
    {
        $weekday = (int) $date->format('N');
        if ($weekday === 5 && str_starts_with($code, 'N')) {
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
     * Liefert die drei festen Tagesdienste in zeitlicher Reihenfolge.
     * ND-WE wird ausdrücklich an Samstag UND Sonntag erzeugt.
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
