# Dienstplanung

Responsive Dienstplananwendung mit PHP-Backend, MySQL und JavaScript. Der Browser ist der vollständige, installationsfreie Zugang; die native Android-App ist als zusätzlicher Client implementiert, die iOS-Plattform benötigt noch eine eigene Geräteabnahme.

**Produktivfreigabe:** nicht erteilt – bis zur formellen Freigabe ausschließlich synthetische Testdaten verwenden.

## Plattform und Hosting

- Browser auf Windows, macOS, Linux und Smartphones: vollständiger Zugang ohne Installation.
- Die native Android-App ist als zusätzlicher Client derselben Anwendung implementiert; die iOS-Plattform ist vorbereitet und benötigt noch eine eigene Geräteabnahme.
- Alle Clients verwenden dieselbe PHP-API, Benutzerkonten, Rollen, Berechtigungen und MySQL-Datenbank.
- Ende-zu-Ende-Verschlüsselung gegen den Hosting-Anbieter ist kein Projektziel. Fachliche Daten werden serverseitig verarbeitet; HTTPS, sicherer Speicherschutz, restriktive Berechtigungen und Protokollierung bleiben erforderlich.

## Technische Grundlage

- PHP 8.2 oder neuer, MySQL 8.0 oder kompatibles MariaDB
- JavaScript als native ES-Module
- REST-API mit JSON über HTTPS
- Kein Node.js auf dem Webserver erforderlich
- Zielhosting: PHP-/MySQL-Shared-Hosting

## Aktueller Funktionsumfang

- Persönliche Anmeldung, Kontoeinstellungen und teambezogene Rollen/Mitgliedschaften
- Jahresplanung mit wählbarem Planungsmodell: **Rotation** (Sechs-Wochen-Matrix), **Block** (2-/4-Tage-Blöcke) und **Pool** (offene Dienste). Die Teamleitung wählt die beteiligten Mitarbeiter, berechnet jedes Modell auf Basis von Wochenstunden und Abwesenheiten, vergleicht die entstehenden Konflikte und übernimmt dann ein Modell
- Vertragliche Sollstunden mit Gültig-ab-Monat-Historie
- Mehrtägige Abwesenheiten
- Besetzungsprüfung, Frei-Anträge und Diensttausch
- Monatskalender, Druckansichten, iCalendar-Export und Jahresmonitoring
- Optionale ntfy-Teamnachrichten mit Versandstatus und manuellem Wiederholungsversand
- Teamverwaltung und Audit-Protokollierung

## Sicherheit und Freigabestatus

Vorhanden sind unter anderem Argon2id-Passwort-Hashing, serverseitige Sitzungen, CSRF-Schutz, Sicherheitsheader, mehrstufiges Login-/Refresh- und Passwortbestätigungs-Rate-Limiting, native Token-/Geräteverwaltung sowie teambezogene Berechtigungsprüfungen. Automatisierte CI-Prüfungen umfassen PHP-/JavaScript-Prüfungen, gezielte MySQL- und HTTP-Berechtigungstests sowie Parallelzugriffstests für Teamleitungsänderungen.

Diese Tests sind keine vollständige Sicherheitsabnahme. Vor Produktivbetrieb bleiben insbesondere unabhängige Audit-Sicherung und Benachrichtigung, sicherer Passwort-Reset und Sitzungswiderruf, nachgewiesene Backup-Wiederherstellung, Datenschutz-/Hostingprüfung und unabhängiger Sicherheitsreview zu erledigen.

## Datenhaltung

MySQL speichert Benutzerkonten, Teammitgliedschaften, Rollen, Dienstzeiten, Poolstatus, Abwesenheiten, Anträge, Tausche, Monatsstatus, Vertragssollstunden und Audit-Ereignisse. Dienstart-Vorlagen werden derzeit lokal im Browser verwaltet und nicht automatisch zwischen Geräten synchronisiert.

## Dokumentation

- [Handbuch](Handbuch.md): Mitarbeiter, Teamleitung und Administration; einschließlich Smartphone-App, Installation, Konfiguration, Updates und Wartung
- [Architektur und Sicherheitsanforderungen](Architektur-und-Sicherheit.md): Architektur, Anforderungen, Planungsmodelle, Benachrichtigungen, Sicherheit und Freigabekriterien
- [Mobile-App: technische Dokumentation](mobile-auth-geraetekonzept.md): Anmeldung, Tokens, Geräteverwaltung und Sicherheitsmaßnahmen
- [Mobile-App: Bestandsaufnahme](mobile-bestandsaufnahme.md): historischer Ausgangspunkt vor der Implementierung
- [Mobile-App: Testprotokoll](mobile-testprotokoll.md): manuell bestätigte Android-Funktionen

## Entwicklungs- und Qualitätsregeln

- PHP- und JavaScript-Funktionen erhalten aussagekräftige deutsche Kommentare.
- Serverseitige Berechtigungsprüfung ist verpflichtend; die Oberfläche ist keine Sicherheitsgrenze.
- Keine selbst entwickelten kryptografischen Verfahren.
- Keine echten Mitarbeiter- oder Dienstplandaten vor einer formellen Produktivfreigabe.
