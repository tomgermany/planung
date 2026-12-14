<?php
declare(strict_types=1);

/**
 * Beispiel für die lokale Serverkonfiguration.
 * Als config.local.php im Projektverzeichnis speichern.
 * Diese Datei niemals mit echten Zugangsdaten in Git hochladen.
 */
return [
    'database' => [
        // Unterstützt: mysql (auch MariaDB) oder sqlite.
        'driver' => 'mysql',

        // MySQL / MariaDB (z. B. Manitu)
        'host' => 'DB_HOST_AUS_MANITU_KUNDENMENUE',
        'name' => 'DATENBANKNAME',
        'user' => 'DATENBANKBENUTZER',
        'password' => 'HIER_EIGENES_DATENBANKPASSWORT_EINTRAGEN',
        // Optional: nur eintragen, wenn der Anbieter einen abweichenden Port nennt.
        // 'port' => 3306,

        // SQLite: driver auf 'sqlite' setzen und einen Pfad außerhalb von public/ verwenden.
        // __DIR__ verweist hier auf das Projektverzeichnis.
        // 'path' => __DIR__ . '/data/planung.sqlite',
    ],

    // Für die einmalige Ersteinrichtung einen zufälligen Schlüssel mit mindestens 64 Zeichen setzen.
    // Diesen Schlüssel niemals in Git hochladen und nach erfolgreicher Einrichtung wieder entfernen.
    'installer_key' => 'HIER_EINEN_ZUFAELLIGEN_SCHLUESSEL_MIT_MINDESTENS_64_ZEICHEN_EINTRAGEN',

    // Zulässige Browser-Ursprünge für Capacitor. Same-Origin-PWA-Aufrufe benötigen keinen Eintrag.
    // Für lokale Vite-Entwicklung bei Bedarf z. B. 'http://localhost:5173' ergänzen.
    'mobile' => [
        'allowed_origins' => [
            'https://localhost',
            'capacitor://localhost',
        ],
        // Nur nach bestätigter Proxy-Konfiguration eintragen.
        // Unterstützt einzelne IPs und CIDR-Netze; niemals pauschal 0.0.0.0/0 oder ::/0.
        // 'trusted_proxies' => ['203.0.113.10', '2001:db8:abcd::/64'],
    ],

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
