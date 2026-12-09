# PHP-Backend und API-Einstieg

**Status:** Entwicklungsgrundlage, keine Produktivfreigabe.  
**Stand:** 07.12.2026

## 1. Voraussetzungen

- PHP 8.2 oder neuer;
- PDO und PDO-MySQL;
- MySQL 8.0 oder kompatibles MariaDB;
- HTTPS;
- Argon2id-Unterstützung für Passwort-Hashing.

Der Webserver benötigt kein Node.js. JavaScript-Dateien werden als ES-Module statisch ausgeliefert.

## 2. Öffentliche und interne Dateien

Das bevorzugte Webroot ist ausschließlich `public/`. Die Ordner `src/`, `database/`, `bin/`, `docs/` und `tests/` müssen außerhalb des öffentlich erreichbaren Verzeichnisses liegen.

Die Teamleitungs-Verwaltungsseite `public/verwaltung.php` prüft die angemeldete Sitzung, den aktiven Kontostatus, einen erzwungenen Passwortwechsel und die aktive Teamleiterrolle serverseitig. Bei fehlender Berechtigung antwortet sie mit HTTP 403; bei nicht möglicher Prüfung wird der Zugriff geschlossen (HTTP 503).

## 3. Datenbank

Das vollständige Schema für eine neue, leere Datenbank liegt in `database/schema.sql`. Für eine bestehende Testdatenbank werden – sofern noch nicht angewendet – die einmaligen Updates `database/update-pool-model.sql`, danach `database/update-contract-hours.sql` und anschließend `database/update-team-model-selection.sql` benötigt. Sie ergänzen das Poolmodell, die zentrale Vertragssollstundenhistorie und die Modellwahl für neu angelegte Teams. Vorhandene Dienste und bestehende Teammodelle bleiben erhalten. Jedes Update darf nur einmal und nur nach Datenbanksicherung ausgeführt werden.

Konten, Rollen, Mitgliedschaften, Dienstzeiten, Frei-Anträge, Tauschangebote, Monatsstatus und Audit-Ereignisse werden zentral in MySQL geführt. Teams besitzen ein Dienstplanmodell (`rotation` oder `pool`); offene Pooldienste werden als nicht zugeordnete Einträge in `shifts` gekennzeichnet. Die Teamleitung kann weitere Teams anlegen und zwischen ihren Teamansichten wechseln.

Die Vertragssollstunden werden teamweit in `employee_contract_hours` gespeichert. Wochenstunden liegen als ganzzahlige Hundertstelstunden vor (z. B. 20,00 h = 2000); Monatswerte werden erst bei der Berechnung mit 52/12 umgerechnet. Es wird intern nicht auf zwei Nachkommastellen gerundet. Abweichende Monatssollwerte können zusätzlich zeitlich gestaffelt hinterlegt werden. Dienstart-Vorlagen liegen weiterhin lokal im Browser. Die Jahresplanung verwendet eine serverseitige Sechs-Wochen-Matrix mit Werktagsblöcken Montag bis Donnerstag und Wochenendblöcken Freitag bis Sonntag. Die Berechnungs- und Bewertungsreihenfolge ist in `docs/jahresplanung-berechnungslogik.md` beschrieben. Die Rotation arbeitet als Best-Effort-Vorschlag: erkannte Konflikte werden angezeigt und können nach ausdrücklicher Bestätigung durch die Teamleitung manuell bearbeitet werden.

Dienstzeiten werden serverseitig verarbeitet. Eine Ende-zu-Ende-Verschlüsselung gegen den Hoster ist kein Projektziel; der Schutz der gespeicherten Daten, Backups und Zugriffe bleibt erforderlich.

## 4. Serverkonfiguration

Die Datenbankverbindung unterstützt:
1. Umgebungsvariablen `APP_DB_HOST`, `APP_DB_NAME`, `APP_DB_USER`, `APP_DB_PASSWORD` und optional `APP_DB_PORT`;
2. lokale Datei `config.local.php` im Projektverzeichnis oberhalb des empfohlenen Webroots `public/`.

Die lokale Datei muss ein PHP-Array mit einem Abschnitt `database` zurückgeben. Eine Vorlage liegt in `config.local.example.php`. Die echte Datei wird durch `.gitignore` ausgeschlossen und darf nicht öffentlich erreichbar sein.

## 5. Erstes Teamleiterkonto

Für Shared Hosting ohne SSH steht `public/setup.php` als geschützte browserbasierte Ersteinrichtung zur Verfügung. Die lokale `config.local.php` muss dafür außerhalb von `public/` liegen und zusätzlich einen zufälligen `installer_key` mit mindestens 64 Zeichen enthalten.

Die Installationsseite prüft HTTPS, CSRF-Token, Installationsschlüssel und Argon2id in der tatsächlichen PHP-FPM-Umgebung. Sie legt Team, Benutzerkonto, Mitgliedschaft und Rollen `employee` sowie `team_lead` transaktional an. Nach erfolgreicher Einrichtung ist `installer_key` aus `config.local.php` zu entfernen.

Das Passwort muss mindestens 14 Zeichen lang sein. Es wird mit Argon2id gespeichert.

## 6. Aktuelle API-Endpunkte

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
| POST | `/team/rotation/generate-2027` | Rotationsplan 2027 erzeugen |
| POST | `/team/create` | Zusätzliches Team anlegen; das Modell wird zunächst durch die Teamleitung festgelegt |
| GET | `/team/schedule-model` | Dienstplanmodell und Auswahlstatus des Teams abrufen |
| POST | `/team/schedule-model` | Rotations- oder Poolmodell festlegen; Wechsel nach dem ersten gespeicherten Dienst gesperrt |
| POST | `/team/pool-shifts` | Offenen Pooldienst durch Teamleitung bereitstellen |
| POST | `/team/pool-shifts/claim` | Offenen Pooldienst durch Mitarbeiter übernehmen |
| POST | `/team/pool-shifts/assign` | Offenen Pooldienst durch Teamleitung zuweisen |
| POST | `/team/pool-shifts/release` | Mitarbeiterzuordnung durch Teamleitung aufheben; der Dienst bleibt offen |
| POST | `/team/pool/generate-year` | Vollständigen Jahres-Poolplan erzeugen |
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

## 7. Fachliche Services

- `AuthService`: Anmeldung, Passwortwechsel und Kontoeinstellungen.
- `TeamService`: Teamrollen, Mitgliedskonten, Aktivierung, Passwort-Reset, Kalenderfarben und Kontolöschung.
- `ShiftService`: zentrale Dienstabfrage, Anlage/Löschung, Überschneidungsprüfung und Rotationsgenerierung.
- `FreeRequestService`: Frei-Anträge, Entscheidungen und abgelehnte Anträge.
- `ShiftSwapService`: Tauschangebote, Zustimmung/Ablehnung und transaktionale Umsetzung.
- `PoolService`: offene Pooldienste mit festen Dienstzeiten bereitstellen und durch Mitarbeiter transaktional übernehmen.
- `ContractHoursService`: teamweite Sollstundenhistorie, Speicherung als Hundertstelstunden und Auditierung.

Die Dienste verwenden Datenbanktransaktionen für zusammengehörige Änderungen. Audit-Ereignisse werden in derselben Anwendungsdatenbank gespeichert.

## 8. Poolmodell

Im Poolteam kann die Teamleitung einen vollständigen Jahres-Poolplan erzeugen. Für jeden Tag werden offene Früh-, Spät- und Nachtdienste angelegt; am Wochenende werden die entsprechenden Wochenend-Dienstarten verwendet. Mitarbeiter können offene Dienste selbst übernehmen. Die Übernahme erfolgt transaktional mit Zeilensperre; der Server prüft den offenen Status, die aktive Teammitgliedschaft und zeitliche Überschneidungen. Die Teamleitung kann offene Dienste direkt zuweisen oder die Zuordnung eines bereits übernommenen Dienstes aufheben. Beim Aufheben bleibt der Dienst bestehen und wird wieder offen. Die Teamleitung kann einen Dienst alternativ vollständig löschen. Offene Dienste gelten in der Besetzungsprüfung nicht als besetzte Arbeitszeit.

## 9. Browserfunktionen ohne API-/Datenbankpersistenz

Dienstart-Vorlagen werden weiterhin lokal im Browser verwaltet. Die Vertragssollstunden sind davon ausdrücklich ausgenommen und werden zentral in MySQL gespeichert. Die zentrale Historie unterstützt Wochenstunden und feste Monatssollwerte mit Gültig-ab-Monat-Logik. Bei einer noch leeren zentralen Historie übernimmt die Anwendung passende alte lokale Monatssollwerte einmalig, sofern die Mitarbeiter-ID zu einem aktiven Konto des Teams gehört.

Druck und iCal-Export werden clientseitig ausgeführt. Der iCal-Export erzeugt eine Momentaufnahme des aktuell geladenen Monats und keine Live-Abonnementadresse.

## 10. Sicherheitsstatus und noch offene Arbeiten

Vorhanden sind Argon2id-Passwort-Hashing, serverseitige Sitzungen, CSRF-Schutz, grundlegende Sicherheitsheader und datenbankgestütztes Login-Rate-Limiting. Die teambezogene Mitgliedsaktivierung wurde so korrigiert, dass sie nicht mehr das globale Benutzerkonto deaktiviert. Deaktivierung und Entfernung von Teamleitungen werden transaktionsgesichert unter Sperre des betroffenen Teams ausgeführt.

Vor einer Produktivfreigabe sind mindestens erforderlich:
- systematische Rollen-, Team- und Objektberechtigungsprüfung sämtlicher API-Aktionen mit Negativtests;
- Datenbank-Integrationstests und Sicherheitsabnahme des Login-Rate-Limitings;
- sicherer Passwort-Reset- und Sitzungswiderrufsprozess;
- unabhängige Audit-Sicherung und vorgesehene Benachrichtigungen;
- Backup- und Wiederherstellungskonzept mit erfolgreichem Test;
- Prüfung von AVV, TOM und Hostingbedingungen;
- unabhängiger Sicherheitsreview.


## Plattform- und Hostingentscheidung

Die Browseranwendung bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen und greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu. Für Windows wird keine EXE und keine installierbare Desktop-Anwendung entwickelt; Windows-Nutzer verwenden den Browser. Fachlogik und Berechtigungen werden ausschließlich zentral im PHP-Backend durchgesetzt.

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist kein Projektziel. Das entbindet nicht von HTTPS, sicherer Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.


## 7. Automatisierte Berechtigungstests

Die GitHub-Actions-Prüfung führt neben Syntax- und JavaScript-Tests auch PHP-Regressionstests aus. `tests/authorization.php` prüft die zentrale Rollenentscheidung mit SQLite. `tests/authorization-mysql.php` verwendet dagegen das vollständige `database/schema.sql` in einer frischen MySQL-8-Datenbank und prüft tatsächliche Service-Aufrufe auf teamübergreifende Zugriffe bei Frei-Anträgen, Tauschen, Abwesenheiten und Pooldiensten.

Die MySQL-Tests sind gezielte Negativtests für die geprüften Objektaktionen. Sie ersetzen weder einen vollständigen API-Routentest noch Parallelzugriffstests oder einen separaten Test auf der konkreten Manitu-/MariaDB-Version.
