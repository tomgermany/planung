# Dokumentationsübersicht

Diese Dokumente beschreiben den Entwicklungsstand des Branches `sicherheit`. Die Dokumentation wird gemeinsam mit dem Code gepflegt. Änderungen auf diesem Branch werden nicht automatisch nach `main` übernommen.

## Verbindliche Plattform- und Hostingentscheidung

- Die Browseranwendung bleibt vollständig und installationsfrei nutzbar.
- Native Smartphone-Apps für Android und iOS sind als spätere Clients vorgesehen.
- Für Windows wird keine EXE und keine installierbare Desktop-Anwendung entwickelt; dort wird der Browser verwendet.
- Alle Clients greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu.
- Manitu wird als vertraglich gebundener, vertrauenswürdiger Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO und TOM zu prüfen.
- Ende-zu-Ende-Verschlüsselung gegen den Hosting-Anbieter ist kein Projektziel. Sicherheitsmaßnahmen konzentrieren sich auf Transport- und Speicherschutz, serverseitige Berechtigungen, Protokollierung und Angriffsschutz.

## Handbücher

| Dokument | Zielgruppe | Inhalt |
|---|---|---|
| [benutzer.md](benutzer.md) | Mitarbeiter | Anmeldung, eigener Dienstplan, offene Pooldienste, Frei-Antrag, Diensttausch, Drucken und iCal |
| [teamleitung.md](teamleitung.md) | Teamleitungen | Jahresplanung, Vertragssollstunden, Abwesenheiten, Dienstplanpflege, Frei-Anträge, Tausche, Monitoring und Teamverwaltung |
| [admin.md](admin.md) | Technische Administration | Installation, Updates, Datenbankschema, Konfiguration, Wartung, Backups und Sicherheitsstatus |

## Technische Dokumentation

- [manitu-installation.md](manitu-installation.md) – Installation und Update auf Manitu Shared Hosting
- [backend-einstieg.md](backend-einstieg.md) – PHP-Backend, Datenmodell, API und Berechtigungsprinzipien
- [technische-architektur.md](technische-architektur.md) – gemeinsame Browser-/Smartphone-Architektur
- [sicherheitsarchitektur.md](sicherheitsarchitektur.md) – Bedrohungsmodell, vorhandene Schutzmaßnahmen und offene Sicherheitsarbeiten
- [anforderungskonzept.md](anforderungskonzept.md) – fachliche Anforderungen und Umsetzungsstatus
- [ROTATIONSPLAN-2027.md](ROTATIONSPLAN-2027.md) – Sechs-Wochen-Matrix und Kontenzuordnung

## Versions- und Freigabehinweis

Vor jeder Installation oder Aktualisierung Branch und Commit kontrollieren und die Hinweise in `admin.md` sowie `manitu-installation.md` beachten. Die Anwendung ist noch nicht produktiv freigegeben. Bis zum Abschluss der Sicherheits-, Datenschutz- und Wiederherstellungsprüfungen ausschließlich synthetische Testdaten verwenden.
