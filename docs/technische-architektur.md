# Technische Architektur – Dienstplanung

**Status:** Technischer Entwurf  
**Stand:** 04.12.2026  
**Zielplattform:** Shared Webhosting mit PHP und MySQL

## 1. Architekturentscheidung

Die Anwendung wird als klassische Webanwendung mit klarer Trennung zwischen Browser und Server entwickelt.

| Ebene | Technologie | Aufgabe |
|---|---|---|
| Oberfläche | HTML5, CSS, modernes JavaScript (ES-Module) | Darstellung, Interaktionen und fachliche Clientberechnungen |
| API | PHP 8.2 oder neuer, ohne zwingende Framework-Abhängigkeit | Anmeldung, Rollen, Rechte, Validierung technischer Metadaten und Datentransport |
| Datenbank | MySQL 8.0 oder kompatibles MariaDB | Benutzer, Rollen, technische Metadaten, verschlüsselte Nutzdaten |
| Kommunikation | HTTPS, JSON, REST | Einheitliche Schnittstelle für Browser und spätere Apps |
| Kryptografie | Web Crypto API | Clientseitige Verschlüsselung und Entschlüsselung |

Die Mindestversionen sind zunächst Zielwerte und müssen mit dem tatsächlichen Webhosting abgeglichen werden. Die Anwendung wird so geschrieben, dass keine Node.js-Laufzeit auf dem Webserver erforderlich ist.

## 2. Projektstruktur

Vorgesehene Struktur:

```text
planung/
├── docs/
│   ├── anforderungskonzept.md
│   ├── sicherheitsarchitektur.md
│   └── technische-architektur.md
├── public/
│   ├── index.php
│   └── assets/
│       ├── css/
│       └── js/
├── src/
│   ├── Config/
│   ├── Database/
│   ├── Http/
│   ├── Security/
│   └── Services/
├── database/
│   └── schema.sql
├── tests/
├── .github/
│   └── workflows/
└── README.md
```

Nur Dateien aus `public/` werden durch den Webserver direkt ausgeliefert. Konfigurationen, Quellcode, Datenbankskripte und Tests liegen außerhalb des öffentlich erreichbaren Verzeichnisses.

## 3. Backend-Regeln

- PHP verarbeitet HTTP-Anfragen und stellt JSON-Antworten bereit.
- Die API prüft bei jedem geschützten Aufruf die Sitzung und die erforderliche Rolle.
- PDO wird mit Prepared Statements verwendet.
- Datenbankverbindungen werden zentral konfiguriert.
- Zugangsdaten liegen außerhalb des Webroots in einer serverseitigen Konfiguration oder Umgebungsvariablen.
- Fehler werden serverseitig protokolliert; der Client erhält nur verständliche, nicht vertrauliche Meldungen.
- Jede Funktion erhält einen deutschen PHPDoc-Kommentar mit Zweck, Parametern, Rückgabewert und Besonderheiten.

## 4. Frontend-Regeln

- JavaScript wird als native ES-Module organisiert.
- Es wird zunächst kein schweres Frontend-Framework benötigt.
- Fachliche Berechnungen liegen in eigenständigen Modulen und sind unabhängig von der Darstellung testbar.
- Jede Funktion erhält einen deutschen JSDoc-Kommentar mit Zweck, Parametern, Rückgabewert und Seiteneffekten.
- HTML wird nicht durch ungeprüfte Zeichenketten aus Benutzereingaben zusammengesetzt.
- Daten werden standardmäßig über sichere DOM-Methoden wie `textContent` ausgegeben.
- Kryptografische Funktionen werden von fachlichen Planungsfunktionen getrennt.

## 5. API-Konventionen

- Basis: `/api/v1/`
- Datenformat: JSON in UTF-8
- Fehlerformat: einheitliches Objekt mit maschinenlesbarem Fehlercode und verständlicher Meldung
- HTTP-Statuscodes werden fachlich passend verwendet.
- Schreibende Aufrufe verwenden POST, PUT, PATCH oder DELETE und benötigen CSRF-Schutz.
- Die API ist unabhängig von der Weboberfläche und kann später von Smartphone-Apps genutzt werden.

## 6. Datenmodell – erste fachliche Objekte

Das endgültige Schema wird nach Abschluss der Detailregeln festgelegt. Vorgesehen sind mindestens:

- Benutzerkonto;
- Rolle und Rollenzuweisung;
- Team;
- Mitarbeiterprofil;
- Schichtvorlage;
- Dienstplaneintrag;
- Veröffentlichungsabschnitt;
- Änderungsantrag;
- Abwesenheitsantrag;
- Blocktag;
- Schichttausch;
- Audit-Ereignis;
- verschlüsselter Datensatz und Schlüsselumschlag.

Die Tabellen für Konten und Berechtigungen enthalten nur die Informationen, die der Server für Authentifizierung und Autorisierung benötigt. Fachliche Inhalte werden nach Umsetzung der Verschlüsselung als Chiffrate abgelegt.

## 7. Konsistenz und parallele Bearbeitung

Dienstplanänderungen können von mehreren Teamleitern vorgenommen werden. Deshalb erhält jedes veränderbare Objekt eine Versionsnummer.

Eine Änderung muss die erwartete bisherige Version angeben. Stimmen gespeicherte und erwartete Version nicht überein, wird die Änderung abgelehnt und der Client muss den aktuellen Stand laden. Dadurch werden unbemerkte gegenseitige Überschreibungen vermieden.

## 8. Tests und Qualität

- PHP-Syntaxprüfung für alle PHP-Dateien;
- JavaScript-Modultests für fachliche Berechnungen;
- API-Tests für Anmeldung und Berechtigungen;
- Tests für Dienste über Mitternacht;
- Tests für parallele Änderungen;
- Tests für fehlende Mindestbesetzung;
- Tests für Verschlüsselung, falsche Schlüssel und manipulierte Chiffrate;
- GitHub Actions führt automatisierte Prüfungen bei Änderungen aus.

Tests verwenden ausschließlich synthetische Testdaten.

## 9. Hosting und Installation

Vor einem produktiven Deployment sind mindestens folgende Angaben des Hosters zu prüfen:

- PHP-Version und verfügbare Erweiterungen;
- Verfügbarkeit von Argon2id für `password_hash()`;
- MySQL-/MariaDB-Version;
- Möglichkeit, Konfigurationsdateien außerhalb des Webroots abzulegen;
- HTTPS und Weiterleitung von HTTP auf HTTPS;
- Cronjobs oder vergleichbare geplante Aufgaben für spätere Benachrichtigungen;
- Speicher- und Prozesslimits.

Der Prototyp wird zunächst unabhängig vom Hosting mit einer lokalen PHP- und MySQL-Entwicklungsumgebung geprüft. Ein produktiver Einsatz erfolgt erst nach einem gesonderten Sicherheits- und Deployment-Review.

## 10. Bewusste Nicht-Ziele des ersten Prototyps

Der erste Prototyp ist keine produktiv freigegebene Anwendung. Insbesondere sind zunächst nicht enthalten:

- echte Mitarbeiterdaten;
- produktive Schlüsselverwaltung;
- endgültiger administrativer Entschlüsselungsmechanismus;
- produktive E-Mail- oder Push-Benachrichtigungen;
- verbindliche arbeitszeitrechtliche Prüfungen;
- native Android- oder iOS-Apps.

Diese Funktionen werden nicht durch unsichere Platzhalter vorgetäuscht. Sie werden ergänzt, sobald ihre fachlichen und sicherheitstechnischen Regeln feststehen.
