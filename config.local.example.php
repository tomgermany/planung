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
    // Für die einmalige Ersteinrichtung einen zufälligen Schlüssel mit mindestens 64 Zeichen setzen.
    // Diesen Schlüssel niemals in Git hochladen und nach erfolgreicher Einrichtung wieder entfernen.
    'installer_key' => 'HIER_EINEN_ZUFAELLIGEN_SCHLUESSEL_MIT_MINDESTENS_64_ZEICHEN_EINTRAGEN',

    // Optionale ntfy-Benachrichtigungen. Zugangsdaten ausschließlich lokal auf dem Server hinterlegen.
    'ntfy' => [
        'enabled' => false,
        'base_url' => 'https://ntfy.sh',
        // Team-ID als Schlüssel verwenden; pro Team einen eigenen privaten ntfy-Topic anlegen.
        'teams' => [
            '1' => [
                'topic' => 'EIGENER_PRIVATER_TOPIC_FUER_TEAM_1',
                'token' => 'NTFY_ACCESS_TOKEN_FUER_TEAM_1',
            ],
        ],
    ],
];
