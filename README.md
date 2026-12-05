# Dienstplanung

Webanwendung zur teamweiten Dienstplanung mit späterer Unterstützung für Android und iOS.

## Technische Grundlage

- JavaScript (ES-Module) im Browser
- PHP 8.2 oder neuer als Backend
- MySQL 8.0 oder kompatibles MariaDB
- REST-API über HTTPS
- Web Crypto API als vorgesehene Grundlage für die spätere clientseitige Verschlüsselung
- Kein Node.js auf dem Webserver erforderlich

## Aktueller Stand: Working Model

Der Branch working-model enthält einen lauffähigen Entwicklungsprototyp mit PHP-Anmeldung und MySQL-Kontenverwaltung. Der Branch working-model-manitu ergänzt eine für manitu Shared Hosting geeignete lokale Datenbankkonfiguration, eine geschützte browserbasierte Ersteinrichtung und eine Installationsanleitung.

Enthalten sind:
- Anmelde- und Abmeldeoberfläche mit serverseitiger PHP-Sitzung;
- Passwortspeicherung mit Argon2id sowie eigene Passwortänderung;
- CSRF-Schutz für schreibende API-Anfragen;
- Teams, Mitgliedschaften und mehrere teambezogene Rollen;
- geschützte einmalige Ersteinrichtung des ersten Teams und Teamleiterkontos ohne SSH;
- Teamleiteroberfläche zum Anlegen weiterer Mitarbeiterkonten;
- Vergabe der zusätzlichen Teamleiterrolle an mehrere Personen;
- responsive Dienstplan-Demo mit acht synthetischen Mitarbeitern und kalenderbasierter Monatsansicht;
- Monatsnavigation sowie Dienste direkt im Kalender eintragen/löschen;
- separate kalenderbasierte Besetzungsprüfung mit rot markierten Fehlzeiten;
- Nachtdienste über Mitternacht;
- Verhinderung zeitlicher Überschneidungen derselben Person;
- minutengenaue Prüfung der täglichen Mindestbesetzung;
- Monatsstundenübersicht je Mitarbeiter mit Wochenarbeitszeit und Soll-Richtwert;
- automatisierte JavaScript-Tests und PHP-/JavaScript-Syntaxprüfungen in GitHub Actions.

**Wichtig:** Konten, Rollen und Dienstzeiten werden teambezogen in MySQL gespeichert. Die bisherigen Demo-Mitarbeiterkennungen, Dienstart-Vorlagen und monatlichen Sollstunden-Einstellungen sind in dieser Ausbaustufe noch nicht mit den echten Mitarbeiterkonten bzw. einer zentralen Datenhaltung verknüpft. Die Dienstzeiten werden serverseitig verarbeitet und sind noch nicht clientseitig verschlüsselt. Das Working Model ist daher ausdrücklich nicht für echte Mitarbeiter- oder Dienstplandaten freigegeben.

Der Sollwert in der Demo ist ein rechnerischer Richtwert auf Basis von Wochenstunden × 52 / 12. Feiertage, individuelle Vertragsregeln, Urlaub und arbeitsrechtliche Sonderfälle werden noch nicht berücksichtigt.

## Einrichtung

Die Voraussetzungen, Datenbanktabellen, Konfigurationswege und Schritte zum einmaligen Anlegen des ersten Teamleiterkontos stehen in der Dokumentation zum PHP-Backend.

Für die Installation auf manitu siehe docs/manitu-installation.md. Das Webroot soll auf public/ zeigen. Der Hoster muss PHP mit PDO-MySQL und Argon2id bereitstellen. Für die browserbasierte Ersteinrichtung ist kein SSH-/CLI-Zugang erforderlich.

## Entwicklungsgrundsätze

- main bleibt stabil; neue Arbeiten erfolgen in Branches und Pull Requests.
- Jede selbst entwickelte Funktion erhält einen ausführlichen deutschen Kommentar.
- Fachliche Berechnungen liegen getrennt von der Darstellung und werden automatisiert getestet.
- Keine selbst entwickelten kryptografischen Verfahren.
- Serverseitige Berechtigungsprüfung ist verpflichtend; die Oberfläche allein ist keine Zugriffskontrolle.
- Ausschließlich synthetische Testdaten, bis Verschlüsselung und Sicherheitskonzept umgesetzt und unabhängig geprüft sind.

## Dokumentation

- Fachliches Anforderungskonzept: docs/anforderungskonzept.md
- Sicherheitsarchitektur: docs/sicherheitsarchitektur.md
- Technische Architektur: docs/technische-architektur.md
- PHP-Backend und API-Einstieg: docs/backend-einstieg.md
- Installation bei manitu: docs/manitu-installation.md
