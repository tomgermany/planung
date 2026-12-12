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
        $weekday >= 5 ? 'ND-WE' : 'ND',
        $nightCode,
        'ND-WE muss Freitag bis Sonntag gelten; ND Montag bis Donnerstag'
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
assertSameValue(true, YearPlanningRules::isScheduled('FD', 4), 'FD gilt Montag bis Donnerstag');
assertSameValue(false, YearPlanningRules::isScheduled('FD', 5), 'FD gilt nicht am Freitag');
assertSameValue(true, YearPlanningRules::isScheduled('FD-WE', 5), 'FD-WE beginnt am Freitag');
assertSameValue(true, YearPlanningRules::isScheduled('FD-WE', 7), 'FD-WE umfasst den Sonntag');
assertSameValue(false, YearPlanningRules::isScheduled('ND', 5), 'ND gilt nicht am Freitag');
assertSameValue(true, YearPlanningRules::isScheduled('ND-WE', 5), 'ND-WE beginnt am Freitag');
assertSameValue('2027-01-02', YearPlanningRules::weekendStart($friday, 'FD-WE'), 'Freitag-Frühdienst gehört zum Freitag-bis-Sonntag-Wochenende');
assertSameValue('2027-01-02', YearPlanningRules::weekendStart($friday, 'ND-WE'), 'Freitagnacht gehört zum Wochenende');
assertSameValue('2027-01-02', YearPlanningRules::weekendStart($friday, 'N1'), 'Legacy-Freitagnacht gehört ebenfalls zum Wochenende');
assertSameValue(null, YearPlanningRules::weekendStart($friday, 'FD'), 'Ein alter Freitag-Frühdienst ist kein Wochenenddienst');
assertSameValue(null, YearPlanningRules::weekendStart($friday, 'SD'), 'Ein alter Freitag-Spätdienst ist kein Wochenenddienst');
assertSameValue('2027-01-02', YearPlanningRules::weekendStart($saturday, 'ND-WE'), 'Samstagnacht gehört zum Samstag-Wochenende');
assertSameValue('2027-01-02', YearPlanningRules::weekendStart($sunday, 'ND-WE'), 'Sonntagnacht gehört zum Samstag-Wochenende');

// Nach FD/SD mindestens ein voller freier Tag; nach jeder ND-Runde mindestens drei.
assertSameValue(24, YearPlanningRules::minimumRestHoursAfter('FD'), 'Alternative Ruhezeit nach FD beträgt 24 Stunden');
assertSameValue(24, YearPlanningRules::minimumRestHoursAfter('SD-WE'), 'Alternative Ruhezeit nach SD-WE beträgt 24 Stunden');
assertSameValue(48, YearPlanningRules::minimumRestHoursAfter('ND'), 'Alternative Ruhezeit nach ND beträgt 48 Stunden');
assertSameValue(48, YearPlanningRules::minimumRestHoursAfter('ND-WE'), 'Alternative Ruhezeit nach ND-WE beträgt 48 Stunden');
assertSameValue(1, YearPlanningRules::minimumFreeDaysAfter('FD'), 'FD benötigt mindestens einen freien Tag');
assertSameValue(1, YearPlanningRules::minimumFreeDaysAfter('SD-WE'), 'SD-WE benötigt mindestens einen freien Tag');
assertSameValue(3, YearPlanningRules::minimumFreeDaysAfter('ND'), 'ND benötigt mindestens drei vollständig freie Tage');
assertSameValue(3, YearPlanningRules::minimumFreeDaysAfter('ND-WE'), 'ND-WE benötigt mindestens drei vollständig freie Tage');

$fridayEnd = new DateTimeImmutable('2027-01-08 22:00:00');
$sundayStart = new DateTimeImmutable('2027-01-10 06:00:00');
$mondayStart = new DateTimeImmutable('2027-01-11 06:00:00');
assertSameValue(1, YearPlanningRules::fullFreeDaysBetween($fridayEnd, $sundayStart), 'Samstag ist ein vollständig freier Tag');
assertSameValue(2, YearPlanningRules::fullFreeDaysBetween($fridayEnd, $mondayStart), 'Samstag und Sonntag sind vollständig frei');

$weekdayNightEnd = new DateTimeImmutable('2027-01-09 06:00:00');
$wednesdayStart = new DateTimeImmutable('2027-01-13 06:00:00');
$weekendNightEnd = new DateTimeImmutable('2027-01-11 06:00:00');
$fridayStart = new DateTimeImmutable('2027-01-15 06:00:00');
assertSameValue(3, YearPlanningRules::fullFreeDaysBetween($weekdayNightEnd, $wednesdayStart), 'Nach ND müssen Sonntag, Montag und Dienstag vollständig frei sein');
assertSameValue(3, YearPlanningRules::fullFreeDaysBetween($weekendNightEnd, $fridayStart), 'Nach ND-WE müssen Dienstag, Mittwoch und Donnerstag vollständig frei sein');

assertSameValue(true, YearPlanningRules::isSameShiftContinuation(
    ['code' => 'ND', 'date' => '2027-01-04'], 'ND', '2027-01-05'
), 'Aufeinanderfolgende ND-Tage gehören zur selben Nachtdienstrunde');
assertSameValue(false, YearPlanningRules::isSameShiftContinuation(
    ['code' => 'ND', 'date' => '2027-01-04'], 'FD', '2027-01-05'
), 'Ein anderer Shift ist keine Fortsetzung derselben Runde');

// Die Grundrotation muss in jedem Wochenblock sechs unterschiedliche Schichtarten enthalten.
for ($week = 0; $week < 6; $week++) {
    $row = YearPlanningRules::matrixRow($week);
    assertSameValue(6, count(array_unique($row)), 'Jede Rotationswoche muss alle sechs Blockarten genau einmal enthalten');
}
// Eine Sechs-Wochen-Periode enthält 4 Werktage je FD/SD/ND-Block und 3 Tage je Wochenendblock.
$blockDayCounts = ['FD' => 0, 'SD' => 0, 'ND' => 0, 'FD-WE' => 0, 'SD-WE' => 0, 'ND-WE' => 0];
$cycleStart = new DateTimeImmutable('2026-12-28');
for ($day = 0; $day < 42; $day++) {
    $date = $cycleStart->modify('+' . $day . ' days');
    $weekIndex = (int) floor($day / 7);
    foreach (YearPlanningRules::dailyShifts($date, YearPlanningRules::matrixRow($weekIndex)) as $shift) {
        $blockDayCounts[$shift['code']]++;
    }
}
assertSameValue([
    'FD' => 24, 'SD' => 24, 'ND' => 24,
    'FD-WE' => 18, 'SD-WE' => 18, 'ND-WE' => 18,
], $blockDayCounts, 'Sechs Wochen müssen 72 Werktags- und 54 Wochenend-Diensttage enthalten');
assertSameValue(126, array_sum($blockDayCounts), 'Die Sechs-Wochen-Periode muss 126 Belastungseinheiten umfassen');

// Über sechs Wochen muss jeder Rotationsplatz jeden der sechs Blöcke genau einmal erhalten.
for ($slot = 0; $slot < 6; $slot++) {
    $column = [];
    for ($week = 0; $week < 6; $week++) {
        $column[] = YearPlanningRules::matrixRow($week)[$slot];
    }
    assertSameValue(6, count(array_unique($column)), 'Jeder Rotationsplatz muss innerhalb sechs Wochen jeden Block einmal durchlaufen');
}

assertSameValue(365 * 6, $checkedDays, 'Alle sechs Matrixstartphasen müssen vollständig geprüft werden');
assertSameValue(365 * 6 * 3, $checkedShifts, 'Jede Tagesvariante muss drei Schichten enthalten');
assertSameValue(3, YearPlanningRules::minimumFreeDaysAfter('ND'), 'Blockmodell: drei freie Tage nach ND');
assertSameValue(2, YearPlanningRules::minimumFreeDaysAfter('ND-WE', 'rotation'), 'Rotation: zwei freie Tage nach ND');
assertSameValue(1, YearPlanningRules::minimumFreeDaysAfter('FD', 'rotation'), 'Ein freier Tag nach FD');

echo "Jahresplanungsregeln erfolgreich geprüft: {$checkedDays} Tagesvarianten, {$checkedShifts} Schichten, alle drei ND-WE-Nächte." . PHP_EOL;
