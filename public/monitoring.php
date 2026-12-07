<?php
declare(strict_types=1);

/*
 * Die Monitoringseite verwendet dieselbe serverseitige Sitzungs- und
 * Teamleiterprüfung wie die Verwaltungsseite.
 */
$_GET['monitoring'] = '1';
require __DIR__ . '/verwaltung.php';
