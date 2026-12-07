# Datenbank

## Neue Datenbank einrichten

Für eine neue, leere Datenbank ist ausschließlich `schema.sql` vorgesehen.

1. In phpMyAdmin die neu angelegte, leere Datenbank auswählen.
2. Die Datei `schema.sql` über **Importieren** ausführen.
3. Anschließend die Anwendung wie in der Installationsdokumentation beschrieben einrichten.

`schema.sql` enthält den vollständigen aktuellen Tabellenstand. Es werden keine Migrationsdateien benötigt. Das Skript ist nicht dafür gedacht, eine bereits befüllte oder ältere Datenbank zu aktualisieren.

## Testdaten zurücksetzen

Die beiden Dateien `reset-testdaten.sql` und `reset-rotation-2027.sql` sind ausschließlich für die Entwicklung und das Testen vorgesehen.

- **reset-testdaten.sql:** Löscht sämtliche Dienste und Audit-Ereignisse aller Teams. Benutzerkonten, Teams, Teammitgliedschaften, Rollen und Kalenderfarben bleiben erhalten.
- **reset-rotation-2027.sql:** Löscht sämtliche Dienste des Kalenderjahres 2027 aus allen Teams. Andere Daten bleiben erhalten.

**Wichtig:** Beide Skripte löschen Daten unwiderruflich. Vor dem Ausführen in phpMyAdmin unbedingt kontrollieren, dass die richtige Testdatenbank ausgewählt ist. Nicht in einer produktiven Datenbank ausführen. Bei Bedarf vorher ein Backup erstellen.


## Mehrtägige Abwesenheiten

Die Tabelle `team_absences` ist Bestandteil des vollständigen `schema.sql`. Bei einer neu angelegten Testdatenbank genügt der Import des vollständigen Schemas. Für eine bereits bestehende Datenbank muss `update-team-absences.sql` nach einer Sicherung genau einmal importiert werden. Das Skript nicht erneut ausführen, wenn die Tabelle bereits existiert. Das vollständige Schema darf nicht über eine bestehende Datenbank importiert werden.
