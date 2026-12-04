<?php
declare(strict_types=1);

/**
 * Beispiel für die lokale Manitu-Konfiguration.
 * Als config.local.php im Projektverzeichnis speichern und Zugangsdaten eintragen.
 * Diese Datei niemals mit echten Zugangsdaten in Git hochladen.
 */
return [
    'database' => [
        'host' => 'DB_HOST_AUS_MANITU_KUNDENMENUE',
        'name' => 'DATENBANKNAME',
        'user' => 'DATENBANKBENUTZER',
        'password' => 'HIER_EIGENES_DATENBANKPASSWORT_EINTRAGEN',
        // Optional: nur eintragen, wenn Manitu einen abweichenden Port nennt.
        // 'port' => 3306,
    ],
];
