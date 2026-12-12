# Technik – Architektur, PHP-Backend und API

Dieses Dokument beschreibt die technische Gesamtarchitektur und den Einstieg in das PHP-Backend. Zusätzlich entsteht eine eigenständige ASP.NET-Web-Forms-Ausführung unter ../aspnet-webforms/. Beide Anwendungen teilen das Fachkonzept, aber nicht Laufzeit, Deployment oder automatisch die Datenbank. Die Microsoft-Zielumgebung ist noch zu bestätigen. Sicherheitsanforderungen und Freigabekriterien sind ergänzend in [sicherheitsarchitektur.md](sicherheitsarchitektur.md) beschrieben.

## Technische Gesamtarchitektur

**Stand:** 12.12.2026  
**Projektstatus:** Entwicklungs- und Working-Modell; keine Produktivfreigabe  
**Zielplattform:** Browseranwendung bei Manitu; native Smartphone-Apps für Android und iOS als spätere Clients

### 1. Verbindliche Architekturentscheidung

Die fachlichen Regeln und ihre Testfälle sind gemeinsam zu pflegen. Die beiden technischen Ausführungen besitzen dagegen getrennte Serveranwendungen, Laufzeiten und Datenzugriffsschichten. Eine gemeinsame Datenbank ist nicht vorausgesetzt.

| Client | Ziel |
|---|---|
| Browser auf Desktop und Laptop | Vollständiger, installationsfreier Zugang; bleibt Hauptzugang |
| Browser auf Windows | Vollständiger Zugang über den Browser |
| Native Android-App | Spätere Smartphone-App mit gleichem Funktionsumfang |
| Native iOS-App | Spätere Smartphone-App mit gleichem Funktionsumfang |
| Windows-Desktop-Programm | Nicht vorgesehen; keine EXE und keine Installation |

Die PHP-Ausführung stellt ihre PHP-API bereit und verwendet MySQL/MariaDB für die bestehende Manitu-Working-Installation sowie SQLite als zusätzlichen unterstützten Treiber. Die ASP.NET-Ausführung wird als eigenständige Web-Forms-Anwendung für Windows/IIS aufgebaut. Ihr Datenbankprovider ist noch offen, weil der Microsoft-Server und dessen Datenbank noch nicht bekannt sind. Microsoft SQL Server wird von der PHP-Ausführung derzeit nicht unterstützt. Rollen, Teamzugehörigkeit, Objektberechtigungen und fachliche Regeln müssen in jeder Ausführung serverseitig durchgesetzt werden.

### 2. Hosting- und Vertrauensmodell

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, technische und organisatorische Maßnahmen (TOM), Hostingbedingungen, Speicherorte und Backup-Regelungen zu prüfen.

Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, Manitu technisch vom Klartext auszuschließen, ist nicht vorgesehen. Die serverseitige PHP-Anwendung muss fachliche Daten lesen können, um Dienstplanregeln und Berechtigungen zentral durchzusetzen.

Daraus folgt keine pauschale Datenschutzfreigabe: Transportverschlüsselung, Schutz der gespeicherten Daten, Berechtigungen, Protokollierung, Aufbewahrung und Löschung bleiben verbindliche Anforderungen.

### 3. Technische Schichten

| Ebene | Technologie | Aufgabe |
|---|---|---|
| Browseroberfläche | HTML5, CSS, JavaScript-ES-Module | Kalender, Formulare, Mitarbeiter- und Teamleitungsansichten |
| Smartphone-Clients | Native Android-/iOS-Technologie (später festzulegen) | Mobile Oberfläche und sichere API-Anbindung |
| API / Server | PHP 8.2+, JSON (PHP-Ausführung); ASP.NET Web Forms / C# (zweite Ausführung) | Anmeldung, Kontoverwaltung, Dienstzeiten, Anträge, Tausche, Monitoring |
| Datenbank | MySQL/MariaDB (bestehende Manitu-Working-Installation); SQLite (unterstützter zusätzlicher Treiber) | Benutzer, Rollen, Mitgliedschaften, Dienste, Anträge, Audit-Ereignisse |
| Kommunikation | HTTPS, REST/JSON | Einheitliche Client-Server-Kommunikation |
| Passwortschutz | PHP `password_hash()` mit Argon2id | Passwort-Hashing |

Auf dem Manitu-Webserver ist kein Node.js erforderlich. Die Browseranwendung wird als JavaScript-Module und PHP-Seiten ausgeliefert.

### 4. Projektstruktur

```text
planung/
├── docs/
├── public/
│   ├── index.php
│   ├── verwaltung.php
│   ├── setup.php
│   ├── api/
│   └── assets/
├── src/
│   ├── Config/
│   ├── Security/
│   └── Services/
├── database/
├── tests/
└── README.md
```

Nur Dateien aus `public/` sollen direkt vom Webserver ausgeliefert werden. Konfiguration, Quellcode, SQL-Dateien und Dokumentation bleiben außerhalb des Webroots.

### 5. Backend und Persistenz

Das Backend verwendet PHP und PDO mit Prepared Statements. Geheimnisse liegen in einer lokalen Konfigurationsdatei außerhalb des Webroots oder in geeigneten Umgebungsvariablen.

Zentrale Datenbankpersistenz (MySQL/MariaDB und SQLite):
- Teams, globale Benutzerkonten, teambezogene Mitgliedschaften und Rollen;
- Dienstplaneinträge und Poolstatus;
- Frei-Anträge und Tauschangebote;
- Monatsstatus;
- Vertragliche Sollstunden mit Gültig-ab-Monat-Historie;
- mehrtägige Abwesenheiten;
- Audit-Ereignisse.

Dienstart-Vorlagen und individuelle Vorlageneinstellungen liegen derzeit lokal im Browser und werden nicht automatisch zwischen Geräten synchronisiert.

### 6. Fachliche Funktionen

Die Anwendung enthält unter anderem Monatskalender, Dienste über Mitternacht, Besetzungsprüfung, Monatsstatus Entwurf/Bearbeitung/Fertig, Teamverwaltung, Frei-Anträge, Diensttausch, mehrtägige Abwesenheiten, Druck/iCal und Jahresmonitoring. Die Jahresplanung bietet vier berechenbare Varianten: zwei Rotationsmodelle, ein Blockmodell und ein Poolmodell. Jedes berechnete Modell kann in der Vorschau bewertet, ausgewählt und übernommen werden.

Die konkrete Sechs-Wochen-Matrix für eines der Rotationsmodelle ist im [Fachkonzept](fachkonzept.md) dokumentiert. Sie ist von den weiteren Planungsvarianten zu unterscheiden.

### 7. API- und Berechtigungsregeln

- API-Basis: `/api/v1/`
- Datenformat: JSON in UTF-8
- Schreibende Aufrufe benötigen CSRF-Schutz bzw. für native Clients ein gleichwertiges Schutzverfahren.
- Identität, Sitzungsstatus, globale Kontosperre und Teammitgliedschaft werden serverseitig geprüft.
- Teamrollen gelten nur innerhalb des jeweiligen Teams.
- Objekt-IDs werden gegen Team und Eigentümer geprüft.
- Die Oberfläche und die App sind keine Sicherheitsgrenze.

Browser und Smartphone müssen dieselben fachlichen API-Endpunkte und Berechtigungsregeln verwenden. Für native Apps wird vor deren Implementierung das geeignete Authentifizierungs- und Token-Widerrufskonzept festgelegt.

### 8. Frontend- und Clientregeln

- JavaScript wird im Browser als native ES-Module organisiert.
- Fachliche Berechnungen sollen unabhängig von der Darstellung testbar sein.
- Benutzereingaben sind serverseitig zu validieren und korrekt auszugeben.
- Funktionen erhalten aussagekräftige deutsche Kommentare.
- Keine fremden Analyse- oder Werbeskripte ohne gesonderte Prüfung.
- Native Apps speichern Sitzungstokens nur in den geschützten Speichermechanismen des jeweiligen Betriebssystems.
- Abmelden und Geräteverlust müssen einen serverseitigen Sitzungswiderruf ermöglichen.

### 9. Sicherheit und Datenschutz

Vorhanden sind unter anderem Argon2id, serverseitige Sitzungen, CSRF-Schutz, Sicherheitsheader und Login-Rate-Limiting. Der aktuelle Entwicklungsstand enthält außerdem eine Korrektur der teambezogenen Mitgliedsaktivierung.

Offen sind die systematische Prüfung sämtlicher Objektberechtigungen, Integrationstests des Rate-Limiters, sichere Passwortwiederherstellung, unabhängige Audit-Sicherung, Wiederherstellungstests und ein unabhängiger Sicherheitsreview.

Details und Freigabekriterien stehen in [sicherheitsarchitektur.md](sicherheitsarchitektur.md).

### 10. Tests und Qualität

GitHub Actions führt automatisierte Syntax-, Projekt-, Datenbank- und ausgewählte Funktionsprüfungen aus. Dazu gehören Tests für Jahresplanungsvorschau und -übernahme. Diese Prüfungen sind keine vollständige Sicherheits- oder fachliche Abnahme.

Vor Produktivfreigabe sind API- und Negativtests für alle Rollen, Teams und Objektzugriffe, Datenbank-Integrationstests für Login-Rate-Limiting, Tests für parallele Änderungen, Nachtdienste und Monatsgrenzen, Tests für Frei-Anträge und Tauschtransaktionen, Backup-/Restore-Tests und ein unabhängiger Sicherheitsreview erforderlich.

Tests müssen synthetische Daten verwenden.

### 11. Entwicklungsschritte

1. Serverseitige Rollen- und Objektberechtigungen vollständig prüfen und testen.
2. Login-Schutz und Sitzungsverwaltung einschließlich Datenbanktests abschließen.
3. Auditierung, Benachrichtigungen, Backup und Wiederherstellung absichern.
4. AVV/TOM und Datenschutzanforderungen für den Hostingbetrieb prüfen.
5. Browseranwendung als vollständigen, installationsfreien Client absichern und freigeben.
6. API-Authentifizierung und native Android-/iOS-Apps auf derselben Backend-Architektur aufbauen.

Eine Windows-EXE oder installierbare Desktop-Anwendung ist nicht Teil der Planung.

---

## PHP-Backend und API-Einstieg

**Status:** Entwicklungsgrundlage, keine Produktivfreigabe.  
**Stand:** 12.12.2026

### 1. Voraussetzungen

- PHP 8.2 oder neuer;
- PDO und PDO-MySQL für MySQL/MariaDB; PDO-SQLite zusätzlich für den SQLite-Betrieb;
- MySQL 8.0 oder kompatibles MariaDB für die bestehende Manitu-Working-Installation; PDO_SQLite für den zusätzlichen SQLite-Betrieb (noch keine Produktivfreigabe);
- Microsoft SQL Server wird derzeit nicht unterstützt;
- HTTPS;
- Argon2id-Unterstützung für Passwort-Hashing.

Der Webserver benötigt kein Node.js. JavaScript-Dateien werden als ES-Module statisch ausgeliefert.

### 2. Öffentliche und interne Dateien

Das bevorzugte Webroot ist ausschließlich `public/`. Die Ordner `src/`, `database/`, `bin/`, `docs/` und `tests/` müssen außerhalb des öffentlich erreichbaren Verzeichnisses liegen.

Die Teamleitungs-Verwaltungsseite `public/verwaltung.php` prüft die angemeldete Sitzung, den aktiven Kontostatus, einen erzwungenen Passwortwechsel und die aktive Teamleiterrolle serverseitig. Bei fehlender Berechtigung antwortet sie mit HTTP 403; bei nicht möglicher Prüfung wird der Zugriff geschlossen (HTTP 503).

### 3. Datenbank

Das vollständige MySQL-/MariaDB-Schema für eine neue, leere Datenbank liegt unter `database/mysql-mariadb/schema.sql`; das SQLite-Schema liegt unter `database/sqlite/schema.sql`. Die früheren Einmal-Updates wurden aus dem Working-Modell entfernt, da beide vollständigen Schemata bereits den aktuellen Tabellenstand enthalten. Die Reset-Skripte liegen ebenfalls getrennt nach Datenbanktyp. Der bisherige Pfad `database/schema.sql` bleibt vorerst als Kompatibilitätspfad für bestehende Tests erhalten.

Konten, Rollen, Mitgliedschaften, Dienstzeiten, Frei-Anträge, Tauschangebote, Monatsstatus und Audit-Ereignisse werden zentral in der konfigurierten Datenbank geführt. Die Jahresplanung berechnet vier Varianten (zwei Rotationsmodelle, Blockmodell und Poolmodell); die Teamkonfiguration und die ausgewählte Planungsvariante sind dabei zu unterscheiden. Offene Pooldienste werden als nicht zugeordnete Einträge in `shifts` gekennzeichnet. Die Teamleitung kann weitere Teams anlegen und zwischen ihren Teamansichten wechseln.

Die Vertragssollstunden werden teamweit in `employee_contract_hours` gespeichert. Wochenstunden liegen als ganzzahlige Hundertstelstunden vor (z. B. 20,00 h = 2000); Monatswerte werden erst bei der Berechnung mit 52/12 umgerechnet. Es wird intern nicht auf zwei Nachkommastellen gerundet. Abweichende Monatssollwerte können zusätzlich zeitlich gestaffelt hinterlegt werden. Dienstart-Vorlagen liegen weiterhin lokal im Browser. Ein Rotationsmodell verwendet eine serverseitige Sechs-Wochen-Matrix mit Werktagsblöcken Montag bis Donnerstag und Wochenendblöcken Freitag bis Sonntag. Die modellübergreifende Jahresplanung erzeugt eine Vorschau und Bewertung für jedes berechnete Modell. Erkannte Konflikte werden ausgewiesen; fachliche Kollisionen dürfen nicht zu einem pauschalen Generatorabbruch führen. Die Teamleitung entscheidet nach Prüfung über die Übernahme.

Dienstzeiten werden serverseitig verarbeitet. Eine Ende-zu-Ende-Verschlüsselung gegen den Hoster ist kein Projektziel; der Schutz der gespeicherten Daten, Backups und Zugriffe bleibt erforderlich.

### 4. Serverkonfiguration

Die Datenbankverbindung unterstützt:
1. Umgebungsvariablen `APP_DB_HOST`, `APP_DB_NAME`, `APP_DB_USER`, `APP_DB_PASSWORD` und optional `APP_DB_PORT`;
2. lokale Datei `config.local.php` im Projektverzeichnis oberhalb des empfohlenen Webroots `public/`.

Die lokale Datei muss ein PHP-Array mit einem Abschnitt `database` zurückgeben. Eine Vorlage liegt in `config.local.example.php`. Die echte Datei wird durch `.gitignore` ausgeschlossen und darf nicht öffentlich erreichbar sein.

### 5. Erstes Teamleiterkonto

Für Shared Hosting ohne SSH steht `public/setup.php` als geschützte browserbasierte Ersteinrichtung zur Verfügung. Die lokale `config.local.php` muss dafür außerhalb von `public/` liegen und zusätzlich einen zufälligen `installer_key` mit mindestens 64 Zeichen enthalten.

Die Installationsseite prüft HTTPS, CSRF-Token, Installationsschlüssel und Argon2id in der tatsächlichen PHP-FPM-Umgebung. Sie legt Team, Benutzerkonto, Mitgliedschaft und Rollen `employee` sowie `team_lead` transaktional an. Nach erfolgreicher Einrichtung ist `installer_key` aus `config.local.php` zu entfernen.

Das Passwort muss mindestens 14 Zeichen lang sein. Es wird mit Argon2id gespeichert.

### 6. Aktuelle API-Endpunkte

Alle API-Routen liegen unter `/api/v1/`.

| Methode | Endpunkt | Zweck / Zugriff |
|---|---|---|
| GET | `/auth/csrf` | CSRF-Token für die Sitzung |
| POST | `/auth/login` | Anmeldung |
| GET | `/auth/me` | Aktuelle Benutzeridentität und Rollen |
| POST | `/auth/logout` | Abmeldung |
| POST | `/auth/update-profile` | Eigenen Namen, E-Mail und optional Passwort ändern |
| POST | `/auth/change-password` | Eigenes Passwort ändern |
| GET | `/team/members?team_id=...` | Teammitglieder für Teamleitung |
| GET | `/team/contract-hours?team_id=...` | Zentrale Vertragssollstundenhistorie für Teamleitung |
| POST | `/team/contract-hours` | Wochenstunden oder abweichendes Monatssoll speichern |
| POST | `/team/members` | Teammitglied anlegen |
| POST | `/team/members/manage` | Teammitgliedschaft aktivieren/deaktivieren, Passwort-Reset, Farbe setzen, Mitglied aus dem ausgewählten Team entfernen |
| GET | `/team/shifts?team_id=...&month=YYYY-MM` | Dienste des Monats abrufen |
| POST | `/team/shifts` | Dienst anlegen |
| POST | `/team/shifts/delete` | Dienst löschen |
| POST | `/team/rotation/generate-2027` | Direkte Erzeugung der festen Rotation 2027 (modellbezogener Alt-/Sonderpfad) |
| POST | `/team/create` | Zusätzliches Team anlegen; das Modell wird zunächst durch die Teamleitung festgelegt |
| GET | `/team/schedule-model` | Dienstplanmodell und Auswahlstatus des Teams abrufen |
| POST | `/team/schedule-model` | Gespeichertes Team-Dienstplanmodell festlegen; Wechsel nach dem ersten gespeicherten Dienst gesperrt |
| POST | `/team/pool-shifts` | Offenen Pooldienst durch Teamleitung bereitstellen |
| POST | `/team/pool-shifts/claim` | Offenen Pooldienst durch Mitarbeiter übernehmen |
| POST | `/team/pool-shifts/assign` | Offenen Pooldienst durch Teamleitung zuweisen |
| POST | `/team/pool-shifts/release` | Mitarbeiterzuordnung durch Teamleitung aufheben; der Dienst bleibt offen |
| POST | `/team/pool/generate-year` | Vollständigen Jahres-Poolplan erzeugen |
| POST | `/team/year-planning/preview` | Schreibfreie Jahresvorschau für das angeforderte Planungsmodell berechnen und bewerten |
| POST | `/team/year-planning/commit` | Das ausgewählte, zuvor berechnete Modell nach erneuter Prüfung übernehmen |
| GET | `/team/year-planning/operational-conflicts` | Bestehende bzw. operative Konflikte für den Planungszeitraum abrufen |
| POST | `/team/year-planning/preview` | Schreibfreie Jahresvorschau für das angeforderte Planungsmodell berechnen und bewerten |
| POST | `/team/year-planning/commit` | Das ausgewählte, zuvor berechnete Modell nach erneuter Prüfung übernehmen |
| GET | `/team/year-planning/operational-conflicts` | Bestehende bzw. operative Konflikte für den Planungszeitraum abrufen |
| GET | `/team/plan-status?team_id=...&month=YYYY-MM` | Monatsstatus abrufen |
| POST | `/team/plan-status` | Monatsstatus ändern |
| GET | `/team/free-requests?team_id=...` | Offene Anträge für Teamleitung bzw. eigene Antragsstatus |
| POST | `/team/free-requests` | Frei-Antrag für eigenen Dienst erstellen |
| POST | `/team/free-requests/decision` | Frei-Antrag genehmigen oder ablehnen |
| GET | `/team/shift-swaps?team_id=...` | Eigene Tauschangebote und offene Umsetzungen abrufen |
| POST | `/team/shift-swaps` | Tauschangebot erstellen |
| POST | `/team/shift-swaps/respond` | Angebot annehmen oder ablehnen |
| POST | `/team/shift-swaps/apply` | Bestätigten Tausch administrativ umsetzen |

Die Aktivierung und Deaktivierung wirkt auf die Mitgliedschaft im ausgewählten Team, nicht auf das globale Benutzerkonto. Ein global deaktiviertes Konto kann dadurch nicht reaktiviert werden.

Schreibende Anfragen benötigen den Header `X-CSRF-Token`. Sitzungen werden serverseitig gehalten. Die konkreten Rollen- und Objektprüfungen müssen vor Produktivfreigabe für sämtliche Routen vollständig überprüft werden.

### 7. Fachliche Services

- `AuthService`: Anmeldung, Passwortwechsel und Kontoeinstellungen.
- `TeamService`: Teamrollen, Mitgliedskonten, Aktivierung, Passwort-Reset, Kalenderfarben und Kontolöschung.
- `ShiftService`: zentrale Dienstabfrage, Anlage/Löschung, Überschneidungsprüfung und dienstbezogene Operationen.
- `YearPlanningService`: modellübergreifende Jahresvorschau, Bewertung, Konfliktauswertung und Übernahme der ausgewählten Planungsvariante.
- `AbsenceService`: mehrtägige Abwesenheiten und deren teambezogene Verwaltung.
- `FreeRequestService`: Frei-Anträge, Entscheidungen und abgelehnte Anträge.
- `ShiftSwapService`: Tauschangebote, Zustimmung/Ablehnung und transaktionale Umsetzung.
- `PoolService`: offene Pooldienste mit festen Dienstzeiten bereitstellen und durch Mitarbeiter transaktional übernehmen.
- `NtfyNotificationService`: optionale, serverseitig konfigurierte Push-Benachrichtigungen über ntfy.
- `NtfyNotificationService`: optionale, serverseitig konfigurierte Push-Benachrichtigungen über ntfy.
- `ContractHoursService`: teamweite Sollstundenhistorie, Speicherung als Hundertstelstunden und Auditierung.

Die Dienste verwenden Datenbanktransaktionen für zusammengehörige Änderungen. Audit-Ereignisse werden in derselben Anwendungsdatenbank gespeichert.

### 8. Poolmodell

Im Poolteam kann die Teamleitung einen vollständigen Jahres-Poolplan erzeugen. Für jeden Tag werden offene Früh-, Spät- und Nachtdienste angelegt; am Wochenende werden die entsprechenden Wochenend-Dienstarten verwendet. Mitarbeiter können offene Dienste selbst übernehmen. Die Übernahme erfolgt transaktional mit Zeilensperre; der Server prüft den offenen Status, die aktive Teammitgliedschaft und zeitliche Überschneidungen. Die Teamleitung kann offene Dienste direkt zuweisen oder die Zuordnung eines bereits übernommenen Dienstes aufheben. Beim Aufheben bleibt der Dienst bestehen und wird wieder offen. Die Teamleitung kann einen Dienst alternativ vollständig löschen. Offene Dienste gelten in der Besetzungsprüfung nicht als besetzte Arbeitszeit.

### 9. Browserfunktionen ohne API-/Datenbankpersistenz

Dienstart-Vorlagen werden weiterhin lokal im Browser verwaltet. Die Vertragssollstunden sind davon ausdrücklich ausgenommen und werden zentral in der konfigurierten Datenbank gespeichert. Die zentrale Historie unterstützt Wochenstunden und feste Monatssollwerte mit Gültig-ab-Monat-Logik. Bei einer noch leeren zentralen Historie übernimmt die Anwendung passende alte lokale Monatssollwerte einmalig, sofern die Mitarbeiter-ID zu einem aktiven Konto des Teams gehört.

Druck und iCal-Export werden clientseitig ausgeführt. Der iCal-Export erzeugt eine Momentaufnahme des aktuell geladenen Monats und keine Live-Abonnementadresse.

### 10. Sicherheitsstatus und noch offene Arbeiten

Vorhanden sind Argon2id-Passwort-Hashing, serverseitige Sitzungen, CSRF-Schutz, grundlegende Sicherheitsheader und datenbankgestütztes Login-Rate-Limiting. Die teambezogene Mitgliedsaktivierung wurde so korrigiert, dass sie nicht mehr das globale Benutzerkonto deaktiviert. Deaktivierung und Entfernung von Teamleitungen werden transaktionsgesichert unter Sperre des betroffenen Teams ausgeführt.

Vor einer Produktivfreigabe sind mindestens erforderlich:
- systematische Rollen-, Team- und Objektberechtigungsprüfung sämtlicher API-Aktionen mit Negativtests;
- Datenbank-Integrationstests und Sicherheitsabnahme des Login-Rate-Limitings;
- sicherer Passwort-Reset- und Sitzungswiderrufsprozess;
- unabhängige Audit-Sicherung und vorgesehene Benachrichtigungen;
- Backup- und Wiederherstellungskonzept mit erfolgreichem Test;
- Prüfung von AVV, TOM und Hostingbedingungen;
- unabhängiger Sicherheitsreview.


### Plattform- und Hostingentscheidung

Die Browseranwendung bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen und greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu. Für Windows wird keine EXE und keine installierbare Desktop-Anwendung entwickelt; Windows-Nutzer verwenden den Browser. Fachlogik und Berechtigungen werden ausschließlich zentral im PHP-Backend durchgesetzt.

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist kein Projektziel. Das entbindet nicht von HTTPS, sicherer Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.


### 7. Automatisierte Berechtigungstests

Die GitHub-Actions-Prüfung führt neben Syntax- und JavaScript-Tests auch PHP-Regressionstests aus. `tests/authorization.php` prüft die zentrale Rollenentscheidung mit SQLite. `tests/authorization-mysql.php` verwendet derzeit den Kompatibilitätspfad `database/schema.sql` für eine frische MySQL-8-Datenbank und prüft tatsächliche Service-Aufrufe auf teamübergreifende Zugriffe bei Frei-Anträgen, Tauschen, Abwesenheiten und Pooldiensten.

Die MySQL-Tests sind gezielte Negativtests für die geprüften Objektaktionen. Sie ersetzen weder einen vollständigen API-Routentest noch Parallelzugriffstests oder einen separaten Test auf der konkreten Manitu-/MariaDB-Version.


---

## Zweite technische Ausführung: ASP.NET Web Forms

Die zweite Anwendung wird getrennt im Verzeichnis ../aspnet-webforms/ aufgebaut. Da im Zielumfeld bereits .aspx-Seiten verwendet werden, ist klassisches ASP.NET Web Forms mit C# und .NET Framework 4.8 zunächst die Entwicklungsannahme. Die installierte Version muss vor dem Deployment anhand des tatsächlichen Windows-/IIS-Servers bestätigt werden. ASP.NET Core ist kein direkter Host für klassische Web-Forms-Seiten.

Die ASP.NET-Anwendung erhält eigene Authentifizierung, Sitzungsverwaltung, Rollen-/Objektberechtigungen, Geschäftsservices, Datenzugriffsschicht, Konfiguration und Tests. PHP-Dateien oder die PHP-API werden nicht als Laufzeitabhängigkeit verwendet. Das gemeinsame fachliche Referenzdokument ist fachkonzept.md.

Der Datenbankprovider wird erst nach Klärung des Microsoft-Serverumfelds festgelegt. Bis dahin werden weder SQL-Server-Schema noch produktive Verbindungsparameter vorgetäuscht. Details und offene Voraussetzungen stehen in ../aspnet-webforms/README.md und aspnet-webforms.md.
