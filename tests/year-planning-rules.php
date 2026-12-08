<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Services/YearPlanningRules.php';

use App\Services\YearPlanningRules;

function assertSameValue(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, $message . ': erwartet ' . var_export($expected, true)
            . ', erhalten ' . var_export($actual, true) . PHP_EOL);
        exit(1);
    }
}

$start = new DateTimeImmutable('2027-01-01');
$end = new DateTimeImmutable('2027-12-31');
$anchor = new DateTimeImmutable('2026-12-28');
$checkedDays = 0;
$checkedShifts = 0;

for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
    $daysFromAnchor = (int) $anchor->diff($date)->format('%a');
    $weekIndex = (int) floor($daysFromAnchor / 7) % 6;
    for ($offset = 0; $offset < 6; $offset++) {
        $row = YearPlanningRules::matrixRow($weekIndex, $offset);
        $shifts = YearPlanningRules::dailyShifts($date, $row);

    assertSameValue(3, count($shifts), 'Jeder Kalendertag muss drei Schichten enthalten');

    $expectedStarts = ['06:00:00', '14:00:00', '22:00:00'];
    $actualStarts = array_column($shifts, 'start');
    assertSameValue($expectedStarts, $actualStarts, 'Schichtbeginn muss lückenlos 06/14/22 Uhr sein');

    $firstStart = $shifts[0]['start_at'];
    $lastEnd = $shifts[2]['end_at'];
    assertSameValue(
        24 * 60 * 60,
        $lastEnd->getTimestamp() - $firstStart->getTimestamp(),
        'Die drei Schichten müssen zusammen exakt 24 Stunden abdecken'
    );

    $weekday = (int) $date->format('N');
    $nightCode = $shifts[2]['code'];
    assertSameValue(
        $weekday >= 6 ? 'ND-WE' : 'ND',
        $nightCode,
        'ND-WE muss Samstag und Sonntag gelten; ND Montag bis Freitag'
    );

    if ($nightCode === 'ND-WE') {
        $expectedEndDate = $weekday === 6
            ? $date->modify('+1 day')->format('Y-m-d')
            : $date->modify('+1 day')->format('Y-m-d');
        assertSameValue($expectedEndDate, $lastEnd->format('Y-m-d'), 'Wochenend-ND muss am Folgetag um 06 Uhr enden');
    }

        $checkedDays++;
        $checkedShifts += count($shifts);
    }
}

$friday = new DateTimeImmutable('2027-01-01');
$saturday = new DateTimeImmutable('2027-01-02');
$sunday = new DateTimeImmutable('2027-01-03');
assertSameValue('2027-01-02', YearPlanningRules::weekendStart($friday, 'ND'), 'Freitagnacht gehört zum Wochenende');
assertSameValue('2027-01-02', YearPlanningRules::weekendStart($friday, 'N1'), 'Legacy-Freitagnacht gehört ebenfalls zum Wochenende');
assertSameValue(null, YearPlanningRules::weekendStart($friday, 'FD'), 'Freitag-Frühdienst ist kein Wochenenddienst');
assertSameValue(null, YearPlanningRules::weekendStart($friday, 'SD'), 'Freitag-Spätdienst ist kein Wochenenddienst');
assertSameValue('2027-01-02', YearPlanningRules::weekendStart($saturday, 'ND-WE'), 'Samstagnacht gehört zum Samstag-Wochenende');
assertSameValue('2027-01-02', YearPlanningRules::weekendStart($sunday, 'ND-WE'), 'Sonntagnacht gehört zum Samstag-Wochenende');

assertSameValue(365 * 6, $checkedDays, 'Alle sechs Matrixstartphasen müssen vollständig geprüft werden');
assertSameValue(365 * 6 * 3, $checkedShifts, 'Jede Tagesvariante muss drei Schichten enthalten');
echo "Jahresplanungsregeln erfolgreich geprüft: {$checkedDays} Tagesvarianten, {$checkedShifts} Schichten, beide ND-WE-Nächte." . PHP_EOL;
