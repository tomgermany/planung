# Dokumentation

Übersicht der Projektdokumentation. Stand: 20.12.2026.

| Dokument | Inhalt | Zielgruppe |
|---|---|---|
| [Handbuch](Handbuch.md) | Bedienung: Dienstplan, Frei-Antrag, Diensttausch, Smartphone-App, Jahresplanung, laufender Betrieb, Monitoring, Dienstplansicherung | Mitarbeiter, Teamleitung |
| [Betrieb und Administration](betrieb.md) | Installation, Konfiguration, Updates, Datenbank, Wartung, Sicherung, Tests | technische Administration |
| [Architektur und Sicherheit](Architektur-und-Sicherheit.md) | Architektur, Planungsmodelle, Sicherheitskonzept, native App-Anmeldung, Freigabekriterien | Entwicklung, Sicherheits- und Datenschutzprüfung |
| [Mobile-App](../mobile/README.md) | Entwicklung, Build, Sitzungsoptionen, Teststand Android | Entwicklung |

**Projektstatus:** Entwicklungsstand ohne Produktivfreigabe – bis zur formellen Freigabe ausschließlich synthetische Testdaten verwenden. Ein Überblick über Funktionen und Technik steht im [Haupt-README](../README.md).

**Regeln für die Weiterentwicklung:** Berechtigungen werden serverseitig geprüft, die Oberfläche ist keine Sicherheitsgrenze. Keine selbst entwickelten kryptografischen Verfahren. Keine echten Mitarbeiter- oder Dienstplandaten vor der Freigabe. Änderungen an Datenbankschemata müssen MySQL/MariaDB und SQLite berücksichtigen.
