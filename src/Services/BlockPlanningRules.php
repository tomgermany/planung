<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Regeln des neuen, tagesgenauen 2-/4-Tage-Blockmodells.
 *
 * Diese Klasse ist absichtlich unabhängig von Datenbank und Rotation-Slots.
 * Ein Block ist eine zusammenhängende Folge derselben Schichtfamilie.
 */
final class BlockPlanningRules
{
    public const FAMILIES = ['F', 'S', 'N'];
    public const ALLOWED_BLOCK_LENGTHS = [2, 4];

    /** Liefert die Anzahl vollständig dienstfreier Kalendertage nach einem Block. */
    public static function requiredFreeDays(string $family): int
    {
        return $family === 'N' ? 3 : 1;
    }

    /** Prüft die zulässige Länge eines abgeschlossenen Blocks. */
    public static function isAllowedBlockLength(int $days): bool
    {
        return in_array($days, self::ALLOWED_BLOCK_LENGTHS, true);
    }

    /**
     * Bewertet den Wechsel zwischen zwei Schichtfamilien.
     * Niedrigere Werte sind besser; Rückwärtswechsel werden stark vermieden.
     */
    public static function transitionPenalty(string $from, string $to): int
    {
        if (!in_array($from, self::FAMILIES, true) || !in_array($to, self::FAMILIES, true)) {
            return 1000;
        }
        if ($from === $to) {
            return 0;
        }

        return match ($from . $to) {
            'FS', 'SN' => 0,
            'FN' => 10,
            'NF' => 0,
            'NS' => 25,
            'SF' => 25,
            default => 1000,
        };
    }

    /**
     * Zählt vollständig freie Kalendertage zwischen dem letzten Blockende
     * und dem nächsten Blockbeginn. Die Schicht am Blockendtag zählt als Arbeitstag.
     */
    public static function fullFreeDaysBetween(string $previousEndDate, string $nextStartDate, string $previousFamily = 'F'): int
    {
        $previous = new DateTimeImmutable($previousEndDate);
        $next = new DateTimeImmutable($nextStartDate);

        if ($next <= $previous) {
            return -1;
        }

        $calendarGap = (int) $previous->diff($next)->format('%a') - 1;
        // Ein Nachtdienst endet am Folgetag um 06:00 Uhr; dieser Tag ist nicht vollständig frei.
        if ($previousFamily === 'N') {
            $calendarGap--;
        }
        return max(0, $calendarGap);
    }

    /**
     * Prüft zwei aufeinanderfolgende Blöcke einer Person.
     *
     * Erwartete Felder: family, start_date, end_date, length.
     * Die Prüfung verlangt eine gültige Blocklänge und die vollständige
     * Ruhephase zwischen den Blöcken.
     */
    public static function validateBlockPair(array $previous, array $next): array
    {
        $errors = [];
        $previousFamily = (string) ($previous['family'] ?? '');
        $nextFamily = (string) ($next['family'] ?? '');
        $previousLength = (int) ($previous['length'] ?? 0);
        $nextLength = (int) ($next['length'] ?? 0);

        if (!self::isAllowedBlockLength($previousLength)
            || !self::isAllowedBlockLength($nextLength)) {
            $errors[] = 'Jeder Block muss zwei oder vier aufeinanderfolgende Tage umfassen.';
        }
        if (!in_array($previousFamily, self::FAMILIES, true)
            || !in_array($nextFamily, self::FAMILIES, true)) {
            $errors[] = 'Unbekannte Schichtfamilie.';
            return $errors;
        }

        try {
            $freeDays = self::fullFreeDaysBetween(
                (string) ($previous['end_date'] ?? ''),
                (string) ($next['start_date'] ?? ''),
                $previousFamily
            );
        } catch (\Throwable) {
            $errors[] = 'Ungültiges Blockdatum.';
            return $errors;
        }

        if ($freeDays < self::requiredFreeDays($previousFamily)) {
            $errors[] = sprintf(
                'Nach einem %s-Block sind mindestens %d vollständig freie Kalendertage erforderlich.',
                $previousFamily === 'N' ? 'Nacht' : 'Tages',
                self::requiredFreeDays($previousFamily)
            );
        }

        return $errors;
    }

    /** Liefert die fachliche Beschreibung für Vorschau und Konfliktmeldungen. */
    public static function description(): string
    {
        return 'Tagesgenaue Blöcke mit zwei oder vier Diensten; mindestens ein vollständig freier Tag nach Früh-/Spätblöcken und drei vollständig freie Tage nach Nachtblöcken.';
    }
}
