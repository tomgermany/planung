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
    'end_date' => '2027-01-16',
    'absence_status' => 'fest',
]];
$plan = (new BlockRosterGenerator())->generate(2027, $employees, $absences);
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
    if ($date >= '2027-01-10' && $date <= '2027-01-16' && in_array(1, $families, true)) {
        throw new RuntimeException('Eine feste Abwesenheit wurde am ' . $date . ' nicht eingehalten.');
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

// Auch bei einer längeren Abwesenheit muss der Generator einen vollständigen
// Jahresentwurf liefern. Dienste, die nicht regelkonform vergeben werden können,
// bleiben ohne Mitarbeiter offen und werden als Kollisionen diagnostiziert.
$longAbsence = [[
    'employee_user_id' => 1,
    'start_date' => '2027-01-10',
    'end_date' => '2027-01-23',
    'absence_status' => 'fest',
]];
$partialPlan = (new BlockRosterGenerator())->generate(2027, $employees, $longAbsence);
if (count($partialPlan['shifts']) !== 365 * 3) {
    throw new RuntimeException('Auch bei nicht vollständig lösbarer Besetzung müssen alle 1.095 Dienstpositionen erhalten bleiben.');
}
$positionsByDate = [];
foreach ($partialPlan['shifts'] as $shift) {
    $positionsByDate[$shift['date']][$shift['family']] = true;
    if (($shift['employee_id'] === null) !== ($shift['is_open'] === true)) {
        throw new RuntimeException('Der Offen-Status einer Dienstposition ist inkonsistent.');
    }
}
foreach ($positionsByDate as $date => $families) {
    if (count($families) !== 3) {
        throw new RuntimeException('Am ' . $date . ' fehlt eine Dienstposition im Entwurf.');
    }
}
$openShifts = array_values(array_filter($partialPlan['shifts'], static fn(array $shift): bool => $shift['employee_id'] === null));
if ($openShifts === [] || count($partialPlan['diagnostics']['open_shifts'] ?? []) !== count($openShifts)) {
    throw new RuntimeException('Nicht regelkonform besetzbare Dienste müssen offen bleiben und als Kollision diagnostiziert werden.');
}
foreach ($partialPlan['shifts'] as $shift) {
    if ($shift['employee_id'] === 1 && $shift['date'] >= '2027-01-10' && $shift['date'] <= '2027-01-23') {
        throw new RuntimeException('Eine feste Abwesenheit wurde trotz Sperre eingeteilt.');
    }
}

echo "BlockRosterGenerator: 1.095 Dienstpositionen, 7-tägige Abwesenheit, Vollbesetzung soweit regelkonform und offene Kollisionen bei 14-tägiger Abwesenheit geprüft." . PHP_EOL;
