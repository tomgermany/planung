# Datenbank

## Neue Datenbank einrichten

Für eine neue, leere Datenbank ist ausschließlich `schema.sql` vorgesehen.

1. In phpMyAdmin die neu angelegte, leere Datenbank auswählen.
2. Die Datei `schema.sql` über **Importieren** ausführen.
3. Anschließend die Anwendung wie in der Installationsdokumentation beschrieben einrichten.

`schema.sql` enthält den vollständigen aktuellen Tabellenstand. Es werden keine Migrationsdateien benötigt. Das Skript ist nicht dafür gedacht, eine bereits befüllte oder ältere Datenbank zu aktualisieren.

## Testdaten zurücksetzen

Die folgenden Dateien sind ausschließlich für die Entwicklung und das Working-Modell vorgesehen:

- **reset-testdaten.sql:** Löscht sämtliche Dienste und Audit-Ereignisse aller Teams. Benutzerkonten, Teams, Teammitgliedschaften, Rollen und Kalenderfarben bleiben erhalten.
- **reset-rotation-2027.sql:** Löscht sämtliche Dienste des Kalenderjahres 2027 aus allen Teams. Andere Daten bleiben erhalten.
- **preview-reset-rotation.sql:** Rein lesende Vorschau der Rotationsteams und der betroffenen Datensatzanzahlen.
- **reset-rotation-all.sql:** Vollständiger Reset aller Dienstplandaten ausschließlich für Teams mit `schedule_model = 'rotation'`. Entfernt Dienste, Frei-Anträge, Tauschangebote, Monatsstatus und zugehörige Dienstplan-Audit-Ereignisse aus `audit_events`. Benutzer, Teams, Rollen, Mitgliedschaften, Kalenderfarben, Sollstunden, Abwesenheiten, Teameinstellungen und sämtliche Pool-Team-Daten bleiben erhalten.

### Vollständiger Reset des Rotationsdienstplans

1. In phpMyAdmin die Datenbank des Working-Modells auswählen.
2. Zuerst den Inhalt von `preview-reset-rotation.sql` im SQL-Reiter ausführen. Dieses Skript löscht nichts.
3. Die angezeigten Team-IDs und Datensatzanzahlen prüfen.
4. Nur wenn die Vorschau stimmt, den Inhalt von `reset-rotation-all.sql` im SQL-Reiter ausführen.
5. In der abschließenden Ergebnistabelle müssen alle fünf Restzähler je Rotationsteam den Wert 0 anzeigen.

Das Löschskript entfernt alle Zeiträume, nicht nur das Kalenderjahr 2027. Poolteams werden anhand von `teams.schedule_model` ausdrücklich ausgeschlossen. Abwesenheits- und sonstige Audit-Einträge bleiben erhalten.

**Achtung:** Diese Skripte sind destruktive Testwerkzeuge und nicht für produktive Datenbanken bestimmt. Vor der Ausführung immer die ausgewählte Datenbank und die angezeigten Team-IDs prüfen.

## Mehrtägige Abwesenheiten

Die Tabelle `team_absences` ist Bestandteil des vollständigen `schema.sql`. Bei einer neu angelegten Testdatenbank genügt der Import des vollständigen Schemas. Für eine bereits bestehende Datenbank muss `update-team-absences.sql` einmalig importiert werden. Das Skript nicht erneut ausführen, wenn die Tabelle bereits existiert. Das vollständige Schema darf nicht über eine bestehende Datenbank importiert werden.
