# Rotationsplan 2027

## Verbindliche Grundlage

Der Dienstplan verwendet die vom Team vorgegebene Sechs-Wochen-Matrix unverändert. Die sechs Mitarbeiterplätze durchlaufen pro vollständigem Zyklus jeweils genau einmal die sechs Blockarten.

| Mitarbeiterplatz | Konto |
|---|---|
| A | TeamA |
| B | TeamB |
| C | TeamC |
| D | TeamD |
| E | TeamF |
| F | teamG |

Teamleitungen gehören nicht zu den sechs festen Rotationsplätzen. Sie können weiterhin manuell Dienste übernehmen.

## Rotationsmatrix

| Mitarbeiter | Woche 1 | Woche 2 | Woche 3 | Woche 4 | Woche 5 | Woche 6 |
|---|---|---|---|---|---|---|
| A | N2 | FE | N1 | FW | SW | SE |
| B | FE | N1 | FW | SW | SE | N2 |
| C | N1 | FW | SW | SE | N2 | FE |
| D | FW | SW | SE | N2 | FE | N1 |
| E | SW | SE | N2 | FE | N1 | FW |
| F | SE | N2 | FE | N1 | FW | SW |

## Blockdefinitionen

| Kürzel | Bedeutung | Erzeugte Dienste |
|---|---|---|
| FW | Frühdienst Montag–Freitag | täglich 06:00–14:00 |
| SW | Spätdienst Montag–Freitag | täglich 14:00–22:00 |
| FE | Frühdienst Samstag–Sonntag | täglich 06:00–14:00 |
| SE | Spätdienst Samstag–Sonntag | täglich 14:00–22:00 |
| N1 | Nachtdienst Montag–Donnerstag | jeweils 22:00–06:00 am Folgetag |
| N2 | Nachtdienst Freitag–Sonntag | jeweils 22:00–06:00 am Folgetag |

N1 und N2 sind Nachtdienste von 22:00 bis 06:00. Für die Monatsstunden und die Wochenprüfung wird die Dienstzeit mit dem in der Verwaltung festgelegten teamweiten Anrechnungsanteil berücksichtigt. Die Standardeinstellung beträgt **12,5 % (1/8)**. Die volle Zeit bleibt für die Besetzungsprüfung maßgeblich.

## Kalenderbeginn und Zyklus

- Der Rotationszyklus ist an ISO-Kalenderwochen ausgerichtet (Montag bis Sonntag).
- Rotationswoche 1 beginnt am Montag, 28.12.2026.
- Für das Kalenderjahr 2027 werden aus dieser ersten Woche nur Freitag, 01.01., bis Sonntag, 03.01., erzeugt.
- Ab Montag, 04.01.2027, wird die zweite Tabellenzeile als vollständige Kalenderwoche umgesetzt.
- Danach wiederholt sich die Sechs-Wochen-Matrix ohne Verschiebung bis zum 31.12.2027.
- Es werden nur Dienste mit Datum im Kalenderjahr 2027 angelegt. Der Dezember 2026 bleibt unberührt.

## Technische Umsetzung

Die Erzeugung erfolgt serverseitig in einer MySQL-Transaktion. Alle Dienste werden echten Benutzerkonten zugeordnet (employee_user_id). Die Teamleitung wird als Ersteller protokolliert. Ein Audit-Ereignis dokumentiert die Erzeugung.

Die Erzeugung wird abgebrochen, wenn im Team bereits Dienste im Kalenderjahr 2027 vorhanden sind. Vor einer erneuten Erzeugung müssen diese Dienste daher bewusst entfernt werden. Benutzerkonten, Teammitgliedschaften und Kalenderfarben bleiben davon unberührt.

## Abgrenzung zum Poolmodell

Dieser Rotationsplan beschreibt ausschließlich das feste Rotationsmodell für 2027. Teams, die das Poolmodell wählen, verwenden stattdessen den Jahres-Poolplan aus **Verwaltung → Dienstplan – Vorlagen**. Dort werden offene Früh-, Spät- und Nachtdienste für das gewählte Kalenderjahr erzeugt; Mitarbeiter können diese selbst übernehmen. Die Poolplanung verändert die hier dokumentierte Rotationsmatrix nicht.

## Für eine spätere Ausbaustufe vorgemerkt

Eine zusätzliche Kontrollausgabe soll später vor der Erzeugung bzw. Veröffentlichung die Rotation auswerten. Vorgesehen sind insbesondere Blockvollständigkeit, Wochenendverteilung, Ruhezeiten zwischen den Blöcken und die Zuordnung aller sechs Mitarbeiter. Diese Kontrollen sind in der aktuellen Umsetzung ausdrücklich noch nicht enthalten.


## Plattform- und Hostingentscheidung

Die Browseranwendung bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen und greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu. Für Windows wird keine EXE und keine installierbare Desktop-Anwendung entwickelt; Windows-Nutzer verwenden den Browser. Fachlogik und Berechtigungen werden ausschließlich zentral im PHP-Backend durchgesetzt.

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist kein Projektziel. Das entbindet nicht von HTTPS, sicherer Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.
