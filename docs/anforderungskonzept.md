# Anforderungskonzept – Dienstplanung

**Status:** Fachlicher Anforderungskatalog mit Umsetzungsabgleich  
**Stand:** 07.12.2026  
**Ziel:** Gemeinsame Grundlage für Fachkonzept, Architektur und weitere Entwicklung

## 1. Ziel und Gegenstand

Entwickelt wird eine Webanwendung zur Planung, Veröffentlichung und Verwaltung des Dienstplans eines Teams. Die Webanwendung wird zuerst entwickelt. Eine spätere Smartphone-App für Android und iOS soll dieselbe API und Datenbasis verwenden.

Dieses Dokument unterscheidet zwischen fachlichen Zielanforderungen und dem aktuell tatsächlich implementierten Stand. Eine beschriebene Zielanforderung ist nicht automatisch bereits umgesetzt.

## 2. Grundlegende Rahmenbedingungen

- Dienstbetrieb an sieben Wochentagen einschließlich Wochenenden und Feiertagen.
- Abdeckung von 24 Stunden täglich.
- Mindestbesetzung von mindestens einer Person.
- Flexible Einteilung weiterer Mitarbeiter.
- Unterschiedliche vertragliche Arbeitszeitumfänge.
- Vorausplanung mehrerer Monate.
- Schichtvorlagen mit individuell änderbaren Zeiten.

**Aktuell umgesetzt:** Monatskalender, zentrale Speicherung von Diensten, Nachtdienste über Mitternacht und minutengenaue Besetzungsprüfung. Eine vollständige arbeitszeitrechtliche Prüfung, Feiertagslogik und verbindliche Veröffentlichung sind noch nicht abgeschlossen.

## 3. Benutzerrollen und Berechtigungen

### 3.1 Mitarbeiter

Zielanforderungen:
- veröffentlichte Dienstpläne einsehen;
- eigene Dienste und Monatsübersichten einsehen;
- Frei-Anträge stellen;
- Schichttausche vorschlagen und bestätigen;
- Status eigener Anträge und Tausche verfolgen.

**Aktuell umgesetzt:** Anmeldung, Kontoeinstellungen, persönlicher Kalender, Übernahme offener Dienste im Poolmodell, Frei-Anträge und Diensttausch. Urlaub, Fortbildung, Blocktage und allgemeine Änderungsanträge sind noch nicht umgesetzt.

### 3.2 Teamleitung

Mehrere Personen können die Rolle `team_lead` besitzen. Jede Teamleitung nutzt ein eigenes Konto.

**Aktuell umgesetzt:** Teams anlegen und teambezogen verwalten, Dienstplanmodell festlegen, Teammitglieder verwalten, Dienste eintragen/löschen, Kalenderfarben pflegen, Monatsstatus setzen, Vertragssollstunden pflegen, Frei-Anträge entscheiden, beidseitig bestätigte Tausche umsetzen sowie Rotations- und Pooljahrespläne erzeugen.

### 3.3 Technische Administration

Es gibt derzeit keine separate globale Superadmin-Rolle in der Anwendung. Die technische Administration von Webspace und Datenbank ist von den Teamrollen getrennt.

## 4. Schichtmodelle und Dienstplanung

Schichtvorlagen enthalten Kürzel, Bezeichnung, Beginn und Ende. Die Uhrzeiten eines konkreten Dienstes können nach Auswahl einer Vorlage angepasst werden.

**Aktuell umgesetzt:** Es gibt ein festes Rotationsmodell für 2027 sowie ein Poolmodell. Im Rotationsmodell umfassen FD, SD und ND jeweils Montag bis Donnerstag (vier Tage); FD-WE, SD-WE und ND-WE umfassen Freitag bis Sonntag (drei Tage). Der ND-WE besteht aus drei aufeinanderfolgenden Nächten und endet am Montag um 06:00 Uhr. Wochenendblöcke werden nicht geteilt. Die sechs Rotationsplätze durchlaufen eine feste Sechs-Wochen-Matrix. Im Poolmodell werden offene Früh-, Spät- und Nachtdienste für ein ganzes Kalenderjahr erzeugt. Mitarbeiter können offene Dienste selbst übernehmen; die Teamleitung kann Dienste zuweisen oder Übernahmen wieder aufheben. Dienstart-Vorlagen werden weiterhin im Browser-Speicher gehalten und sind nicht zentral synchronisiert. Dienstzeiten und Poolstatus werden zentral in MySQL gespeichert. Details der Matrix und des Jahresbeginns stehen in ROTATIONSPLAN-2027.md; die Optimierungsregeln in jahresplanung-berechnungslogik.md.

Dienste über Mitternacht werden im Kalender auf Start- und Folgetag dargestellt. Die Stundenberechnung berücksichtigt Monatsgrenzen.

## 5. Besetzung und Arbeitszeit

Die Mindestbesetzung beträgt mindestens eine Person. Die Anwendung zeigt fehlende Zeiträume in einer kalenderbasierten Besetzungsprüfung.

**Aktuell umgesetzt:** Minutengenaue Lückenprüfung und Kalenderdarstellung der offenen Zeiträume. Die Prüfung ersetzt keine arbeitszeitrechtliche Bewertung und berücksichtigt nicht alle gesetzlichen, tariflichen, Pausen-, Ruhezeit- und Feiertagsregeln.

**Aktuell umgesetzt:** Ein Jahresmonitoring lädt die zwölf Monatspläne und stellt vier grafische Balkenübersichten (Dienste gesamt, Nachtdienste, vollständig freie Wochenenden und Verteilung der Dienststunden pro Woche) sowie drei Detailtabellen für jedes Quartal und die Jahressumme dar: Dienstbelastung nach Früh/Spät/Nacht/sonstige, Wochenendbelastung nach Dienstart einschließlich vollständig und teilweise freier Wochenenden sowie das Planungs-Stundenkonto (Soll, angerechnete Iststunden, Differenz).

Die Dienstbelastung zählt jeden Diensttag genau einmal. Im aktuellen Rotationsmodell umfassen Werktagsblöcke Montag bis Donnerstag und Wochenendblöcke Freitag bis Sonntag. Ein Wochenende ist vollständig frei, wenn an keinem dieser drei Tage ein Dienstblock zugeordnet ist. Ältere, vor der Umstellung gespeicherte Freitagnächte können in historischen Plänen weiterhin als ND erscheinen; neue Rotationspläne verwenden dafür ND-WE.

Vertragliche Sollstunden werden zentral in MySQL je Teammitglied mit Gültig-ab-Monat-Historie gespeichert. Wochenstunden werden als Hundertstelstunden gespeichert; die Monatsberechnung verwendet Wochenstunden × 52 ÷ 12 ohne vorzeitige Rundung. Alternativ kann ein festes Monatssoll hinterlegt werden. Nur das Planungs-Stundenkonto berücksichtigt die konfigurierte Nachtdienst-Anrechnung (standardmäßig 12,5 %); Dienstanzahl und Belastungsbewertung bleiben davon unberührt. Die Auswertung ist kein integriertes Arbeitszeitkonto und keine verbindliche Arbeitszeitabrechnung; tatsächliche Einsätze während Nachtbereitschaften werden nicht erfasst.

## 6. Monatsstatus und Veröffentlichung

Der Monatsstatus wird je Team und Kalendermonat getrennt geführt:
- Entwurf;
- Bearbeitung;
- Fertig.

**Aktuell umgesetzt:** Speicherung des Monatsstatus in MySQL und Änderung durch die Teamleitung. Genehmigte Frei-Anträge und umgesetzte Tausche setzen betroffene Monate automatisch auf Bearbeitung.

Der Status ist eine organisatorische Kennzeichnung. Eine vollständige Veröffentlichungshistorie, elektronische Freigabe oder rechtlich verbindliche Zustellung ist damit nicht verbunden.

## 7. Frei-Anträge

**Aktuell umgesetzt:** Mitarbeiter beantragen Frei für einen eigenen Dienst. Der Dienst bleibt bis zur Entscheidung bestehen. Die Teamleitung genehmigt oder lehnt ab. Bei Genehmigung wird der Dienst entfernt und der Monat auf Bearbeitung gesetzt; bei Ablehnung bleibt der Dienst bestehen. Abgelehnte Anträge bleiben für den Mitarbeiter sichtbar und können erneut beantragt werden, ohne die Historie zu löschen.

## 8. Schichttausch

Der fachlich vereinbarte Ablauf lautet:
1. Mitarbeiter A bietet einen eigenen Dienst gegen einen konkreten Dienst von Mitarbeiter B an.
2. B nimmt an oder lehnt ab.
3. Bei Ablehnung bleibt die Historie erhalten.
4. Bei Annahme erhält die Teamleitung einen Hinweis.
5. Die Teamleitung übernimmt den bestätigten Tausch administrativ in den Dienstplan.

**Aktuell umgesetzt:** Dieser Ablauf ist einschließlich erneuter Konfliktprüfung und transaktionaler Umsetzung serverseitig implementiert. Die Teamleitung genehmigt den Tausch nicht, sondern führt die Vereinbarung beider Mitarbeiter aus.

## 9. Abwesenheiten und Blocktage

Mehrtägige Abwesenheiten können durch die Teamleitung erfasst werden. Die Jahresplanung berücksichtigt feste und – je nach Vorschauoption – vorläufige Abwesenheiten. Mitarbeiterseitige Abwesenheitsanträge und persönliche Blocktage sind nicht umgesetzt.

Blocktage sollen nicht mit genehmigtem Urlaub gleichgesetzt werden. Anzahl, Vorlaufzeit und Änderungsregeln müssen fachlich noch festgelegt werden.

## 10. Benachrichtigungen

**Aktuell umgesetzt:** Tausch- und Antragsinformationen werden in der Anwendung angezeigt. Tauschübersichten aktualisieren sich bei geöffneter Anwendung ungefähr alle 30 Sekunden.

Nicht umgesetzt sind automatische E-Mail- und Push-Benachrichtigungen sowie ein unabhängiger Benachrichtigungskanal für administrative Zugriffe.

## 11. Audit und Nachvollziehbarkeit

Die Anwendung speichert Audit-Ereignisse zu wesentlichen Aktionen, darunter Dienste, Mitarbeiterverwaltung, Frei-Anträge, Tauschvorgänge und Rotation. Identitäts-Schnappschüsse ermöglichen eine Zuordnung auch nach Kontolöschung.

**Einschränkung:** Die Audit-Tabelle ist nicht manipulationsgeschützt und nicht unabhängig gesichert. Sie ist derzeit kein revisionssicherer Nachweis.

## 12. Sicherheit und Datenschutz

Verbindliches Betriebsmodell: Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter behandelt. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist ausdrücklich kein Projektziel.

HTTPS, Argon2id-Passwort-Hashing, serverseitige Sitzungen, CSRF-Schutz und Login-Rate-Limiting sind im Entwicklungsstand vorhanden. Gezielte Rollen- und Objektberechtigungstests für Services und HTTP-API sowie MySQL- und Parallelzugriffstests sind vorhanden. Eine vollständige Prüfung sämtlicher API-Routen und Grenzfälle, unabhängige Audit-Sicherung, sichere Wiederherstellung und unabhängiger Sicherheitsreview sind noch offen.

Dienstplandaten werden serverseitig verarbeitet und in MySQL gespeichert. Erforderlich bleiben angemessener Schutz der gespeicherten Daten und Backups, restriktive Berechtigungen, Protokollierung, Aufbewahrungs- und Löschregeln. Bis zur Produktivfreigabe ausschließlich synthetische Testdaten verwenden.

## 13. Plattform und technische Leitlinien

- Zuerst responsive Webanwendung.
- PHP-Backend und MySQL auf dem Manitu-Hosting.
- JavaScript-Frontend ohne Node.js-Laufzeit auf dem Webserver.
- Native Android- und iOS-Apps verwenden dieselbe zentrale API; Windows nutzt den Browser. Keine Windows-EXE oder Desktopinstallation.
- Serverseitige Berechtigungsprüfung ist verpflichtend.
- Keine selbst entwickelten kryptografischen Verfahren.
- Automatisierte Tests und nachvollziehbare Änderungen.

## 14. Noch offene fachliche und technische Entscheidungen

1. Regeln für Pausen, Ruhezeiten, maximale Arbeitszeiten und Feiertage.
2. Verbindliche Monatsstundenberechnung bei Teilzeit, Eintritt/Austritt und Abwesenheiten.
3. Anzahl und Vorlaufzeit persönlicher Blocktage.
4. Genehmigungs- und Abbildungsregeln für Urlaub und Fortbildung.
5. Vollständige Veröffentlichung und Benachrichtigung.
6. Externes Arbeitszeitkonto und Erfassung tatsächlicher Nachtbereitschaftseinsätze.
7. Backup-, Wiederherstellungs- und Speicherschutzkonzept.
8. Unabhängige Audit-Sicherung und Benachrichtigung.
9. Aufbewahrungsfristen und Löschung.
10. Native Android- und iOS-Apps als Clients derselben PHP-API; Windows-Zugang ausschließlich über den Browser.

---

**Leitprinzip:** Die fachlichen Regeln und Berechtigungen müssen zentral und nachvollziehbar umgesetzt werden. Die Weboberfläche und spätere Apps sind unterschiedliche Zugänge zu derselben Anwendung. Der aktuelle Entwicklungsstand ist keine Produktivfreigabe.


## Plattform- und Hostingentscheidung

Die Browseranwendung bleibt der vollständige, installationsfreie Zugang. Native Apps für Android und iOS sind als spätere Clients vorgesehen und greifen auf dieselbe PHP-API und dieselbe MySQL-Datenbank zu. Für Windows wird keine EXE und keine installierbare Desktop-Anwendung entwickelt; Windows-Nutzer verwenden den Browser. Fachlogik und Berechtigungen werden ausschließlich zentral im PHP-Backend durchgesetzt.

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind AVV nach Art. 28 DSGVO, TOM, Hostingbedingungen sowie Speicher- und Backup-Regelungen zu prüfen. Eine Ende-zu-Ende-Verschlüsselung mit dem Ziel, den Hoster technisch vom Klartext auszuschließen, ist kein Projektziel. Das entbindet nicht von HTTPS, sicherer Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.
