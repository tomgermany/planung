# DSGVO-Vorprüfung: tomgermany/planung (Branch `mobile`)

Technische Vorprüfung, Stand 13. Dezember 2026. Statische Durchsicht des Branchs `mobile` samt vollständiger Git-Historie (1.327 Commits). Keine Rechtsberatung.

## Zusammenfassung

Das Projekt ist für einen Prototyp ungewöhnlich sauber, und die Dokumentation benennt viele offene Punkte selbst. Die größten Lücken liegen bei Löschung und Aufbewahrung, bei der Nutzung von ntfy und bei den fehlenden Betroffenenrechten im Produkt.

## Was gut gelöst ist

- **Keine Secrets im Repo oder in der Historie.** Gefunden wurden nur Platzhalter und Testadressen (`example.test`, `.invalid`). `config.local.php` ist per `.gitignore` ausgeschlossen, und die `.htaccess` sperrt `src/`, `database/`, `.git` und Dumps.
- **Keine Tracker, CDNs oder Google Fonts.** Der einzige externe Dienst ist ntfy.
- **Passwort-Hashing und Sessions:** Argon2id, Session-Cookie mit `HttpOnly`, `Secure` und `SameSite=Strict`, Session-ID-Regeneration, CSRF-Schutz, restriktive CSP und `Cache-Control: no-store`.
- **Rate-Limiter:** speichert IP und Konto nur gehasht und löscht Einträge nach einem Tag. Das ist vorbildlich bei der Datenminimierung.
- **ntfy-Texte sind sparsam** (nur Vorname, Datum, Status), und der Nachrichtentext wird nach erfolgreichem Versand auf `NULL` gesetzt.
- **Service Worker** cacht keine API-Antworten.
- **Mitarbeiter löschen** entfernt Dienste, Mitgliedschaften und das Konto.

## Befunde

### Hoch

1. **Audit-Log ohne Löschkonzept.** `audit_events` speichert Name und E-Mail von Akteur und Betroffenem als Schnappschuss. Beim Löschen eines Mitarbeiters bleiben diese Einträge bewusst erhalten (`TeamService.php`, Kommentar vor `deleteMember`). Eine Aufbewahrungsfrist gibt es nicht. Das kollidiert mit Art. 17 und Art. 5 Abs. 1 lit. e DSGVO.
   - *Empfehlung:* beim Löschen pseudonymisieren, also Name und E-Mail auf `NULL` setzen und nur die ID behalten. Zusätzlich eine feste Frist mit Cron-Bereinigung einführen.
2. **ntfy läuft standardmäßig über den öffentlichen Dienst `ntfy.sh`.** Vornamen, Daten und Entscheidungen („Frei … genehmigt“) gehen an einen Drittanbieter. Je nach Client laufen Pushes zusätzlich über Google- oder Apple-Infrastruktur. Das Topic ist nur durch Geheimhaltung geschützt, und alle Abonnenten eines Team-Topics sehen alle Namen.
   - *Empfehlung:* ntfy selbst hosten, oder die Texte ohne Namen formulieren („Dein Antrag wurde bearbeitet“) und Tokens und Topics konsequent nutzen. Bei einem externen Dienst sind Art. 28 bzw. Art. 44 ff. DSGVO zu prüfen.

### Mittel

3. **Keine Löschfristen außer beim Rate-Limiter.** Dienste, Abwesenheiten, Frei-Anträge, Tauschangebote und ntfy-Statuszeilen bleiben unbegrenzt liegen (Art. 5 Abs. 1 lit. e, Art. 25 DSGVO).
4. **Redundante Namenskopien.** `free_requests` und `shift_swap_offers` speichern Name und E-Mail zusätzlich. Es konnte nicht nachgewiesen werden, dass `deleteMember` und eine Namensänderung diese Kopien mit erfassen. Das sollte per Test geprüft werden, sonst bleiben Reste stehen oder werden nicht berichtigt.
5. **Freitextfelder bei Abwesenheiten** (`internal_note` mit 500 Zeichen und `absence_type` mit 120 Zeichen). Dort können Gesundheitsdaten (Art. 9 DSGVO) landen, und „Elternzeit“ verrät den Familienstatus. Nicht geprüft wurde, wer diese Notizen sieht.
   - *Empfehlung:* Sichtbarkeit auf die Teamleitung beschränken und im UI warnen („keine Gesundheitsangaben“). Alternativ den Freitext ganz entfernen.
6. **Betroffenenrechte und Informationspflichten fehlen im Produkt.** Es gibt keinen Datenexport für Art. 15/20 außer dem iCal der eigenen Dienste, keine Datenschutzhinweise nach Art. 13 in der Oberfläche und keinen sicheren Passwort-Reset (laut README bekannt).
7. **Organisatorisches für Beschäftigtendaten:** Rechtsgrundlage (§ 26 BDSG), AVV mit dem Hoster (Manitu), Verarbeitungsverzeichnis, ggf. Beteiligung des Betriebsrats (§ 87 BetrVG) und die Frage, ob das „Jahresmonitoring“ eine DSFA auslöst. Die Doku nennt diese Punkte, erledigt sind sie nicht.

### Niedrig

8. **`error_log` mit Exception-Texten** kann personenbezogene Werte enthalten, etwa bei DB-Fehlern. Die Server-Logs des Hosters sind in die AVV aufzunehmen.
9. **Backups:** Es gibt kein Konzept, und die Doku sagt das selbst. Backups müssen verschlüsselt sein und in die Löschfristen einbezogen werden.
10. **Mobile-App:** Aktuell gibt es nur Cookie-Sessions. Bei der geplanten Geräte-Authentifizierung gehören Tokens in Keychain bzw. Keystore und nicht in `localStorage`.

## Empfohlene nächste Schritte

1. Audit-Log pseudonymisieren und Aufbewahrungsfrist festlegen (Befund 1 und 3).
2. ntfy selbst hosten oder Texte anonymisieren (Befund 2).
3. Löschlauf per Test auf alle Tabellen mit Namenskopien ausdehnen (Befund 4).
4. Freitext bei Abwesenheiten entschärfen (Befund 5).
5. Datenschutzhinweise, Datenexport und Passwort-Reset ergänzen (Befund 6).
6. Organisatorische Punkte mit Datenschutzbeauftragtem klären: AVV, Verarbeitungsverzeichnis, Rechtsgrundlage, Betriebsrat, DSFA-Prüfung (Befund 7).

## Grenzen dieser Prüfung

- Es war eine statische Durchsicht. Die über 1.200 Zeilen von `public/api/index.php` wurden nur gezielt gelesen, die Berechtigungen also nicht vollständig durchgeprüft.
- `npm audit` für `mobile/package.json` und die Lizenzen der Abhängigkeiten wurden nicht geprüft.
- Dies ist keine Rechtsberatung. Rechtsgrundlagen, AVV und DSFA sollte ein Datenschutzbeauftragter oder Anwalt bewerten.

## Sicherheitsprüfung der PHP-Anwendung

Es gibt keine kritischen oder hohen Schwachstellen; offen sind Härtungspunkte bei Sitzungen, Fehlerbehandlung und PHP-Version. Geprüft wurde die PHP-Anwendung ohne `mobile/`, statisch, Stand 13. Dezember 2026.

### Was gut gelöst ist

- **SQL-Injection:** Alle Queries sind Prepared Statements mit nativen Prepares (`EMULATE_PREPARES=false`). Die wenigen Verkettungen sind feste Lock-Klauseln.
- **CSRF:** Alle 33 POST-Routen prüfen das Token per `hash_equals`. Es gibt keine PUT- oder DELETE-Routen, die das umgehen könnten.
- **Autorisierung:** Jede Route prüft die Rolle im jeweiligen Team (Rolle, aktive Mitgliedschaft, aktives Konto und aktives Team). Objekt-IDs werden in den geprüften Services immer mit `team_id` abgefragt; einen IDOR habe ich nicht gefunden.
- **Login und Sitzungen:** Dummy-Hash gegen Timing-Enumeration, generische Fehlermeldungen, Session-ID-Regeneration, 30 Minuten Inaktivität und 12 Stunden absolut. Der Aktiv-Status wird bei jeder Anfrage geprüft.
- **XSS:** Dynamische Inhalte laufen über `escapeHtml`; die CSP erlaubt nur `script-src 'self'`, und es gibt weder `eval` noch Inline-Skripte.
- **Transport:** HTTPS-Weiterleitung und HSTS (ein Jahr) stehen in `public/.htaccess`, dazu `nosniff`, `X-Frame-Options` und `Referrer-Policy`.
- **Weiteres:** Setup-Seite mit CSRF, Lock und Einmal-Sperre; Config außerhalb des Webroots; Request-Body auf 1 MB begrenzt; Fehler werden im Client maskiert; serverseitig keine Composer-Abhängigkeiten.

### Befunde: mittel

- **S1 · PHP 8.2 läuft aus.** Die README nennt 8.2 als Mindestversion. Der Security-Support endet laut [php.net](https://www.php.net/supported-versions.php) am 31. Dezember 2026. *Empfehlung:* PHP 8.3 oder 8.4 beim Hoster einstellen und die Mindestversion anheben.
- **S2 · Sitzungen werden nicht widerrufen.** Bei Passwortwechsel regeneriert nur die aktuelle Sitzung; ein Reset durch die Teamleitung beendet laufende Sitzungen des Betroffenen nicht. Ein gestohlenes Cookie bleibt bis zu 30 Minuten Inaktivität bzw. 12 Stunden gültig. *Empfehlung:* eine `session_version` am Konto, die bei jeder Anfrage verglichen wird.
- **S3 · Datenbankfehler können zum Client durchsickern.** Der Handler fängt `RuntimeException` in 31 Blöcken und gibt `getMessage()` mit Status 422 zurück. `PDOException` ist eine Unterklasse von `RuntimeException`, ein DB-Fehler könnte also Tabellen-, Spaltennamen oder SQL-Fragmente ausgeben. Nicht ausgeführt, aber aus dem Code eindeutig. *Empfehlung:* eine eigene Exception-Klasse für Fachmeldungen und `PDOException` immer als generischen 500 behandeln.
- **S4 · Login-Drosselung nur pro IP.** Limits: 10 Versuche je Konto und IP sowie 30 je IP in 15 Minuten. Ein Angriff über viele IPs gegen ein Konto wird nicht gebremst; Argon2id und 14 Zeichen Mindestlänge dämpfen das, eine Prüfung auf häufige oder geleakte Passwörter fehlt. *Empfehlung:* zusätzlich ein Konto-Limit mit wachsender Verzögerung statt Sperre und eine Liste häufiger Passwörter.

### Befunde: niedrig

- **S5 · Autorisierung ist 46-mal von Hand geschrieben.** Heute konsistent; eine vergessene Zeile in einer neuen Route öffnet sie aber für alle Angemeldeten. *Empfehlung:* eine Routentabelle mit Pflichtrolle und Default-Deny.
- **S6 · Session-Cookie:** `Secure` wird nur gesetzt, wenn `$_SERVER['HTTPS']` gesetzt ist; hinter einem Proxy kann es fehlen. `session.save_path` ist nicht gesetzt; auf Shared Hosting sollte es ein privates Verzeichnis sein.
- **S7 · Kleiner XSS-Rest:** `type.start` und `type.end` stehen ohne `escapeHtml` im `innerHTML` (`app.js`, Zeilen 355 und 380). Quelle ist `localStorage`, also nur Self-XSS und durch die CSP abgefedert, aber leicht zu beheben.
- **S8 · HTTPS-Redirect** in `public/.htaccess` nutzt `%{HTTP_HOST}`; ein manipulierter Host-Header kann auf fremde Domains umleiten. Besser ist die feste Domain.
- **S9 · Temporäre Passwörter** wählt die Teamleitung selbst, und sie laufen durch die API. Besser: serverseitig generieren und einmalig anzeigen.
- **S10 · `team/create`** ist für jede Teamleitung ohne Limit möglich (Ressourcenmissbrauch).
- **S11 · Setup-Seite:** Keine Drosselung bei falschem Schlüssel (bei mindestens 64 Zeichen praktisch unkritisch). Nach `reset-all.sql` ist sie wieder offen, solange `installer_key` in der Config steht; der Schlüssel gehört nach der Einrichtung entfernt.

### Grenzen der Sicherheitsprüfung

- Statisches Review, kein Penetrationstest; Tests wurden nicht ausgeführt (keine PHP-CLI in der Prüfumgebung).
- Services nur stichprobenartig geprüft (Schichten, Abwesenheiten, Tausch, Pool, Frei-Anträge); `YearPlanningService` mit rund 2.500 Zeilen nur überflogen.
- Serverkonfiguration beim Hoster und die `mobile/`-App sind nicht Teil der Prüfung.
