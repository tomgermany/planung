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

for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
    $daysFromAnchor = (int) $anchor->diff($date)->format('%a');
    $weekIndex = (int) floor($daysFromAnchor / 7) % 6;
    $row = YearPlanningRules::matrixRow($weekIndex);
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
}

assertSameValue(365, $checkedDays, 'Das Testjahr muss vollständig geprüft werden');
echo "Jahresplanungsregeln erfolgreich geprüft: {$checkedDays} Tage, 1.095 Schichten, beide ND-WE-Nächte." . PHP_EOL;
