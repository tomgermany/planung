<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Services/BlockPlanningRules.php';
require_once dirname(__DIR__) . '/src/Services/BlockRosterGenerator.php';

use App\Services\BlockRosterGenerator;

$employees = [];
for ($id = 1; $id <= 6; $id++) {
    $employees[] = ['id' => $id, 'name' => 'Team' . $id, 'weekly_hours' => 40.0];
}

$absences = [[
    'employee_user_id' => 1,
    'start_date' => '2027-01-10',
    'end_date' => '2027-01-11',
    'absence_status' => 'fest',
]];
$priorShifts = [[
    'employee_user_id' => 1,
    'date_value' => '2026-12-31',
    'start_time' => '06:00:00',
    'end_time' => '14:00:00',
    'type_code' => 'FD',
]];
for ($day = 28; $day <= 31; $day++) {
    $priorShifts[] = [
        'employee_user_id' => 2,
        'date_value' => sprintf('2026-12-%02d', $day),
        'start_time' => '22:00:00',
        'end_time' => '06:00:00',
        'type_code' => 'ND',
    ];
}
$plan = (new BlockRosterGenerator())->generate(2027, $employees, $absences, false, 12.5, $priorShifts);
if (count($plan['shifts']) !== 365 * 3) {
    throw new RuntimeException('Der Generator muss jeden Kalendertag mit drei Diensten besetzen.');
}

$byDate = [];
$byEmployee = [];
foreach ($plan['shifts'] as $shift) {
    $byDate[$shift['date']][$shift['family']] = $shift['employee_id'];
    $byEmployee[$shift['employee_id']][] = $shift;
}
foreach ($byDate as $date => $families) {
    if (count($families) !== 3 || count(array_unique($families)) !== 3) {
        throw new RuntimeException('Unvollständige oder doppelte Tagesbesetzung am ' . $date);
    }
    if ($date >= '2027-01-10' && $date <= '2027-01-11' && in_array(1, $families, true)) {
        throw new RuntimeException('Eine feste Abwesenheit wurde am ' . $date . ' nicht eingehalten.');
    }
}
if (($byDate['2027-01-01']['F'] ?? null) !== 1) {
    throw new RuntimeException('Ein am 31.12. begonnener Frühblock wurde am Jahresanfang nicht fortgesetzt.');
}
for ($day = 1; $day <= 4; $day++) {
    $date = sprintf('2027-01-%02d', $day);
    if (in_array(2, $byDate[$date], true)) {
        throw new RuntimeException('Die drei vollständig freien Tage nach dem letzten Nachtdienst wurden nicht eingehalten.');
    }
}
if (($byDate['2027-01-09']['N'] ?? null) === 1) {
    throw new RuntimeException('Ein Nachtdienst vor Beginn der Abwesenheit überschneidet sich mit deren erstem Tag.');
}

foreach ($byEmployee as $employeeId => $items) {
    usort($items, static fn(array $a, array $b): int => strcmp($a['date'], $b['date']));
    $blocks = [];
    foreach ($items as $item) {
        $lastIndex = count($blocks) - 1;
        if ($lastIndex < 0
            || $blocks[$lastIndex]['family'] !== $item['family']
            || (new DateTimeImmutable($blocks[$lastIndex]['end']))->modify('+1 day')->format('Y-m-d') !== $item['date']) {
            $blocks[] = ['family' => $item['family'], 'start' => $item['date'], 'end' => $item['date'], 'length' => 1];
        } else {
            $blocks[$lastIndex]['end'] = $item['date'];
            $blocks[$lastIndex]['length']++;
        }
    }

    foreach ($blocks as $index => $block) {
        // Der erste und letzte Block können an der Jahresgrenze angeschnitten sein.
        if ($index !== 0 && $index !== count($blocks) - 1 && !in_array($block['length'], [2, 4], true)) {
            throw new RuntimeException('Ungültige Blocklänge für Mitarbeiter ' . $employeeId . ': ' . $block['length']);
        }
        if ($index > 0) {
            $previous = $blocks[$index - 1];
            $dayDistance = (int) (new DateTimeImmutable($previous['end']))->diff(new DateTimeImmutable($block['start']))->format('%a');
            // Nachtdienste enden erst am Folgetag um 06:00; dieser Folgetag ist nicht vollständig frei.
            $freeDays = $dayDistance - ($previous['family'] === 'N' ? 2 : 1);
            $required = $previous['family'] === 'N' ? 3 : 1;
            if ($freeDays < $required) {
                throw new RuntimeException('Zu kurze Ruhezeit für Mitarbeiter ' . $employeeId);
            }
        }
    }
}

echo "BlockRosterGenerator: 1.095 Schichten, Vollbesetzung, feste Abwesenheit und Ruhezeiten geprüft." . PHP_EOL;
