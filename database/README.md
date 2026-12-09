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


## Jahresplanung für Rotationsteams

Das vollständige `schema.sql` enthält zusätzlich:

- `rotation_slots`: die sechs konfigurierbaren Rotationsplätze je Rotationsteam.
- `team_absences.absence_category`: Urlaub, Fortbildung, Elternzeit oder Sonstiges.
- `team_absences.absence_status`: fest oder vorläufig.
- `year_plan_runs`: Protokoll der ausdrücklich übernommenen Jahrespläne.

### Bestehende Datenbank aktualisieren

Bei einer bereits eingerichteten Datenbank **nicht** erneut `schema.sql` importieren. Stattdessen:

1. Vorher in phpMyAdmin ein Datenbank-Backup erstellen.
2. Falls die ältere Datenbank die Tabelle `team_absences` noch nicht enthält, zuerst `update-team-absences.sql` einmalig ausführen.
3. Danach `upgrade-jahresplanung.sql` einmalig im SQL-Reiter der bestehenden Working-Datenbank ausführen.
4. Anschließend die Jahresplanung öffnen und die sechs Rotationsplätze dem Rotationsteam zuordnen.

Vorhandene Abwesenheiten bleiben erhalten. Sie erhalten beim Upgrade automatisch die Vorgaben `Sonstiges` und `Fest`. Poolteams werden von der Jahresplanung nicht verändert.

### Ablauf der Jahresplanung

1. Die Teamleitung öffnet `/jahresplanung.php`.
2. Für das ausgewählte Rotationsteam werden sechs aktive Mitarbeiter den sechs Rotationsplätzen zugeordnet.
3. Die Vorschau berechnet sechs mögliche Startphasen der Sechs-Wochen-Matrix und wählt die nach proportionaler Belastung, Abwesenheiten, Ruhezeiten, Wochenendverteilung, Dienstarten und Stundenkonto günstigste Variante.
4. Die Vorschau speichert keine Dienste. Feste Abwesenheiten werden ausgeschlossen; vorläufige Abwesenheiten können wahlweise als Ausschluss behandelt werden oder als Warnung in die Vorschau eingehen.
5. Die Übernahme ist nur bei vollständiger Besetzung, vorhandenen Wochenstunden ab Januar für alle sechs Mitarbeiter und unveränderter Vorschau möglich. Bereits vorhandene Dienste im Zieljahr werden niemals überschrieben.
6. Die Seite kann außerdem bestehende Jahresdienste auf Abwesenheits- und Ruhezeitkonflikte prüfen und konfliktfreie Ersatzpersonen vorschlagen. Ersatzzuweisungen werden nicht automatisch vorgenommen.

**Schichtblöcke im aktuellen Rotationsmodell:** FD, SD und ND laufen jeweils Montag bis Donnerstag (vier aufeinanderfolgende Dienste). FD-WE, SD-WE und ND-WE laufen jeweils Freitag bis Sonntag (drei aufeinanderfolgende Dienste). Der ND-WE umfasst die Nächte Freitag auf Samstag, Samstag auf Sonntag und Sonntag auf Montag; die letzte Nacht endet Montag um 06:00 Uhr. Wochenendblöcke werden nicht geteilt. Nach einem abgeschlossenen Nachtdienstblock sind mindestens zwei vollständige Kalendertage ohne Dienst vorgesehen. Die Nachtanrechnung gemäß Team-Einstellung beeinflusst nur das Planungs-Stundenkonto; für Belastung, Abdeckung und Ruhezeiten zählt der Nachtdienst als voller Dienst mit seiner tatsächlichen Zeitspanne.

**Hinweis zur Stundenbewertung:** Die Jahres-Sollzeit wird aus den hinterlegten Wochenstunden und deren Gültigkeitsmonaten abgeleitet. Eine abschließende rechtliche Bewertung der Sollstunden-Gutschrift bei Urlaub, Fortbildung und Elternzeit ist damit noch nicht festgelegt und muss vor dem produktiven Einsatz gesondert abgestimmt werden.
