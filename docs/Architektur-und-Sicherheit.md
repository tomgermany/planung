# Architektur und Sicherheitsanforderungen – Dienstplanung

**Geltungsbereich:** Webanwendung und native Clients mit PHP-Backend und MySQL/MariaDB bzw. SQLite
**Stand:** 20.12.2026
**Freigabestatus:** Entwicklungsstand, **keine Produktivfreigabe**. Vorhandene Schutzmaßnahmen und CI-Prüfungen sind keine vollständige Sicherheitsabnahme.

Dieses Dokument beschreibt Architekturentscheidungen, fachliche Anforderungen, Planungslogik sowie die verbindlichen Sicherheits- und Datenschutzanforderungen einschließlich der nativen App-Anmeldung. Bedienung steht im [Handbuch](Handbuch.md), Installation und Betrieb in [betrieb.md](betrieb.md), der Android-/iOS-Build in [mobile/README.md](../mobile/README.md).

**Inhalt:** 1 [Leitprinzipien](#1-leitprinzipien-und-vertrauensmodell) · 2 [Architektur](#2-architektur) · 3 [Anforderungen und Stand](#3-fachliche-anforderungen-und-umsetzungsstand) · 4 [Planungsmodelle](#4-planungsmodelle-und-berechnungslogik) · 5 [ntfy](#5-benachrichtigungen-ntfy) · 6 [Sicherheit](#6-sicherheitsanforderungen) · 7 [Freigabekriterien](#7-freigabekriterien-und-offene-punkte) · 8 [Referenzen](#8-referenzen)

---

## 1. Leitprinzipien und Vertrauensmodell

- **Eine** zentrale Geschäftslogik und **eine** Datenhaltung: Browser und native App nutzen dieselbe PHP-API, dieselben Konten, Rollen und Berechtigungen.
- **Serverseitige Berechtigungsprüfung ist verpflichtend.** Oberfläche und Apps sind keine Sicherheitsgrenze.
- Der Browser ist der vollständige, installationsfreie Zugang. Die Android-App ist ein zusätzlicher Client; die iOS-Plattform ist vorbereitet, aber noch nicht abgenommen. Ein Windows-Desktopprogramm ist nicht vorgesehen.
- Keine selbst entwickelten kryptografischen Verfahren. Fachliche Regeln sind zentral, nachvollziehbar und testbar.

**Vertrauensmodell.** Der Hosting-Anbieter ist vertraglich gebundener, vertrauenswürdiger Auftragsverarbeiter und Teil der Vertrauenskette. Vor Produktivbetrieb sind AVV (Art. 28 DSGVO), TOM, Hostingbedingungen, Unterauftragnehmer, Speicherorte sowie Backup- und Löschregeln zu prüfen; eine AVV oder ein deutscher Serverstandort beweist allein keine DSGVO-Konformität. **Nicht Projektziel** ist eine Ende-zu-Ende-Verschlüsselung gegen den Hoster: Die Anwendung verarbeitet fachliche Daten serverseitig, damit Berechtigungen, Planregeln und Validierung zentral wirken. Das entbindet nicht von HTTPS, geschützter Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.

---

## 2. Architektur

### 2.1 Schichten und Clients

| Ebene | Technologie |
|---|---|
| Browser-Oberfläche | HTML5, CSS, JavaScript als native ES-Module (kein Node.js auf dem Server) |
| Native App | Capacitor-Client in `mobile/` (Android implementiert, iOS vorbereitet) |
| API | PHP 8.2+, REST/JSON über HTTPS unter `/api/v1/` |
| Datenbank | MySQL 8 / MariaDB (Ziel Manitu) oder SQLite, PDO mit Prepared Statements; je ein eigenes vollständiges Schema |
| Passwortschutz | `password_hash()` mit Argon2id |

### 2.2 Projektstruktur

```text
planung/
├── public/        # einziges Webroot: index.php, verwaltung.php, jahresplanung.php,
│                  #   monitoring.php, setup.php, api/index.php, assets/{css,js}
├── src/           # Config/, Http/, Security/ (Csrf, Session, LoginRateLimiter), Services/
├── database/      # mysql-mariadb/, sqlite/ (Schema, Reset-Skripte), sqlserver/ (nur Hinweis)
├── mobile/        # Capacitor-App
├── bin/create-first-team.php
├── tests/  docs/  .github/workflows/tests.yml
```

Nur `public/` wird ausgeliefert; Konfiguration, Quellcode, SQL, Skripte und Dokumentation bleiben außerhalb (Ausweichlösung: `.htaccess`).

### 2.3 Persistenz

| Tabelle(n) | Inhalt |
|---|---|
| `teams`, `team_settings` | Teams, Dienstplanmodell (`pending`/`rotation`/`pool`), Nachtanrechnung |
| `users`, `team_memberships`, `user_roles` | globale Konten, teambezogene Mitgliedschaft und Rollen (`employee`, `team_lead`) |
| `shifts` | Dienste; offene Pooldienste sind Einträge ohne Mitarbeiter |
| `monthly_plan_statuses` | Monatsstatus je Team, Zeitpunkt der ersten Veröffentlichung (`published_at`) |
| `plan_backups` | unveränderliche, versionierte Sicherungen fertiger Monatspläne mit SHA-256-Prüfsumme |
| `free_requests`, `shift_swap_offers` | Frei-Anträge, Tauschangebote |
| `team_absences` | mehrtägige Abwesenheiten (Urlaub/Fortbildung/Freizeit/Sonstiges; fest/vorläufig; interne Notiz) |
| `employee_contract_hours` | Wochenstunden als Hundertstelstunden (20,00 h = 2000), Gültig-ab-Monat, optional festes Monatssoll |
| `rotation_slots`, `year_plan_runs` | sechs Rotationsplätze je Team; Protokoll übernommener Jahrespläne |
| `ntfy_notifications` | Versandwarteschlange |
| `audit_events` | Audit-Ereignisse mit Identitäts-Schnappschüssen |
| `login_rate_limits` | pseudonymisierte Zähler (nur SHA-256-Hashes) |
| `mobile_devices`, `mobile_refresh_tokens`, `mobile_access_tokens`, `mobile_device_team_restrictions`, `app_maintenance_state` | native Geräte-/Tokenverwaltung (Abschnitt 6.4) |

Frei-Anträge und Tausche bleiben ausschließlich in `free_requests` und `shift_swap_offers` maßgeblich. Die Ansichten für Dienstplanänderungen (Web und App) leiten sich aus `shift.created`/`shift.deleted` in `audit_events` ab, gefiltert nach `monthly_plan_statuses.published_at`, und zeigen nur Monate im Status `fertig` oder `bearbeitung`; eine genehmigte Frei-Anfrage erscheint als Dienstlöschung, ein umgesetzter Tausch als Löschung und Neuanlage. Eine eigene Änderungstabelle existiert nicht. Browserlokal (nicht synchronisiert) sind nur Dienstart-Vorlagen. Wochenstunden werden erst bei der Berechnung mit 52/12 in Monatswerte umgerechnet, ohne vorzeitige Rundung.

### 2.4 API- und Berechtigungsregeln

- Basis `/api/v1/`, JSON in UTF-8. Browser-Schreibzugriffe brauchen den Header `X-CSRF-Token`.
- Pro Aufruf werden Identität, Sitzungs- bzw. Tokenstatus, Kontostatus, Teammitgliedschaft und Teamrolle serverseitig geprüft; Teamrollen gelten nur im jeweiligen Team, Objekt-IDs werden gegen Team und Eigentümer geprüft.
- Zusammengehörige Änderungen laufen in Transaktionen; kritische Teamänderungen sperren die Teamzeile (`SELECT … FOR UPDATE`).

| Bereich | Endpunkte (unter `/api/v1`) | Zugriff |
|---|---|---|
| Sitzung | `GET /auth/csrf`, `GET /auth/me`, `POST /auth/login`, `/auth/logout`, `/auth/update-profile`, `/auth/change-password` | Anmeldung, eigenes Konto |
| Mitglieder, Teams | `GET/POST /team/members`, `POST /team/members/manage`, `POST /team/create`, `GET/POST /team/schedule-model`, `GET/POST /team/settings` | Teamleitung |
| Sollstunden, Abwesenheiten | `GET/POST /team/contract-hours`; `GET /team/absences` (ohne Grund), `GET /team/absences/manage`, `POST /team/absences[/update\|/delete]` | Verwaltung durch Teamleitung |
| Dienste, Monatsstatus | `GET/POST /team/shifts`, `POST /team/shifts/delete`, `/shifts/import`, `/shifts/assign-legacy` (einmalige Altdatenfunktionen); `GET/POST /team/plan-status` | Teamleitung; Statuswechsel löst ntfy aus |
| Pool | `POST /team/pool-shifts[/claim\|/assign\|/release]`, `POST /team/pool/generate-year` | Übernahme: Mitarbeiter; sonst Teamleitung |
| Anträge, Tausch | `GET/POST /team/free-requests`, `/free-requests/decision`; `GET/POST /team/shift-swaps`, `/shift-swaps/respond`, `/shift-swaps/apply` | Mitarbeiter bzw. Teamleitung |
| Jahresplanung | `GET /team/year-planning/members`, `POST …/slots`, `…/preview`, `…/commit`, `GET …/operational-conflicts` | ausschließlich Teamleitung |
| Plansicherung | `GET/POST /team/plan-backups`, `POST /team/plan-backups/restore` (höchstens 12 Sicherungen je Aufruf) | ausschließlich Teamleitung |
| ntfy | `GET /team/ntfy-notifications`, `POST …/retry` | ausschließlich Teamleitung |
| Geräte (Browser) | `GET/DELETE /account/mobile-devices[/{id}]`; `GET /team/mobile-devices?team_id=…`, `POST /team/mobile-devices/manage` | eigenes Konto bzw. Teamleitung |
| Native App | `/mobile/auth/login`, `/auth/refresh`, `/auth/logout`, `GET /auth/me`, `GET /devices`, `DELETE /devices/{id}`, `/mobile/data/…` | Token-Flow (Abschnitt 6.4) |

Parameter der Jahresplanung: `model` (`rotation`, `block`, `pool`; Standard `block`), `year` (2027–2035), `include_provisional`, `rest_variant` (`current`, `hours_24_48`), optional `employee_ids`. `commit` verlangt dieselben Parameter plus die Prüfkennung `preview_hash`.

### 2.5 Services (`src/Services`)

| Service | Aufgabe |
|---|---|
| `AuthService`, `MobileAuthService`, `MobileDeviceManagementService` | Anmeldung, Konto; native Tokens und Geräte |
| `TeamService` | Rollen, Mitglieder, Passwort-Reset, Farben, Modellwahl und -sperre |
| `ShiftService`, `PoolService` | Dienste, Überschneidungsprüfung; offene Pooldienste, transaktionale Übernahme, Jahreserzeugung |
| `FreeRequestService`, `ShiftSwapService`, `ScheduleChangeService` | Anträge, Tausche (mit erneuter Konfliktprüfung), Dienstplanänderungen |
| `AbsenceService`, `ContractHoursService`, `MonthPlanService`, `PlanBackupService` | Abwesenheiten, Sollstunden, Monatsstatus, Plansicherung |
| `YearPlanningService`, `YearPlanningRules`, `BlockPlanningRules`, `BlockRosterGenerator` | Modelldispatch, Vorschau, Übernahme, Regeln und Suche |
| `NtfyNotificationService` | Versandwarteschlange, Versand, Wiederholung |

### 2.6 Frontend-Regeln

Native ES-Module; Berechnungen testbar und von der Darstellung getrennt (`domain.js`); Eingaben serverseitig validieren, Ausgaben maskieren; keine fremden Analyse- oder Werbeskripte ohne Prüfung. PHP- und JavaScript-Funktionen erhalten aussagekräftige deutsche Kommentare. Native Apps speichern Tokens nur im Schlüsselspeicher des Betriebssystems.

---

## 3. Fachliche Anforderungen und Umsetzungsstand

| Bereich | Stand |
|---|---|
| Betrieb rund um die Uhr, unterschiedliche Arbeitszeitumfänge | Monatskalender, Nachtdienste über Mitternacht, minutengenaue Besetzungsprüfung umgesetzt; Feiertagslogik und arbeitszeitrechtliche Prüfung offen |
| Rollen | Mitarbeiter und Teamleitung (mehrere möglich, je eigenes Konto), keine globale Admin-Rolle – umgesetzt |
| Mitarbeiter | Plan ansehen, Frei-Anträge, Tausch, Pooldienste übernehmen – umgesetzt; Urlaubs-/Abwesenheitsanträge und persönliche Blocktage nicht umgesetzt |
| Teamleitung | Teams, Modell, Mitglieder, Dienste, Farben, Monatsstatus, Sollstunden, Abwesenheiten, Anträge, Tausch, Jahresplanung, Plansicherung, Monitoring – umgesetzt |
| Planungsmodelle | Rotation, Block, Pool mit Vergleich und Übernahme – umgesetzt (Abschnitt 4) |
| Monatsstatus | Entwurf/Bearbeitung/Fertig je Team und Monat; Änderungen setzen betroffene Monate auf Bearbeitung – organisatorische Kennzeichnung, keine rechtsverbindliche Veröffentlichung |
| Abwesenheiten | durch Teamleitung erfasst; Grund nur für Teamleitung sichtbar – umgesetzt |
| Monitoring | Dienste, Nacht, Wochenenden, Wochenstunden, Planungs-Stundenkonto je Quartal/Jahr – umgesetzt; kein Arbeitszeitkonto, Nachtbereitschaftseinsätze werden nicht erfasst |
| Benachrichtigung | Abfrage alle 30 s und ntfy-Teamnachrichten umgesetzt; E-Mail und persönliche Push offen |
| Audit | wesentliche Aktionen mit Identitäts-Schnappschüssen; nicht manipulationsgeschützt |
| Export | Druck, iCal-Momentaufnahme; in der App zusätzlich Teilen einzelner Dienste als Text/Bild/PDF |

Das Planungs-Stundenkonto verwendet die teamweite Nachtanrechnung (Standard 12,5 %). Es ist ein Planungswert und keine Lohnabrechnung.

---

## 4. Planungsmodelle und Berechnungslogik

### 4.1 Grundprinzip

`YearPlanningService::preview()` berechnet ein Modell **schreibfrei** und liefert Dienste, Konflikte, Mitarbeiterbericht, Kapazität, Abwesenheitsübersichten und eine Prüfkennung (SHA-256 über Modell, Beteiligte, Dienste, Konflikte, Berichte, Optionen und die Zahl vorhandener Dienste). Die Vorschau ist unabhängig vom gespeicherten Teammodell. `commit()` berechnet erneut, vergleicht die Prüfkennung und schreibt erst dann; ändern sich Eingaben dazwischen, wird abgelehnt.

Gemeinsame Bausteine:

- **Schichten:** FD 06:00–14:00, SD 14:00–22:00, ND 22:00–06:00 des Folgetags, je acht Stunden; jeder Kalendertag braucht je einen Dienst. `-WE`-Kürzel gelten im Rotations- und Poolmodell.
- **Belastung:** Jeder Diensttag zählt eine Einheit. Die Nachtanrechnung ändert nur das Stundenkonto, nie Belastung, Abdeckung oder Ruhezeiten.
- **Zielbelastung** je Person: `Gesamteinheiten × Wochenstunden der Person ÷ Wochenstunden aller Beteiligten`.
- **Abwesenheiten:** fest = Sperre/Konflikt; vorläufig je nach Option Sperre oder Warnung.
- **Beteiligte:** Auswahl aus den aktiven Mitgliedern (`employee_ids`); fremde oder nicht berechtigte IDs werden abgelehnt.
- **Kapazität:** Summe der Sollstunden aller Beteiligten gegen den Dienstbedarf (Zahl der Dienste × 8 Stunden).

### 4.2 Rotation (Sechs-Wochen-Matrix)

Sechs Rotationsplätze A–F durchlaufen je eine Blockart pro Woche:

| Platz | Wo. 1 | Wo. 2 | Wo. 3 | Wo. 4 | Wo. 5 | Wo. 6 |
|---|---|---|---|---|---|---|
| A | ND-WE | FD-WE | ND | FD | SD | SD-WE |
| B | FD-WE | ND | FD | SD | SD-WE | ND-WE |
| C | ND | FD | SD | SD-WE | ND-WE | FD-WE |
| D | FD | SD | SD-WE | ND-WE | FD-WE | ND |
| E | SD | SD-WE | ND-WE | FD-WE | ND | FD |
| F | SD-WE | ND-WE | FD-WE | ND | FD | SD |

Werktagsblöcke (FD, SD, ND) laufen Mo–Do (vier Dienste), Wochenendblöcke (-WE) Fr–So (drei Dienste); ND-WE umfasst die Nächte Fr/Sa, Sa/So, So/Mo und endet Montag 06:00. Wochenendblöcke werden nicht geteilt. Eine Periode hat 72 Werktags- plus 54 Wochenend-Diensttage = 126 Einheiten. Die Matrix steht in `YearPlanningRules` und ist durch `tests/year-planning-rules.php` abgesichert. Rotationswoche 1 beginnt Montag, 28.12.2026 (aus ihr entstehen nur Fr 01.01.–So 03.01.2027); es werden nur Dienste im Zieljahr angelegt. Die Plätze (`rotation_slots`) belegt eine frei wählbare Auswahl aktiver Mitglieder, auch die Teamleitung.

**Verfahren:** Geprüft werden die sechs Startphasen; eine begrenzte lokale Suche tauscht innerhalb derselben Planwoche vollständige Blöcke (Best-Effort ohne Optimalitätsgarantie).
**Ruhezeiten:** nach Früh-/Spätblock mindestens ein freier Kalendertag (zwei bevorzugt), nach Nachtblock zwei; Variante `hours_24_48` verlangt zusätzlich 24 h nach Früh/Spät und 48 h nach Nacht. Der Morgen nach der letzten Nachtschicht zählt nie als freier Tag.
**Wochenenden:** mindestens zwei vollständig freie je Person und Sechs-Wochen-Zyklus; kein Blocktausch darf das unterschreiten.
**Bewertung** (lexikografisch, nachrangige Kriterien gleichen vorrangige nicht aus): 1 Abweichung der Belastung von den Vertragszielen, 2 Konflikte mit festen Abwesenheiten, 3 zu wenige freie Tage nach Nacht, 4 Mindestfreizeit nach Früh/Spät, 5 nur ein statt zwei freie Tage nach Früh/Spät, 6 fehlende freie Wochenenden, 7 Ausgleich gearbeiteter Wochenenden, 8 Verteilung von Früh/Spät/Nacht, 9 Abweichung des Stundenkontos.

### 4.3 Block (2-/4-Tage-Blöcke)

- Genau **sechs Beteiligte**; jeder Tag erhält einen Früh-, Spät- und Nachtdienst von drei verschiedenen Personen.
- Ein Block umfasst zwei oder vier Tage derselben Schichtart; danach ein (Früh/Spät) bzw. drei (Nacht) freie Kalendertage. Blöcke und Ruhezeiten laufen über den Jahreswechsel.
- Feste Abwesenheiten sind harte Sperren, vorläufige optional.
- **Ziele in Prioritätsreihenfolge:** Belastung proportional zu Wochenstunden; Ruhezeiten und Abwesenheiten; Wochenenden (wenige verschiedene Personen je Wochenende, über das Jahr nach Vertragsumfang ausgeglichen); Schichtfamilien (bevorzugt Früh → Spät → Nacht → Früh, Rückwärtswechsel stark vermieden); zuletzt das Stundenkonto.
- **Suche:** `BlockRosterGenerator` nutzt eine deterministische Beam Search über Tagesbelegungen und prüft, ob am Folgetag noch eine vollständige Besetzung möglich ist.
- **Notbesetzung:** Gibt es keine regelkonforme Fortsetzung, erstellt die Suche eine bestmögliche Besetzung (`forced_days`) und meldet die Tage als Konflikt. Mit sechs Personen kann eine mehrwöchige Abwesenheit die Besetzung rechnerisch unmöglich machen.

### 4.4 Pool (offene Dienste)

Der Pool ordnet niemanden zu. Die Vorschau erzeugt die offenen Dienste des Jahres und prüft anhand der Mitarbeiter (aktive Mitglieder mit Rolle `employee`), Wochenstunden und Abwesenheiten: **Besetzungskonflikte** (Tage mit weniger als drei Verfügbaren, zusammenhängende Tage zusammengefasst), **Kapazitätskonflikte** (Monate, in denen `Σ Wochenstunden × (Tage − Abwesenheitstage) ÷ 7` den Dienstbedarf von 24 h je Tag unterschreitet) und den **fairen Dienstanteil** (nach Vertragsanteil und zusätzlich nach Verfügbarkeit). Ruhezeiten und Abwesenheiten prüft das System erst bei der Übernahme eines einzelnen Dienstes (`PoolService`, transaktional mit Zeilensperre). Offene Dienste zählen in der Besetzungsprüfung nicht als besetzt.

### 4.5 Modellvergleich und Übernahme

| Regel | Inhalt |
|---|---|
| Berechnung | für jedes Modell möglich, unabhängig vom gespeicherten Teammodell und von vorhandenen Diensten |
| Ruhetage nach Nacht | Rotation und Pool-Prüfung gespeicherter Dienste: 2; Block: 3 (`YearPlanningRules::minimumFreeDaysAfter`) |
| Teammodell | Rotation und Block werden als `rotation`, Pool als `pool` gespeichert; Wechsel nur, wenn das Team noch keinen Dienst hat oder das Zielmodell schon nutzt; wird im Audit protokolliert |
| Überschreibschutz | vorhandene Dienste im Zieljahr verhindern die Übernahme; nichts wird überschrieben |
| Kapazität | Rotation/Block: ausreichende Gesamtkapazität und Wochenstunden ab Januar; Pool: keine Sperre |
| Atomarität | Rotation/Block: eine Transaktion mit Sperre der Teamzeile; Pool: `PoolService::generateYear` nach Prüfung der Prüfkennung |
| Protokoll | `year_plan_runs` und `audit_events` |

`operationalConflicts()` prüft gespeicherte Dienste auf feste Abwesenheiten und zu kurze Ruhezeiten (Ruhetage des gewählten Modells) und schlägt Ersatz vor, ohne ihn einzutragen.

### 4.6 Bekannte Grenzen

- Suchverfahren sind begrenzte Heuristiken; die Rotation tauscht nur vollständige Blöcke.
- Eine vollständige arbeitszeitrechtliche Prüfung (Pausen, Höchstarbeitszeit, Feiertage, Tarif) ist nicht Bestandteil.
- Die Sollstunden-Gutschrift bei Urlaub, Fortbildung und Elternzeit ist rechtlich nicht festgelegt und wird nicht zusätzlich abgezogen.
- Das Monitoring-Diagramm „Dienststunden pro Woche“ berücksichtigt Mitglieder mit Teamleitungsrolle nicht, auch wenn sie im Blockmodell planen.

---

## 5. Benachrichtigungen (ntfy)

**Zweck:** Teamnachrichten auf Smartphones ohne E-Mail-Infrastruktur. **Ereignisse:** Änderung des Monatsstatus, Entscheidung über einen Frei-Antrag, Umsetzung eines Tauschs.

**Ablauf** (`NtfyNotificationService`): Der Fachvorgang wird zuerst vollständig gespeichert; die Nachricht wird in `ntfy_notifications` als `ausstehend` abgelegt (gelingt das nicht, erhält die Oberfläche einen ausdrücklichen Hinweis) und synchron per HTTPS-POST an `base_url/topic` gesendet (cURL mit Zertifikatsprüfung, Timeouts 8 s Verbindung / 15 s gesamt). Bei HTTP 2xx wird der Status `versendet` gesetzt und der Text gelöscht, sonst `fehlgeschlagen` mit kurzer Fehlerursache; die Teamleitung sieht nur nicht erfolgreich versendete Nachrichten und kann den Versand wiederholen.

**Anforderungen:**

- **Datensparsamkeit:** nur Vorname, Datum und Ereignisart – keine Gründe, Abwesenheiten oder Stunden.
- **Konfiguration nur lokal** in `config.local.php` (`base_url` nur `https://`, Topic `[A-Za-z0-9_-]{1,128}` je Team-ID, optionaler Token); Zugangsdaten nie in Datenbank, Git oder Logs. Fehlende Konfiguration führt zum Status „Nicht konfiguriert“.
- **Vertrauensgrenze:** Der ntfy-Server und jeder Abonnent können mitlesen; der Topic ist ein Geheimnis.
- ntfy ist ein Hinweiskanal ohne Lesebestätigung und kein Zustellnachweis; ein Ausfall darf keinen Fachvorgang verhindern oder zurückrollen.

---

## 6. Sicherheitsanforderungen

### 6.1 Schutzwerte und Bedrohungen

Zu schützen sind Kontodaten, Namen, Dienstpläne, Abwesenheiten, Anträge, Tausche, Vertragsstunden, Teamleitungsnotizen, Audit-Ereignisse, Sitzungen, Zugangsdaten und ntfy-Topics.

| Bedrohung | Gegenmaßnahmen |
|---|---|
| Externer Angreifer | HTTPS, sichere Sitzungen, Validierung, Prepared Statements, CSRF-Schutz, Sicherheitsheader, Rate-Limiting |
| Gestohlene Datenbankkopie | Zugriffsbeschränkung, verschlüsselte Datenträger und Backups beim Hoster; Feldverschlüsselung bei begründetem Bedarf prüfen |
| Unberechtigter Benutzer | serverseitige Rollen-, Team- und Objektprüfung bei jeder Aktion |
| Missbrauch durch Teamleitung | teambezogene Rechte, Protokollierung, begründete Zugriffe |
| Kompromittiertes Endgerät | Gerätesperre, begrenzte Sitzungen, Gerätewiderruf |
| Missbrauch der technischen Administration | getrennte Konten, minimale Rechte, Geheimnisverwaltung, Protokollierung |
| Manipulation von Audit-Daten | unabhängige Sicherung (noch offen) |
| Abgreifen von ntfy-Nachrichten | privater Topic, optionaler Token, Datensparsamkeit, HTTPS |

### 6.2 Verschlüsselung und Datenhaltung

Alle Verbindungen nur über HTTPS. Passwörter werden mit Argon2id gehasht, nie im Klartext gespeichert; es gibt keinen unsicheren Hash-Fallback. Geheimnisse und Datenbankzugangsdaten liegen außerhalb des Webroots oder in Umgebungsvariablen, nie im Repository; der Datenbankbenutzer erhält nur notwendige Rechte. Datenbank- und Backup-Schutz auf Infrastrukturebene ist mit dem Hoster zu klären und nachzuweisen. Zusätzliche Feldverschlüsselung ist nicht umgesetzt. Die Anwendung verspricht nicht, dass der Hoster keinen Klartextzugriff hätte.

### 6.3 Browser-Anmeldung, Sitzungen und Rate-Limiting

Umgesetzt: Argon2id, serverseitige Sitzungen mit Regeneration nach Anmeldung, CSRF-Token für alle schreibenden Aufrufe, generische Anmeldefehler, Sicherheitsheader, Mindestlänge 14 Zeichen, erzwungener Passwortwechsel bei Initial-/temporären Passwörtern. Die Ersteinrichtung verlangt zusätzlich HTTPS, einen Installationsschlüssel (konstante Vergleichslaufzeit, mindestens 64 Zeichen, nach Einrichtung zu entfernen), CSRF und einen Advisory-Lock.

**Rate-Limiting** (datenbankgestützt, ohne Redis; 15-Minuten-Fenster ab dem ersten Fehlversuch; gespeichert werden nur SHA-256-Hashes der Bucket-Kennungen; IPv4 als /32, IPv6 als /64):

| Zähler | Grenze (Fehlversuche) |
|---|---|
| Login je Quellnetz | 30 |
| Login je Konto + Quellnetz | 10 |
| Login je Konto, unabhängig vom Netz | 20 |
| Mobile Refresh je Quellnetz / je gehashtem Refresh-Token | 60 / 10 |
| Passwortbestätigung in `change-password` und `update-profile` (gemeinsame Zähler) | 10 je Konto, 20 je Konto + Quellnetz |

Bei Überschreitung antwortet die API mit HTTP 429 und `Retry-After`. Ein erfolgreicher Login löscht nur den Konto+Netz-Zähler (nicht den kontoweiten); eine erfolgreiche Passwortbestätigung löscht die beiden Passwortzähler. Alte Zähler werden nach einem Tag bereinigt.

**Proxy-Grenze:** Als Quell-IP dient standardmäßig `REMOTE_ADDR`. `X-Forwarded-For` wird nur ausgewertet, wenn die direkte Gegenstelle in `mobile.trusted_proxies` eingetragen ist; die Liste bleibt bis zur Bestätigung der tatsächlichen Manitu-Proxy-Konfiguration leer. Liefert Manitu eine gemeinsame Proxy-IP als `REMOTE_ADDR`, kann das Netzlimit mehrere Besucher gemeinsam treffen – auf dem konkreten Hosting zu prüfen.

### 6.4 Native App: Anmeldung und Geräteverwaltung

Die native App hat einen eigenen Authentifizierungsweg; der Browser-Flow (Cookie + CSRF) bleibt unverändert. Es werden weder Browser-Cookies wiederverwendet noch Zugangsdaten oder Tokens in Local/Session Storage oder IndexedDB abgelegt. Die PHP-API bleibt für Rollen und Berechtigungen maßgeblich (Rechte werden bei jeder Anfrage aus der Datenbank gelesen, nicht im Token kodiert).

**Tokens**

| Token | Eigenschaften |
|---|---|
| Access-Token | zufällig, undurchsichtig, 15 Minuten, nur als Hash in der Datenbank, `Authorization: Bearer`, nur HTTPS; clientseitig nur im Arbeitsspeicher |
| Refresh-Token | zufällig, undurchsichtig, 30 Tage gleitend, höchstens 90 Tage absolut je Token-Familie (Rotation verlängert das nicht), nur als Hash gespeichert, einmalig mit Rotation bei jeder Erneuerung |
| Replay | Wird ein verbrauchtes Refresh-Token erneut vorgelegt, werden alle Access- und Refresh-Tokens der Installation ungültig und der Vorgang auditiert. Die Installation bleibt registriert; nach erfolgreicher Passwortprüfung ist ein neuer Login möglich. |

Die Laufzeiten sind als Konstanten im PHP-Token-Service definiert. Die nativen Ursprünge `https://localhost` und `capacitor://localhost` sind für CORS freigegeben, weitere über `mobile.allowed_origins`.

**Gerätespeicher und Sitzungsoptionen.** Der Refresh-Token wird nur auf ausdrückliche Auswahl dauerhaft im Android-Keystore bzw. iOS-Keychain gespeichert: *biometrisch entsperren* (`BIOMETRY_CURRENT_SET`), *angemeldet bleiben* ohne Biometrie oder *keine dauerhafte Anmeldung* (dann nur im Arbeitsspeicher). Biometrische Merkmale werden weder übertragen noch gespeichert. Bei einem Speicherfehler gibt es keinen unsicheren Fallback: Die dauerhafte Anmeldung wird deaktiviert und der gespeicherte Token entfernt. Die Geräte-ID ist eine zufällige App-Installations-ID (keine IMEI, kein Fingerprint) und kein Authentifizierungsfaktor.

**Login und Passwort.** Der bestehende Rate-Limiter gilt auch für native Anmeldungen. Fehlerantworten verraten nicht, ob ein Konto existiert oder deaktiviert ist. Konten mit `must_change_password` erhalten nur einen eingeschränkten Zustand, bis das Passwort gewechselt ist. Passwortänderung und Teamleitungs-Passwort-Reset widerrufen sofort alle nativen Tokens des Kontos; die Geräteinstallationen bleiben registriert.

**Geräteverwaltung** (in der Web-Oberfläche; die App selbst enthält keine vollständige Geräteverwaltung):

- *Mitarbeiter* sehen in den Kontoeinstellungen nur eigene Geräte und können eine Registrierung global widerrufen (alle Token-Familien ungültig; die Installationskennung kann sich nicht erneut anmelden). Nur dieser ausdrückliche Widerruf setzt den dauerhaften Gerätestatus.
- *Teamleitungen* sehen nur Geräte aktiver Mitglieder des eigenen Teams und können sie **teambezogen** sperren (aufhebbar) oder dauerhaft widerrufen (für dieses Team nicht aufhebbar). Teamsperren liegen getrennt in `mobile_device_team_restrictions`, betreffen nur dieses Team und werden serverseitig bei jeder mobilen Teamdaten-Anfrage geprüft. Aktionen werden mit Team, Geräteinhaber, Teamleitung und Zeitpunkt in `audit_events` protokolliert; Datensätze werden nicht gelöscht, um Aktionen zu verbergen.
- Angezeigt werden nur Gerätename, Plattform, App-Version, letzte Aktivität und Status. Keine dauerhafte Speicherung von IP, Standort oder Fingerprints.

**Datenzugriff der App.** `/mobile/data/…` leitet nur eine feste Positivliste bestehender Mitarbeiter-Endpunkte weiter (Kalender, Monatsstatus, Abwesenheiten, persönliche Anträge und Tauschangebote, Pool-Übernahme). Verwaltungsendpunkte sind nicht freigegeben; teamweite Leitungslisten bleiben in der mobilen Mitarbeiteransicht ausgeblendet. Die persönliche Abwesenheitsroute liefert nur Zeitraum, Kategorie und Status – keine Notizen oder Freitextgründe.

**Aufbewahrung.** Refresh-Token-Zeilen bleiben bis `family_expires_at`, auch verbrauchte und widerrufene (Replay-Erkennung); Access-Tokens dürfen nach Ablauf oder Widerruf entfernt werden; Geräte- und Audit-Datensätze bleiben unberührt. Die Bereinigung läuft ohne Cronjob (siehe [betrieb.md](betrieb.md), Abschnitt 9). Audit-Einträge enthalten nie Tokens, Passwörter oder Authorization-Header.

**Clientseitige Maßnahmen.** `mobile/index.html` enthält eine Content Security Policy (nur `self`, API-Verbindung zur konfigurierten HTTPS-API, keine Inline-Skripte; Inline-Style-Attribute nur für Mitarbeiterfarben). `mobile/.gitignore` schließt Signaturschlüssel und lokale Build-Konfiguration aus. Temporäre Teilen-Dateien liegen im nativen Cache und werden nach dem Teilen und beim Logout gelöscht.

### 6.5 Rollen-, Team- und Objektberechtigungen

Jede fachliche API-Aktion prüft serverseitig: (1) Sitzung/Token gültig und Konto aktiv, (2) aktives Mitglied des aktiven Teams, (3) erforderliche Rolle genau in diesem Team (`TeamService::hasRole()`), (4) Objekt gehört zum Team, (5) persönlicher Antrag/Tausch gehört dem Benutzer oder es liegt eine zulässige Teamleitungsaktion vor, (6) Aktion ist im aktuellen Objektstatus zulässig. IDs, ausgeblendete Schaltflächen und Clientprüfungen sind kein Berechtigungsnachweis. Daraus folgt unter anderem:

- **Konto vs. Mitgliedschaft:** Konto und Passwort sind global, Rollen und Aktivstatus teambezogen. Aktivieren/Deaktivieren wirkt nur auf `team_memberships.is_active`; ein Passwort-Reset betrifft das globale Konto und wird protokolliert.
- **Letzte Teamleitung:** Deaktivierung und Entfernung laufen unter Sperre der Teamzeile; die letzte aktive Teamleitung kann nicht entfernt werden.
- **Mitarbeiterrolle:** Dienstzuweisung, Abwesenheiten, Poolübernahme und Tauschbeteiligung setzen eine aktive Mitarbeiterrolle voraus; Tauschaktionen prüfen beide Beteiligte erneut, Statusänderungen sind im UPDATE nochmals auf die Team-ID begrenzt.
- **Teamleitungsfunktionen:** Jahresplanung (inkl. `employee_ids`-Prüfung, Prüfkennung, Teamzeilensperre, kein Überschreiben), Plansicherung, Rotationsplätze, Konfliktprüfung und ntfy-Status sind ausschließlich der Teamleitung des betroffenen Teams erlaubt.
- **Abwesenheiten:** Die gemeinsame Kalenderansicht zeigt nur „Abwesend“; Grund und Notiz sind Teamleitungsdaten.

Teamleitungen dürfen sensible Informationen nur im Rahmen ihrer Aufgaben und nur für eigene Teams abrufen. Für besonders sensible Daten sind zweckgebundener Zugriff, enger Datenumfang, Protokollierung, Begründung und ggf. erneute Authentifizierung vorzusehen; begründete Einzelzugriffe und automatische Benachrichtigung Betroffener sind noch nicht umgesetzt. Im Entwicklungsstand dürfen keine echten Gesundheitsdaten erfasst werden.

### 6.6 Audit, Backup und Datenschutz

Audit-Ereignisse liegen in der Anwendungsdatenbank und sind nicht manipulationsgeschützt – kein revisionssicherer Nachweis. Vor Produktivbetrieb erforderlich: unabhängige oder manipulationserschwerte Sicherung sicherheitsrelevanter Ereignisse, dokumentierte Sicherungszyklen, getrennte und zugriffsgeschützte Ablage, verschlüsselte Backups, regelmäßige Wiederherstellungstests und festgelegte Aufbewahrungs- und Löschfristen. Die versionierte Plansicherung (`plan_backups`) ersetzt kein Datenbank-Backup.

Verarbeitet werden Beschäftigtendaten (Namen, Dienste, Abwesenheiten, Vertragsstunden). Vor Produktivbetrieb sind Rechtsgrundlage, Informationspflichten, Aufbewahrung, Löschung, Zugriffsorganisation und ggf. Beteiligung der Interessenvertretung zu klären. Bis dahin bleiben alle Daten synthetisch.

---

## 7. Freigabekriterien und offene Punkte

**Vor produktiver Nutzung echter Beschäftigtendaten mindestens erforderlich:**

1. vollständige Rollen- und Objektberechtigungsprüfung aller API-Aktionen mit Negativtests;
2. Grenz-/Lasttests der Rate-Limits und Prüfung auf der konkreten Hosting-/MariaDB-Version;
3. Passwort-Reset und nativen Tokenwiderruf auf dem konkreten Hosting testen und in den Sicherheitsreview einbeziehen;
4. unabhängige Audit-Sicherung mit vorgesehenen Benachrichtigungen;
5. nachgewiesene Backup- und Wiederherstellungsfähigkeit;
6. Prüfung von AVV, TOM und Hostingbedingungen;
7. Bewertung der ntfy-Nutzung (Datenschutz, eigener oder öffentlicher Server, Topic-Verwaltung);
8. unabhängiger Sicherheitsreview;
9. Datenschutzprüfung einschließlich Informationspflichten, Aufbewahrung und Löschung.

**Offene fachliche und technische Entscheidungen:**

1. Regeln für Pausen, Ruhezeiten, Höchstarbeitszeiten und Feiertage;
2. verbindliche Monatsstundenberechnung bei Teilzeit, Ein-/Austritt und Abwesenheiten (inkl. Gutschrift bei Urlaub, Fortbildung, Elternzeit);
3. Anzahl und Vorlaufzeit persönlicher Blocktage sowie Genehmigungs- und Abbildungsregeln für Urlaub und Fortbildung;
4. Veröffentlichung und Benachrichtigung über E-Mail und persönliche Push (native Push ist nicht umgesetzt);
5. externes Arbeitszeitkonto und Erfassung tatsächlicher Nachtbereitschaftseinsätze;
6. Backup-, Wiederherstellungs- und Speicherschutzkonzept; Aufbewahrungsfristen und Löschung;
7. **iOS:** Plattformprojekt erzeugen, auf einem echten Gerät abnehmen, Face-ID-Nutzungsbeschreibung in `Info.plist` ergänzen, native Berechtigungen prüfen; Sicherheitsrandfälle (Refresh-Replay, Tokenablauf, Gerätewiderruf, Biometrieabbruch, Neu-Registrierung) zusätzlich auf realen Geräten testen;
8. nach Deployment auf Manitu: CORS, Weitergabe des `Authorization`-Headers und die tatsächliche IP in `REMOTE_ADDR` prüfen; erst danach vertrauenswürdige Proxy-Netze eintragen;
9. Behandlung der Teamleitung im Monitoring-Diagramm „Dienststunden pro Woche“ bei Blockplanung;
10. Prüfung der Lizenz- und Releasebedingungen der verwendeten nativen Plugins.

---

## 8. Referenzen

- OWASP Cheat Sheets: [Password Storage](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html), [Session Management](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html), [Authorization](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html), [Logging](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html)
- PHP [`password_hash()`](https://www.php.net/manual/en/function.password-hash.php) · [ntfy-Dokumentation](https://docs.ntfy.sh/)
