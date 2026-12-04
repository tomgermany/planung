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
    // Für die einmalige Ersteinrichtung einen zufälligen Schlüssel mit mindestens 32 Zeichen setzen.
    // Diesen Schlüssel niemals in Git hochladen und nach erfolgreicher Einrichtung wieder entfernen.
    'installer_key' => 'HIER_EINEN_ZUFAELLIGEN_SCHLUESSEL_MIT_MINDESTENS_32_ZEICHEN_EINTRAGEN',
];
