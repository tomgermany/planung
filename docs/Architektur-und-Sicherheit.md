# Architektur und Sicherheitsanforderungen – Dienstplanung

**Geltungsbereich:** Webanwendung und native Clients mit PHP-Backend und MySQL
**Stand:** 12.12.2026
**Freigabestatus:** Entwicklungsstand, **keine Produktivfreigabe**. Vorhandene Schutzmaßnahmen und CI-Prüfungen sind keine vollständige Sicherheitsabnahme.

Bedienung, Installation und Betrieb stehen im [Handbuch](Handbuch.md). Dieses Dokument beschreibt Architekturentscheidungen, fachliche Anforderungen und Planungslogik sowie die verbindlichen Sicherheits- und Datenschutzanforderungen.

**Inhalt**

1. [Leitprinzipien und Vertrauensmodell](#1-leitprinzipien-und-vertrauensmodell)
2. [Architektur](#2-architektur)
3. [Fachliche Anforderungen und Umsetzungsstand](#3-fachliche-anforderungen-und-umsetzungsstand)
4. [Planungsmodelle und Berechnungslogik](#4-planungsmodelle-und-berechnungslogik)
5. [Benachrichtigungen (ntfy)](#5-benachrichtigungen-ntfy)
6. [Sicherheitsanforderungen](#6-sicherheitsanforderungen)
7. [Tests und Qualitätssicherung](#7-tests-und-qualitätssicherung)
8. [Freigabekriterien und offene Entscheidungen](#8-freigabekriterien-und-offene-entscheidungen)
9. [Referenzen](#9-referenzen)

---

## 1. Leitprinzipien und Vertrauensmodell

- Es gibt **eine** zentrale Geschäftslogik und **eine** Datenhaltung. Alle Clients (Browser und native Apps) nutzen dieselbe PHP-API, dieselben Konten, Rollen, Berechtigungen und dieselbe MySQL-Datenbank.
- **Serverseitige Berechtigungsprüfung ist verpflichtend.** Oberfläche und Apps sind keine Sicherheitsgrenze.
- Der Browser ist der vollständige, installationsfreie Zugang. Die native Android-App ist ein zusätzlicher Client; die iOS-Plattform ist vorbereitet und benötigt noch eine Geräteabnahme. Für Windows gibt es keine EXE und keine Desktopinstallation.
- Keine selbst entwickelten kryptografischen Verfahren.
- Fachliche Regeln müssen zentral, nachvollziehbar und testbar sein.

**Vertrauensmodell.** Der Hosting-Anbieter wird als vertraglich gebundener, vertrauenswürdiger Auftragsverarbeiter betrachtet und gehört zur Vertrauenskette. Vor Produktivbetrieb sind die Vereinbarung zur Auftragsverarbeitung (AVV, Art. 28 DSGVO), die technischen und organisatorischen Maßnahmen (TOM), Hostingbedingungen, Unterauftragnehmer, Speicherorte sowie Backup- und Löschregelungen zu prüfen. Eine AVV oder ein deutscher Serverstandort beweist allein keine DSGVO-Konformität; Rechtsgrundlage, Informationspflichten, Aufbewahrung und Zugriffsorganisation sind gesondert zu prüfen.

**Nicht Projektziel:** Eine Ende-zu-Ende-Verschlüsselung, die den Hoster technisch vom Klartext ausschließt. Die PHP-Anwendung verarbeitet fachliche Daten serverseitig, damit Berechtigungen, Planregeln und Validierung zentral wirken. Das entbindet nicht von HTTPS, geschützter Speicherung, restriktiven Berechtigungen, Protokollierung und unabhängiger Sicherheitsprüfung.

---

## 2. Architektur

### 2.1 Clients

| Client | Status |
|---|---|
| Browser (Desktop, Laptop, Windows, Smartphone) | vollständiger Zugang, Hauptzugang |
| Native Android-App | implementiert; Android-Funktionsabläufe teilweise manuell getestet |
| Native iOS-App | Capacitor-Client vorbereitet; Plattformprojekt und Geräteabnahme noch offen |
| Windows-Desktopprogramm | nicht vorgesehen |

### 2.2 Technische Schichten

| Ebene | Technologie | Aufgabe |
|---|---|---|
| Oberfläche | HTML5, CSS, JavaScript als native ES-Module (kein Node.js auf dem Server) | Kalender, Formulare, Mitarbeiter-, Verwaltungs-, Jahresplanungs- und Monitoringansichten |
| API | PHP 8.2+, JSON über HTTPS, REST unter `/api/v1/` | Anmeldung, Konten, Dienste, Anträge, Tausche, Planung |
| Datenbank | MySQL 8 oder kompatibles MariaDB, PDO mit Prepared Statements | zentrale Persistenz |
| Passwortschutz | `password_hash()` mit Argon2id | Passwort-Hashing |

### 2.3 Projektstruktur

```text
planung/
├── public/                  # einziges Webroot
│   ├── index.php            # Mitarbeiter-/Dienstplanansicht
│   ├── verwaltung.php       # Teamleitungsverwaltung
│   ├── jahresplanung.php    # Jahresplanung mit Modellauswahl
│   ├── monitoring.php       # Jahresmonitoring
│   ├── setup.php            # einmalige Ersteinrichtung
│   ├── api/index.php        # API-Einstieg und Routing
│   └── assets/{css,js}/
├── src/
│   ├── Config/Database.php
│   ├── Http/JsonResponse.php
│   ├── Security/            # CsrfProtection, SessionManager, LoginRateLimiter
│   └── Services/            # Fachlogik (siehe 2.6)
├── database/                # schema.sql, Migrationen, Reset-Skripte
├── bin/create-first-team.php
├── tests/                   # PHP- und JS-Tests
└── docs/                    # diese Dokumentation
```

Nur `public/` wird ausgeliefert. Konfiguration, Quellcode, SQL, Skripte und Dokumentation bleiben außerhalb des Webroots; als Ausweichlösung sperrt die mitgelieferte `.htaccess` diese Bereiche.

### 2.4 Persistenz

Zentral in MySQL (Tabellen aus `schema.sql`):

| Tabelle | Inhalt |
|---|---|
| `teams`, `team_settings` | Teams, Dienstplanmodell (`pending`/`rotation`/`pool`), Nachtanrechnung |
| `users`, `team_memberships`, `user_roles` | globale Konten, teambezogene Mitgliedschaft und Rollen (`employee`, `team_lead`) |
| `shifts` | Dienste; offene Pooldienste sind Einträge ohne Mitarbeiter |
| `monthly_plan_statuses` | Monatsstatus je Team und Zeitpunkt der ersten Veröffentlichung (`published_at`) |
| `free_requests`, `shift_swap_offers` | Frei-Anträge, Tauschangebote |
| `team_absences` | mehrtägige Abwesenheiten (Kategorien Urlaub/Fortbildung/Freizeit/Sonstiges, Status Fest/Vorläufig, interne Notiz) |
| `employee_contract_hours` | Wochenstunden als Hundertstelstunden (20,00 h = 2000), Gültig-ab-Monat, optional festes Monatssoll |
| `rotation_slots` | die sechs Rotationsplätze je Team |
| `year_plan_runs` | Protokoll übernommener Jahrespläne |
| `ntfy_notifications` | Versandwarteschlange der Benachrichtigungen |
| `audit_events` | Audit-Ereignisse mit Identitäts-Schnappschüssen; daraus werden Änderungen an bereits veröffentlichten Diensten abgeleitet |
| `login_rate_limits` | pseudonymisierte Login-Zähler |

Frei-Anträge und Tauschvorgänge bleiben ausschließlich in `free_requests` und `shift_swap_offers` maßgeblich. Eine genehmigte Frei-Anfrage wird anhand des bestehenden Abschluss-Audits als Dienstlöschung abgebildet; ein umgesetzter Tausch wird anhand des Abschluss-Audits und des bestehenden Angebotsdatensatzes als Löschung und Neuanlage der betroffenen Dienste abgebildet. Eine separate Tabelle für Dienstplanänderungen existiert nicht. Die Änderungsansichten filtern `shift.created`/`shift.deleted` aus `audit_events` anhand von `monthly_plan_statuses.published_at` und zeigen nur Monate im Status `fertig` oder `bearbeitung`.

Browserlokal (nicht synchronisiert) sind nur Dienstart-Vorlagen und deren individuelle Einstellungen. Wochenstunden werden erst bei der Berechnung mit 52/12 in Monatswerte umgerechnet, ohne vorzeitige Rundung.

### 2.5 API- und Berechtigungsregeln

- Basis `/api/v1/`, JSON in UTF-8. Schreibende Aufrufe benötigen den Header `X-CSRF-Token`.
- Identität, Sitzungsstatus, globaler Kontostatus, Teammitgliedschaft und Teamrolle werden pro Aufruf serverseitig geprüft. Teamrollen gelten nur im jeweiligen Team; Objekt-IDs werden gegen Team und Eigentümer geprüft.
- Zusammengehörige Änderungen laufen in Datenbanktransaktionen; kritische Teamänderungen sperren die Teamzeile (`SELECT … FOR UPDATE`).
- Browser und native Apps verwenden dieselben Endpunkte und Regeln.

**Endpunkte** (alle unter `/api/v1`):

| Bereich | Methode und Pfad | Zugriff / Zweck |
|---|---|---|
| Sitzung | `GET /auth/csrf`, `GET /auth/me`, `POST /auth/login`, `/auth/logout`, `/auth/update-profile`, `/auth/change-password` | Anmeldung, eigenes Konto |
| Mitglieder | `GET /team/members`, `POST /team/members`, `POST /team/members/manage` | Teamleitung: anlegen, (de)aktivieren, Passwort, Farbe, entfernen |
| Teams | `POST /team/create`, `GET/POST /team/schedule-model` | Team anlegen; Modell festlegen (nur ohne Dienste) |
| Einstellungen | `GET/POST /team/settings` | Nachtanrechnung (Teamleitung) |
| Sollstunden | `GET/POST /team/contract-hours` | Wochenstunden-Historie |
| Abwesenheiten | `GET /team/absences`, `GET /team/absences/manage`, `POST /team/absences`, `/absences/update`, `/absences/delete` | Anzeige für das Team ohne Grund; Verwaltung durch Teamleitung |
| Dienste | `GET/POST /team/shifts`, `POST /team/shifts/delete`, `/shifts/import`, `/shifts/assign-legacy` | Teamleitung; Import und Zuordnung sind einmalige Altdatenfunktionen |
| Monatsstatus | `GET/POST /team/plan-status` | Status je Monat; löst ntfy aus |
| Pool | `POST /team/pool-shifts`, `/pool-shifts/claim`, `/pool-shifts/assign`, `/pool-shifts/release`, `/pool/generate-year` | Übernahme durch Mitarbeiter; Bereitstellung, Zuweisung, Freigabe, Jahreserzeugung durch Teamleitung |
| Frei-Anträge | `GET/POST /team/free-requests`, `POST /team/free-requests/decision` | Antrag durch Mitarbeiter; Entscheidung durch Teamleitung |
| Tausch | `GET/POST /team/shift-swaps`, `POST /team/shift-swaps/respond`, `/shift-swaps/apply` | Angebot, Antwort, Umsetzung durch Teamleitung |
| Jahresplanung | `GET /team/year-planning/members`, `POST /team/year-planning/slots`, `POST /team/year-planning/preview`, `POST /team/year-planning/commit`, `GET /team/year-planning/operational-conflicts` | ausschließlich Teamleitung |
| Benachrichtigungen | `GET /team/ntfy-notifications`, `POST /team/ntfy-notifications/retry` | ausschließlich Teamleitung |

Parameter der Jahresplanung: `model` (`rotation`, `block`, `pool`; Standard `block`), `year` (2027–2035), `include_provisional`, `rest_variant` (`current`, `hours_24_48`), optional `employee_ids` (beteiligte Mitarbeiter; ohne Angabe alle). `preview` und `commit` verlangen dieselben Parameter; `commit` zusätzlich die Prüfkennung `preview_hash`.

### 2.6 Services (`src/Services`)

| Service | Aufgabe |
|---|---|
| `AuthService` | Anmeldung, Passwortwechsel, Kontoeinstellungen |
| `TeamService` | Teamrollen, Mitglieder, Aktivierung, Passwort-Reset, Farben, Modellwahl und -sperre |
| `ShiftService` | Dienstabfrage, Anlage/Löschung, Überschneidungsprüfung |
| `PoolService` | offene Pooldienste, transaktionale Übernahme mit Zeilensperre, Jahreserzeugung |
| `FreeRequestService`, `ShiftSwapService` | Anträge und Tausche mit Transaktionen und erneuter Konfliktprüfung |
| `AbsenceService`, `ContractHoursService`, `MonthPlanService` | Abwesenheiten, Sollstundenhistorie, Monatsstatus |
| `YearPlanningService` | Modelldispatch, Vorschau, Übernahme, Konfliktprüfung bestehender Dienste |
| `YearPlanningRules` | Rotationsmatrix, Blockarten, Ruhetage je Modell |
| `BlockPlanningRules`, `BlockRosterGenerator` | Regeln und Suche des Blockmodells |
| `NtfyNotificationService` | Versandwarteschlange, Versand, Wiederholung |

### 2.7 Frontend-Regeln

Native ES-Module; fachliche Berechnungen testbar und von der Darstellung getrennt (`domain.js`); Eingaben serverseitig validieren, Ausgaben korrekt maskieren; deutschsprachige Kommentare; keine fremden Analyse- oder Werbeskripte ohne Prüfung. Native Apps speichern Tokens nur im Schlüsselspeicher des Betriebssystems und brauchen einen serverseitigen Sitzungswiderruf.

---

## 3. Fachliche Anforderungen und Umsetzungsstand

Eine beschriebene Zielanforderung ist nicht automatisch umgesetzt; die Spalte „Stand“ gibt den tatsächlichen Stand an.

| Bereich | Anforderung | Stand |
|---|---|---|
| Betrieb | 24 Stunden täglich, sieben Tage, auch Feiertage; mindestens eine Person; unterschiedliche Arbeitszeitumfänge; Vorausplanung | Monatskalender, Nachtdienste über Mitternacht, minutengenaue Besetzungsprüfung umgesetzt; Feiertagslogik und arbeitszeitrechtliche Prüfung offen |
| Rollen | Mitarbeiter, Teamleitung (mehrere möglich, je eigenes Konto), keine globale Admin-Rolle in der Anwendung | umgesetzt |
| Mitarbeiter | Plan und eigene Dienste ansehen, Frei-Anträge, Tausch, Pooldienste übernehmen | umgesetzt; Urlaubs-/Abwesenheitsanträge und persönliche Blocktage nicht umgesetzt |
| Teamleitung | Teams, Modell, Mitglieder, Dienste, Farben, Monatsstatus, Sollstunden, Abwesenheiten, Frei-Anträge, Tausch, Jahresplanung, Monitoring | umgesetzt |
| Planungsmodelle | Rotation, Block, Pool mit Modellauswahl und Vergleich | umgesetzt (Abschnitt 4) |
| Monatsstatus | Entwurf, Bearbeitung, Fertig je Team und Monat; Änderungen setzen betroffene Monate auf Bearbeitung | umgesetzt; organisatorische Kennzeichnung, keine rechtsverbindliche Veröffentlichung |
| Frei-Antrag | Antrag, Entscheidung, Historie, erneuter Antrag | umgesetzt |
| Tausch | A bietet an, B antwortet, Teamleitung setzt um; erneute Konfliktprüfung | umgesetzt |
| Abwesenheiten | durch Teamleitung erfasst, fest oder vorläufig; Grund nur für Teamleitung sichtbar | umgesetzt |
| Monitoring | Dienste, Nacht, Wochenenden, Wochenstunden-Verteilung, Planungs-Stundenkonto je Quartal und Jahr | umgesetzt; kein Arbeitszeitkonto, Nachtbereitschaftseinsätze werden nicht erfasst |
| Benachrichtigung | in der Anwendung (Abfrage alle 30 s) und ntfy-Teamnachrichten | umgesetzt (Abschnitt 5); E-Mail und persönliche Push offen |
| Audit | wesentliche Aktionen mit Identitäts-Schnappschüssen | umgesetzt; nicht manipulationsgeschützt |
| Export | Druck und iCal-Momentaufnahme | umgesetzt |

Das Planungs-Stundenkonto verwendet die teamweite Nachtanrechnung (Standard 12,5 %). Es ist ein Planungswert und keine Lohnabrechnung.

---

## 4. Planungsmodelle und Berechnungslogik

### 4.1 Grundprinzip der Jahresplanung

`YearPlanningService::preview()` berechnet ein Modell **schreibfrei** und liefert Dienste, Konflikte, Mitarbeiterbericht, Kapazitätsübersicht, Abwesenheitsübersichten und eine Prüfkennung (SHA-256 über Modell, Beteiligte, Dienste, Konflikte, Berichte, Optionen und die Zahl bereits vorhandener Dienste). Die Vorschau ist unabhängig vom gespeicherten Teammodell. Damit kann die Teamleitung alle Modelle berechnen und vergleichen, bevor sie sich festlegt.

`commit()` berechnet die Vorschau erneut, vergleicht die Prüfkennung und schreibt erst dann. Ändern sich Eingaben zwischen Vorschau und Übernahme, wird die Übernahme abgelehnt.

Gemeinsame Bausteine aller Modelle:

- **Schichten:** FD 06:00–14:00, SD 14:00–22:00, ND 22:00–06:00 des Folgetags, je acht Stunden. Jeder Kalendertag benötigt je einen Dienst. Weekend-Kürzel (`-WE`) gelten im Rotations- und Poolmodell.
- **Belastung:** Jeder Diensttag zählt eine Einheit, unabhängig von der Schichtart. Die Nachtanrechnung ändert nur das Stundenkonto, nie Belastung, Abdeckung oder Ruhezeiten.
- **Zielbelastung** je Person: `Gesamteinheiten × Wochenstunden der Person ÷ Wochenstunden aller Beteiligten`.
- **Abwesenheiten:** Feste Abwesenheiten sind Sperren bzw. Konflikte. Vorläufige werden je nach Option als Sperre oder Warnung behandelt.
- **Beteiligte:** Die Teamleitung wählt die Beteiligten aus den aktiven Mitgliedern (`employee_ids`). Eine fremde oder nicht berechtigte ID wird abgelehnt.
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

Werktagsblöcke (FD, SD, ND) laufen Montag bis Donnerstag (vier Dienste), Wochenendblöcke (-WE) Freitag bis Sonntag (drei Dienste). ND-WE umfasst die Nächte Fr/Sa, Sa/So und So/Mo; die letzte endet Montag 06:00. Wochenendblöcke werden nicht geteilt. Eine Sechs-Wochen-Periode hat 72 Werktags- plus 54 Wochenend-Diensttage, insgesamt 126 Belastungseinheiten. Die Matrix steht in `YearPlanningRules` und ist durch `tests/year-planning-rules.php` abgesichert.

**Kalenderbeginn 2027:** Rotationswoche 1 beginnt Montag, 28.12.2026. Aus ihr entstehen nur Freitag 01.01. bis Sonntag 03.01.2027; ab Montag 04.01.2027 läuft die zweite Zeile. Es werden nur Dienste mit Datum im Zieljahr angelegt. Der Rotationsplatz-Zuordnung (`rotation_slots`) liegt eine frei wählbare Auswahl aktiver Mitglieder zugrunde, auch die Teamleitung kann einen Platz belegen.

**Verfahren:** Geprüft werden die sechs Startphasen der Matrix; eine begrenzte lokale Suche tauscht innerhalb derselben Planwoche vollständige Blöcke. Ergebnis ist ein Best-Effort-Vorschlag ohne Optimalitätsgarantie.

**Ruhezeiten:** nach Früh-/Spätblock mindestens ein vollständiger freier Kalendertag (zwei bevorzugt), nach Nachtblock zwei. Die Variante `hours_24_48` verlangt zusätzlich 24 Stunden nach Früh/Spät und 48 Stunden nach Nacht. Der Morgen nach der letzten Nachtschicht zählt nie als freier Tag.

**Wochenenden:** mindestens zwei vollständig freie Wochenenden je Person und Sechs-Wochen-Zyklus. Kein Blocktausch darf diese Grenze unterschreiten.

**Bewertungsreihenfolge (lexikografisch, ein nachrangiges Kriterium gleicht ein vorrangiges nicht aus):**

1. Abweichung der Belastung von den Vertragszielen
2. Konflikte mit festen Abwesenheiten
3. Verletzungen der zwei freien Tage nach Nacht
4. Verletzungen der Mindestfreizeit nach Früh/Spät
5. Fälle mit nur einem statt zwei freien Tagen nach Früh/Spät
6. fehlende Mindestzahl freier Wochenenden
7. Ausgleich der gearbeiteten Wochenenden
8. gleichmäßige Verteilung von Früh, Spät und Nacht
9. Abweichung des angerechneten Stundenkontos

### 4.3 Block (2-/4-Tage-Blöcke)

- Genau **sechs Beteiligte**. Jeder Tag erhält genau einen Früh-, Spät- und Nachtdienst, jeweils von einer anderen Person.
- Ein Block umfasst zwei oder vier Tage derselben Schichtart. Nach Früh- und Spätblock ein, nach Nachtblock drei vollständig freie Kalendertage.
- Blöcke und Ruhezeiten laufen über den Jahreswechsel; die letzten Dienste des Vorjahres bilden den Startzustand.
- Feste Abwesenheiten sind harte Sperren; vorläufige können optional ebenfalls Sperren sein.
- **Optimierungsziele** (in dieser Priorität): Belastung proportional zu Wochenstunden; Ruhezeiten und Abwesenheiten; Wochenenden (möglichst wenige verschiedene Personen je Wochenende, über das Jahr nach Vertragsumfang ausgeglichen); Schichtfamilien und Übergänge (bevorzugt Früh → Spät → Nacht → Früh; Rückwärtswechsel stark vermieden); zuletzt das angerechnete Stundenkonto.
- **Suchverfahren:** `BlockRosterGenerator` verwendet eine deterministische Beam Search über Tagesbelegungen, bewahrt unterschiedliche künftige Verfügbarkeitszustände und prüft, ob am Folgetag noch eine vollständige Besetzung möglich ist.
- **Notbesetzung:** Gibt es unter den Regeln keine Fortsetzung, erstellt die Suche eine bestmögliche Besetzung (`forced_days`) und meldet die betroffenen Tage als Konflikt. Ruhezeitverletzungen entstehen dadurch nicht stillschweigend. Mit sechs Personen kann eine mehrwöchige Abwesenheit die Besetzung rechnerisch unmöglich machen.

### 4.4 Pool (offene Dienste)

Der Pool ordnet niemanden zu. Die Vorschau erzeugt die offenen Dienste des Jahres (je Tag FD/SD/ND bzw. -WE-Kürzel) und prüft anhand der beteiligten Mitarbeiter (aktive Mitglieder mit Rolle `employee`), ihrer Wochenstunden und Abwesenheiten:

- **Besetzungskonflikt:** Tage, an denen weniger als drei Personen verfügbar sind. Zusammenhängende Tage gleicher Verfügbarkeit werden zu einem Zeitraum zusammengefasst.
- **Kapazitätskonflikt:** Monate, in denen `Σ Wochenstunden × (Tage − Abwesenheitstage) ÷ 7` den Dienstbedarf (24 Stunden je Tag) unterschreitet.
- **Fairer Dienstanteil:** Verteilung nach Wochenstunden, einmal nach Vertragsanteil und einmal zusätzlich nach Verfügbarkeit.

Ruhezeiten und Abwesenheiten prüft das System erst bei der Übernahme eines einzelnen Dienstes durch den Mitarbeiter (`PoolService`, transaktional mit Zeilensperre). Offene Dienste zählen in der Besetzungsprüfung nicht als besetzt.

### 4.5 Modellvergleich und Übernahme

| Regel | Inhalt |
|---|---|
| Berechnung | für jedes Modell möglich, unabhängig vom gespeicherten Teammodell und von vorhandenen Diensten |
| Ruhetage nach Nacht | Rotation und Pool-Prüfung gespeicherter Dienste: 2 Tage; Block: 3 Tage (`YearPlanningRules::minimumFreeDaysAfter($code, $modell)`) |
| Teammodell bei Übernahme | Rotation und Block werden als Teammodell `rotation` gespeichert, Pool als `pool` |
| Modellwechsel | bei Übernahme nur, wenn das Team noch keinen Dienst besitzt oder bereits das Zielmodell nutzt; Wechsel wird im Audit protokolliert |
| Überschreibschutz | im Zieljahr vorhandene Dienste verhindern die Übernahme; nichts wird überschrieben |
| Rotation/Block | zusätzlich ausreichende Gesamtkapazität und Wochenstunden ab Januar für alle Beteiligten |
| Pool | keine Kapazitätssperre; Übernahme über `PoolService::generateYear` nach Prüfung der Prüfkennung |
| Atomarität | Rotation/Block: eine Transaktion mit Sperre der Teamzeile; Modellwechsel und Dienste werden gemeinsam geschrieben oder gemeinsam verworfen |
| Protokoll | `year_plan_runs` und `audit_events` |

`operationalConflicts()` prüft bereits gespeicherte Dienste auf feste Abwesenheiten und zu kurze Ruhezeiten (mit den Ruhetagen des gewählten Modells) und schlägt Ersatz vor, ohne ihn einzutragen.

### 4.6 Bekannte Grenzen

- Die Suchverfahren sind begrenzte Heuristiken ohne Optimalitätsgarantie; die Rotation tauscht nur vollständige Blöcke.
- Eine vollständige arbeitszeitrechtliche Prüfung (Pausen, Höchstarbeitszeit, Feiertage, Tarifregeln) ist nicht Bestandteil des Systems.
- Die Sollstunden-Gutschrift bei Urlaub, Fortbildung und Elternzeit ist rechtlich noch nicht festgelegt und wird nicht zusätzlich abgezogen.
- Das Monitoring-Diagramm „Dienststunden pro Woche“ berücksichtigt Mitglieder mit Teamleitungsrolle nicht, auch wenn sie im Blockmodell planen.

---

## 5. Benachrichtigungen (ntfy)

**Zweck:** Teamnachrichten auf Smartphones, ohne E-Mail-Infrastruktur.

**Ereignisse:** Änderung des Monatsstatus, Entscheidung über einen Frei-Antrag, Umsetzung eines Tauschs.

**Architektur** (`NtfyNotificationService`):

1. Der Fachvorgang wird zuerst vollständig gespeichert.
2. Die Nachricht wird in `ntfy_notifications` als `ausstehend` abgelegt. Gelingt das nicht, erhält die Oberfläche einen ausdrücklichen Hinweis.
3. Der Versand erfolgt synchron per HTTPS-POST an `base_url/topic` (cURL mit aktiver Zertifikatsprüfung, ersatzweise PHP-Streams; Timeouts 8 s Verbindung, 15 s gesamt).
4. Bei HTTP 2xx wird der Status `versendet` gesetzt und der Nachrichtentext gelöscht. Sonst Status `fehlgeschlagen` mit kurzer Fehlerursache; die Nachricht bleibt für einen manuellen Wiederholungsversand erhalten.
5. Die Teamleitung sieht nur nicht erfolgreich versendete Nachrichten (Status, Versuche, Fehler) und kann den Versand erneut anstoßen.

**Anforderungen:**

- **Datensparsamkeit:** Nachrichten enthalten nur Vorname, Datum und Ereignisart, keine Gründe, Abwesenheitsdaten oder Stunden.
- **Konfiguration nur lokal** in `config.local.php`: `enabled`, `base_url` (nur `https://`), je Team-ID ein privater Topic (`[A-Za-z0-9_-]{1,128}`) und ein optionaler Token. Zugangsdaten stehen nie in der Datenbank, in Git oder in Logs. Fehlende oder ungültige Konfiguration führt zum Status „Nicht konfiguriert“.
- **Vertrauensgrenze:** Der ntfy-Server und jeder Abonnent des Topics können die Nachrichten lesen. Der Topic ist ein Geheimnis; sensible Inhalte gehören nicht in Nachrichten.
- Ntfy ist ein Hinweiskanal ohne Lesebestätigung und kein Nachweis der Zustellung. Verbindliche Informationen stehen im Dienstplan.
- Ein Ausfall des Dienstes darf keinen Fachvorgang verhindern oder zurückrollen.

---

## 6. Sicherheitsanforderungen

### 6.1 Zu schützende Werte und Bedrohungen

Zu schützen sind Kontodaten, Namen und Kontaktdaten, Dienstpläne, Abwesenheiten, Frei-Anträge, Tausche, Vertragsstunden, interne Teamleitungsnotizen, Audit-Ereignisse, Sitzungen, Zugangsdaten und ntfy-Topics.

| Bedrohung | Gegenmaßnahmen |
|---|---|
| Externer Internetangreifer | HTTPS, sichere Sitzungen, Eingabevalidierung, Prepared Statements, CSRF-Schutz, Sicherheitsheader, Rate-Limiting |
| Gestohlene Datenbankkopie | Zugriffsbeschränkung, verschlüsselte Datenträger und Backups beim Hoster; Feldverschlüsselung bei begründetem Bedarf prüfen |
| Unberechtigter Benutzer | serverseitige Rollen-, Team- und Objektprüfung bei jeder Aktion |
| Missbrauch durch Teamleitung | teambezogene Rechte, Protokollierung, begründete Zugriffe |
| Kompromittiertes Endgerät | Gerätesperre, aktuelle Browser, begrenzte Sitzungen, Abmelden |
| Missbrauch der technischen Administration | getrennte Konten, minimale Rechte, Geheimnisverwaltung, Protokollierung |
| Manipulation von Audit-Daten | unabhängige Sicherung bzw. externe Ablage (noch offen) |
| Abgreifen von ntfy-Nachrichten | privater Topic, optionaler Token, Datensparsamkeit, HTTPS |

### 6.2 Verschlüsselung und Datenhaltung

- Alle Verbindungen nur über HTTPS. Passwörter werden mit Argon2id gehasht und nie im Klartext gespeichert; es gibt keinen unsicheren Hash-Fallback.
- Geheimnisse und Datenbankzugangsdaten liegen außerhalb des Webroots oder in Umgebungsvariablen, nie im Repository. Der Datenbankbenutzer erhält nur notwendige Rechte.
- Datenbank- und Backup-Schutz auf Infrastrukturebene ist mit dem Hoster zu klären und nachzuweisen. Zusätzliche Feldverschlüsselung ist derzeit nicht umgesetzt und müsste mit Planung, Berechtigungen und Wiederherstellung vereinbar sein.
- Die Anwendung verspricht nicht, dass der Hoster keinen Klartextzugriff hätte.

### 6.3 Anmeldung und Sitzungen

Umgesetzt: Argon2id, serverseitige Sitzungen, Sitzungsregeneration nach Anmeldung, CSRF-Token für alle schreibenden Aufrufe, generische Anmeldefehler, Sicherheitsheader, Mindestlänge 14 Zeichen, erzwungener Passwortwechsel bei Initial-/temporären Passwörtern. Für die Ersteinrichtung gelten zusätzlich HTTPS-Pflicht, Installationsschlüssel (Vergleich mit konstanter Laufzeit, mindestens 64 Zeichen, nach Einrichtung zu entfernen), CSRF und ein MySQL-Advisory-Lock.

Für Browser-Sitzungen gelten weiterhin die serverseitigen Sitzungs- und CSRF-Regeln. Die native App verwendet einen getrennten Tokenfluss: kurzlebige Access-Tokens (15 Minuten) nur im Arbeitsspeicher, gehashte Refresh-Tokens in der Datenbank, Rotation bei jeder Verwendung und eine absolute Token-Familiengrenze von 90 Tagen. Refresh-Tokens können optional biometrisch geschützt oder ohne Biometrie im Betriebssystem-Schlüsselspeicher gespeichert werden; ohne diese Auswahl bleibt der Refresh-Token nur im Arbeitsspeicher. Passwortänderung und Teamleitungs-Passwortreset widerrufen alle bestehenden nativen Tokens des Kontos. Die Geräteinstallation bleibt dabei registriert; ein erneuter Login nach Passwortprüfung ist möglich. Ein ausdrücklicher Gerätewiderruf bleibt dagegen dauerhaft wirksam.

### 6.4 Login-Rate-Limiting

Datenbankgestützt, ohne Redis. Alle Zähler verwenden ein 15-Minuten-Fenster und speichern ausschließlich gehashte Bucket-Kennungen:

- Login: höchstens 30 Fehlversuche je Quellnetz, 10 je Konto+Quellnetz und 20 je Konto unabhängig vom Quellnetz.
- IPv4 wird als /32, IPv6 als /64 zusammengefasst. Ein Wechsel der IPv6-Interface-ID innerhalb desselben /64 umgeht das Netzlimit daher nicht.
- Mobile Refresh-Aufrufe: höchstens 60 Fehlversuche je Quellnetz und 10 je gehashtem Refresh-Token.
- Aktuelle-Passwort-Bestätigung in `change-password` und `update-profile`: höchstens 10 je Benutzerkonto und zusätzlich 20 je Benutzerkonto+Quellnetz. Beide Endpunkte teilen die Zähler.
- Bei Überschreitung HTTP 429 mit `Retry-After`; erfolgreiche Passwortbestätigung löscht die beiden zugehörigen Passwortzähler. Ein erfolgreicher Login löscht nur den Konto+Netz-Zähler, nicht den kontoweiten Zähler.
- IP-Adressen und Kontokennungen werden nicht im Klartext in der Rate-Limit-Tabelle gespeichert.

Für die Quell-IP wird standardmäßig `REMOTE_ADDR` verwendet. `X-Forwarded-For` wird nur ausgewertet, wenn die direkte Gegenstelle in `mobile.trusted_proxies` ausdrücklich als vertrauenswürdiger Proxy konfiguriert ist. Diese Liste bleibt bis zur Bestätigung der tatsächlichen Manitu-Proxy-Konfiguration leer. Wenn Manitu eine gemeinsame Proxy-IP als `REMOTE_ADDR` liefert, kann das IP-Netzlimit mehrere Besucher gemeinsam betreffen; das muss auf dem konkreten Hosting geprüft werden.

Automatisierte Regressionstests decken IPv6-/64-Normalisierung, Kontotrennung, Refresh-Limits sowie die gemeinsamen Passwortbestätigungszähler beider Endpunkte ab. Die Prüfung auf der konkreten Hosting-/MariaDB-Version bleibt zusätzlich erforderlich.

### 6.5 Rollen-, Team- und Objektberechtigungen

Jede fachliche API-Aktion prüft serverseitig:

1. Sitzung gültig und globales Konto aktiv?
2. Aktives Mitglied des angefragten Teams (und Team aktiv)?
3. Erforderliche Rolle in genau diesem Team (`TeamService::hasRole()` prüft Konto, Team und Rolle)?
4. Gehört das Objekt zu diesem Team?
5. Gehört ein persönlicher Antrag oder Tausch dem Benutzer, oder liegt eine zulässige Teamleitungsaktion vor?
6. Ist die Aktion im aktuellen Status des Objekts zulässig?

IDs, ausgeblendete Schaltflächen und Clientprüfungen sind kein Berechtigungsnachweis. Daraus folgt unter anderem:

- **Globales Konto vs. Mitgliedschaft:** Konto und Passwort sind global, Rollen und Aktivstatus teambezogen. Aktivieren oder Deaktivieren wirkt nur auf `team_memberships.is_active`. Ein Passwort-Reset durch die Teamleitung betrifft das globale Konto und wird protokolliert.
- **Letzte Teamleitung:** Deaktivierung und Entfernung laufen unter Sperre der Teamzeile; die letzte aktive Teamleitung kann nicht entfernt werden.
- **Beschäftigtenrolle:** Dienstzuweisungen, Abwesenheiten, Poolübernahme und Tauschbeteiligung setzen eine aktive Mitarbeiterrolle voraus. Tauschaktionen prüfen Mitgliedschaft und Rolle beider Beteiligten erneut; Statusänderungen sind im UPDATE nochmals auf die Team-ID begrenzt.
- **Jahresplanung:** Vorschau, Übernahme, Rotationsplätze, Konfliktprüfung und ntfy-Status sind ausschließlich der Teamleitung des betroffenen Teams erlaubt. Die Auswahl `employee_ids` wird gegen die berechtigten Mitglieder des Teams geprüft. Die Übernahme ist an die Prüfkennung gebunden, läuft unter Sperre der Teamzeile und überschreibt keine Dienste. Ein Modellwechsel durch die Übernahme ist nur ohne vorhandene Dienste möglich und wird protokolliert.
- **Abwesenheiten:** Die gemeinsame Kalenderansicht zeigt nur „Abwesend“; Grund und Notiz sind Teamleitungsdaten.

### 6.6 Teamleitungszugriff auf sensible Daten

Teamleitungen dürfen sensible Informationen nur im Rahmen ihrer Aufgaben und nur für Teams abrufen, in denen sie die Rolle besitzen. Für besonders sensible Daten sind zweckgebundener Zugriff, enger Datenumfang, Protokollierung, Begründung und gegebenenfalls erneute Authentifizierung vorzusehen. Funktionen für begründete Einzelzugriffe und automatische Benachrichtigung Betroffener sind noch nicht vollständig umgesetzt. Im Entwicklungsstand dürfen keine echten Gesundheitsdaten erfasst werden.

### 6.7 Audit, Backup und Wiederherstellung

Audit-Ereignisse liegen in der Anwendungsdatenbank und sind deshalb nicht manipulationsgeschützt, kein revisionssicherer Nachweis. Vor Produktivbetrieb erforderlich: unabhängige oder manipulationserschwerte Sicherung sicherheitsrelevanter Ereignisse, dokumentierte Sicherungszyklen, getrennte und zugriffsgeschützte Ablage, verschlüsselte Backups, regelmäßige Wiederherstellungstests sowie festgelegte Aufbewahrungs- und Löschfristen.

### 6.8 Native Smartphone-Apps

Die Android-App nutzt dieselbe PHP-API und dieselben serverseitigen Berechtigungen wie der Browser; die iOS-Plattform ist vorbereitet, aber noch nicht auf einem Gerät abgenommen. Die native Anmeldung ist vom Browser-Cookie-/CSRF-Flow getrennt. Access-Tokens bleiben im Arbeitsspeicher, Refresh-Tokens werden gehasht gespeichert und bei jeder Verwendung rotiert. Ein Refresh-Replay widerruft alle Tokens der betroffenen Installation und wird auditiert, sperrt aber nicht dauerhaft die Installationskennung. Nur ein ausdrücklicher Gerätewiderruf setzt den globalen Gerätestatus dauerhaft. Teamleitungen können Geräte zusätzlich nur für das eigene Team sperren oder widerrufen; diese Prüfung erfolgt serverseitig.

Die Geräteverwaltung erfolgt über die Web-Kontoeinstellungen bzw. die Team-Verwaltungsseite. Die native App unterstützt persönliche und Teamkalender, Frei-Anträge, kalenderbasierte Diensttausche, persönlichen iCal-Export, Team-iCal-Export ausschließlich für Teamleitungen sowie das Teilen einzelner Dienste als Text, Bild oder PDF. Temporäre Teilen-Dateien werden nach dem Teilen und beim Logout aus dem Cache entfernt.

Die Token-Tabellen werden ohne Cronjob durch reguläre API-Aufrufe höchstens einmal täglich in begrenzten Paketen bereinigt. Refresh-Token-Zeilen bleiben bis zum Ablauf ihrer Token-Familie erhalten, damit die Replay-Erkennung nicht verloren geht. Die mobile HTML-Einstiegsseite besitzt eine CSP; Inline-Skripte bleiben gesperrt, Inline-Style-Attribute sind für dynamische Kalenderfarben freigegeben.

### 6.9 Datenschutz

Verarbeitet werden Beschäftigtendaten (Namen, Dienste, Abwesenheiten, Vertragsstunden). Vor Produktivbetrieb sind Rechtsgrundlage, Informationspflichten, Aufbewahrung, Löschung, Zugriffsorganisation und gegebenenfalls Beteiligung der Interessenvertretung zu klären. Daten bleiben bis dahin synthetisch.

---

## 7. Tests und Qualitätssicherung

GitHub Actions (`.github/workflows/tests.yml`) führt Syntax- und Projektprüfungen, JavaScript-Tests, PHP-Regressionstests und MySQL-8-Integrationstests aus.

| Test | Gegenstand |
|---|---|
| `npm test` (`tests/domain.test.js`) | JavaScript-Domänenlogik |
| `tests/year-planning-rules.php` | Rotationsmatrix, alle ND-WE-Nächte, Ruhetage je Modell |
| `tests/block-planning-rules.php`, `tests/block-roster-generator.php` | Blockregeln und Generator |
| `tests/authorization.php` | zentrale Rollenentscheidung (SQLite) |
| `tests/authorization-mysql.php` | echte Service-Aufrufe mit `schema.sql`: teamübergreifende Zugriffe bei Frei-Anträgen, Tauschen, Abwesenheiten, Pool |
| `tests/api-authorization.php` | HTTP-Anfragen gegen den echten API-Einstieg: nicht angemeldet, fremde Team-IDs, Rollenunterschiede, sofortiger Entzug |
| `tests/concurrency-team-membership.php` | zwei Mehrprozess-Tests: parallele Deaktivierung/Entfernung der letzten Teamleitung |
| `tests/year-planning-models.php` | Rotation, Block, Pool; Mitarbeiterauswahl; Übernahme mit Modellwechsel und Audit; Sperre bei vorhandenen Diensten; modellabhängige Konfliktprüfung |

Die Tests sind gezielte Szenarien. Sie ersetzen weder eine vollständige Prüfung aller API-Routen und Grenzfälle noch eine unabhängige Sicherheitsabnahme noch einen Test auf der konkreten Hosting-/MariaDB-Version. Tests verwenden ausschließlich synthetische Daten. Der Modelltest legt eigene Teams an und läuft in der CI zuletzt.

---

## 8. Freigabekriterien und offene Entscheidungen

**Vor produktiver Nutzung echter Beschäftigtendaten mindestens erforderlich:**

1. vollständige Rollen- und Objektberechtigungsprüfung aller API-Aktionen mit Negativtests;
2. Rate-Limit-Regressionstests sind vorhanden; Grenz-/Lasttests und Prüfung auf der konkreten Hosting-/MariaDB-Version bleiben erforderlich;
3. Passwort-Reset und nativen Tokenwiderruf auf dem konkreten Hosting testen und in den vollständigen Sicherheitsreview einbeziehen;
4. unabhängige Audit-Sicherung und vorgesehene Benachrichtigungen;
5. nachgewiesene Backup- und Wiederherstellungsfähigkeit;
6. Prüfung von AVV, TOM und Hostingbedingungen;
7. Bewertung der ntfy-Nutzung (Datenschutz, eigener Server oder öffentlicher Dienst, Topic-Verwaltung);
8. unabhängiger Sicherheitsreview;
9. Datenschutzprüfung einschließlich Informationspflichten, Aufbewahrung und Löschung.

**Offene fachliche und technische Entscheidungen:**

1. Regeln für Pausen, Ruhezeiten, Höchstarbeitszeiten und Feiertage;
2. verbindliche Monatsstundenberechnung bei Teilzeit, Ein- und Austritt und Abwesenheiten (inklusive Gutschrift bei Urlaub, Fortbildung, Elternzeit);
3. Anzahl und Vorlaufzeit persönlicher Blocktage;
4. Genehmigungs- und Abbildungsregeln für Urlaub und Fortbildung;
5. vollständige Veröffentlichung und Benachrichtigung (E-Mail, persönliche Push);
6. externes Arbeitszeitkonto und Erfassung tatsächlicher Nachtbereitschaftseinsätze;
7. Backup-, Wiederherstellungs- und Speicherschutzkonzept;
8. Aufbewahrungsfristen und Löschung;
9. iOS-Plattformprojekt, Geräteabnahme und Prüfung der nativen Sicherheitsrandfälle;
10. Behandlung der Teamleitung im Monitoring-Diagramm „Dienststunden pro Woche“ bei Blockplanung.

---

## 9. Referenzen

- OWASP Password Storage Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html
- OWASP Session Management Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
- OWASP Authorization Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html
- OWASP Logging Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html
- PHP `password_hash()`: https://www.php.net/manual/en/function.password-hash.php
- ntfy-Dokumentation: https://docs.ntfy.sh/
