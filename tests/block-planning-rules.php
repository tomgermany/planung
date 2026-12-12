<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Services/BlockPlanningRules.php';

use App\Services\BlockPlanningRules;

function assertBlockRule(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, $message . ': erwartet ' . var_export($expected, true)
            . ', erhalten ' . var_export($actual, true) . PHP_EOL);
        exit(1);
    }
}

assertBlockRule(true, BlockPlanningRules::isAllowedBlockLength(2), 'Zweierblock ist erlaubt');
assertBlockRule(true, BlockPlanningRules::isAllowedBlockLength(4), 'Viererblock ist erlaubt');
assertBlockRule(false, BlockPlanningRules::isAllowedBlockLength(3), 'Dreierblock ist nicht erlaubt');
assertBlockRule(false, BlockPlanningRules::isAllowedBlockLength(5), 'Fünferblock ist nicht erlaubt');

assertBlockRule(1, BlockPlanningRules::requiredFreeDays('F'), 'Nach Frühblock ein freier Tag');
assertBlockRule(1, BlockPlanningRules::requiredFreeDays('S'), 'Nach Spätblock ein freier Tag');
assertBlockRule(3, BlockPlanningRules::requiredFreeDays('N'), 'Nach Nachtblock drei vollständig freie Tage');

assertBlockRule(0, BlockPlanningRules::transitionPenalty('F', 'S'), 'Früh zu Spät ist Vorwärtsrotation');
assertBlockRule(0, BlockPlanningRules::transitionPenalty('S', 'N'), 'Spät zu Nacht ist Vorwärtsrotation');
assertBlockRule(10, BlockPlanningRules::transitionPenalty('F', 'N'), 'Früh zu Nacht ist nur eine weniger günstige Ausweichfolge');
assertBlockRule(25, BlockPlanningRules::transitionPenalty('N', 'S'), 'Nacht zu Spät wird stark vermieden, bleibt aber als Ausweichfolge möglich');
assertBlockRule(25, BlockPlanningRules::transitionPenalty('S', 'F'), 'Spät zu Früh wird stark vermieden, bleibt aber als Ausweichfolge möglich');

assertBlockRule(1, BlockPlanningRules::fullFreeDaysBetween('2027-01-04', '2027-01-06'), 'Ein voller freier Tag');
assertBlockRule(3, BlockPlanningRules::fullFreeDaysBetween('2027-01-04', '2027-01-08'), 'Drei volle freie Tage nach einem Tagesblock');
assertBlockRule(2, BlockPlanningRules::fullFreeDaysBetween('2027-01-04', '2027-01-08', 'N'), 'Der Folgetag nach dem Nachtdienst zählt nicht als voller freier Tag');
assertBlockRule(-1, BlockPlanningRules::fullFreeDaysBetween('2027-01-04', '2027-01-04'), 'Überlappende Blöcke sind ungültig');

$dayBlock = [
    'family' => 'F',
    'length' => 4,
    'end_date' => '2027-01-04',
];
assertBlockRule([], BlockPlanningRules::validateBlockPair($dayBlock, [
    'family' => 'S',
    'length' => 2,
    'start_date' => '2027-01-06',
]), 'Ein Tagesblock mit einem freien Tag ist gültig');

$nightBlock = [
    'family' => 'N',
    'length' => 2,
    'end_date' => '2027-01-04',
];
assertBlockRule([], BlockPlanningRules::validateBlockPair($nightBlock, [
    'family' => 'F',
    'length' => 4,
    'start_date' => '2027-01-09',
]), 'Ein Nachtblock mit drei freien Tagen ist gültig');

$nightViolation = BlockPlanningRules::validateBlockPair($nightBlock, [
    'family' => 'F',
    'length' => 2,
    'start_date' => '2027-01-08',
]);
assertBlockRule(1, count($nightViolation), 'Zwei freie Tage nach Nacht reichen nicht');

echo "Blockplanungsregeln erfolgreich geprüft." . PHP_EOL;
