# Sicherheitsarchitektur – Dienstplanung

**Geltungsbereich:** Browseranwendung mit PHP-Backend und MySQL/MariaDB bei Manitu; SQLite als unterstützte Entwicklungsvariante; spätere native Android- und iOS-Clients  
**Stand:** 12.12.2026  
**Status:** Entwicklungs- und Working-Modell; noch keine Produktivfreigabe

## 1. Verbindliches Vertrauens- und Betriebsmodell

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter betrachtet. Vor Produktivbetrieb sind insbesondere die Vereinbarung zur Auftragsverarbeitung (AVV) nach Art. 28 DSGVO, die technischen und organisatorischen Maßnahmen (TOM), Hostingbedingungen, Unterauftragnehmer, Speicherorte sowie Backup- und Löschregelungen zu prüfen.

Eine AVV oder ein deutscher Serverstandort allein beweist keine vollständige DSGVO-Konformität. Die konkrete Verarbeitung, Rechtsgrundlage, Informationspflichten, Aufbewahrung und Zugriffsorganisation müssen ebenfalls geprüft werden.

**Nicht Projektziel:** Eine Ende-zu-Ende-Verschlüsselung, die Manitu technisch vom Klartext ausschließt. Die PHP-Anwendung darf fachliche Daten serverseitig verarbeiten, damit Berechtigungen, Dienstplanregeln und Validierungen zentral durchgesetzt werden können. Der Hosting-Anbieter gehört damit ausdrücklich zur Vertrauenskette.

## 2. Plattformarchitektur

- Browser: vollständiger, installationsfreier Zugang; bleibt der primäre Zugang.
- Android und iOS: native Apps als spätere Clients.
- Windows: Browserzugang; keine EXE und keine installierbare Desktop-Anwendung.
- Alle Clients verwenden dieselbe PHP-API, dieselben Benutzerkonten, Rollen und die zentrale MySQL-Datenbank.
- Fachliche Regeln und Berechtigungsentscheidungen liegen im PHP-Backend. Die Clientoberfläche ist keine Sicherheitsgrenze.

Die Smartphone-Apps dürfen keine abweichenden Berechtigungsregeln oder eine zweite Fachlogik erhalten. API-Authentifizierung und Sitzungskonzept müssen für Browser und native Clients geeignet sein; die konkrete Token-/Sitzungslösung wird vor der App-Implementierung festgelegt.

## 3. Zu schützende Werte und Risiken

Zu schützen sind Kontodaten, Namen und Kontaktdaten, Dienstpläne, Abwesenheiten, Frei-Anträge, Tausche, Vertragsstunden, interne Teamleitungsnotizen, Audit-Ereignisse, Sitzungen und Zugangsdaten.

| Bedrohung | Gegenmaßnahmen |
|---|---|
| Externer Internetangreifer | HTTPS, sichere Sitzungen, Eingabevalidierung, Prepared Statements, CSRF-Schutz, CSP und Rate-Limiting |
| Gestohlene Datenbankkopie | Zugriffsbeschränkung, verschlüsselte Datenträger und Backups durch Hosting-/Backup-System; zusätzliche Feldverschlüsselung bei begründetem Bedarf prüfen |
| Unberechtigter Benutzer | Serverseitige Rollen-, Team- und Objektberechtigungen bei jeder API-Aktion |
| Missbrauch durch Teamleitung | Teambezogene Rechte, Protokollierung und begründete Zugriffe |
| Kompromittiertes Endgerät | Gerätesperre, aktuelle Browser-/App-Versionen, begrenzte Sitzungen und sichere lokale Speicherung |
| Missbrauch technischer Administration | Getrennte Konten, minimale Zugriffsrechte, sichere Geheimnisverwaltung und Protokollierung |
| Manipulation von Audit-Daten | unabhängige Sicherung bzw. externe Ablage und regelmäßige Kontrolle |

## 4. Verschlüsselung und Datenhaltung

- Sämtliche Verbindungen müssen HTTPS verwenden.
- Passwörter werden mit Argon2id gehasht, nicht im Klartext gespeichert.
- Datenbank- und Backup-Schutz auf Infrastrukturebene ist mit dem Hoster zu klären und nachzuweisen.
- Geheimnisse und Datenbankzugangsdaten liegen außerhalb des Webroots und nicht im Git-Repository.
- Der Datenbankbenutzer erhält nur notwendige Rechte.
- Für besonders sensible Felder kann zusätzliche anwendungsseitige Verschlüsselung geprüft werden. Sie muss mit Suche, Dienstplanung, Berechtigungen und Wiederherstellung vereinbar sein und ist derzeit nicht pauschal als umgesetzt anzusehen.

Die serverseitige Verarbeitung fachlicher Daten ist eine bewusste Architekturentscheidung. Die Anwendung verspricht nicht, dass der Hosting-Anbieter technisch keinen Klartextzugriff haben könnte.

## 5. Anmeldung und Sitzungen

Vorhanden sind Argon2id-Passwort-Hashing, serverseitige Sitzungen, Sitzungsregeneration nach Anmeldung, CSRF-Schutz für schreibende API-Aufrufe und grundlegende Sicherheitsheader.

Für alle Clients gelten eindeutige persönliche Konten, generische Anmeldefehler, sichere Sitzungs- bzw. Tokenverwaltung, begrenzte Gültigkeit, Widerrufsmöglichkeit, erneute Authentifizierung für sensible Aktionen und sichere Abmeldung.

Für native Apps ist vor Implementierung ein geeignetes API-Authentifizierungsverfahren festzulegen. Langzeitgeheimnisse dürfen nicht ungeschützt in der App oder im Klartextspeicher liegen.

## 6. Login-Rate-Limiting

Die Login-Route verwendet datenbankgestütztes Rate-Limiting, das ohne Redis auf PHP-/MySQL-Shared-Hosting funktioniert:

- höchstens 10 fehlgeschlagene Versuche je Konto-/IP-Kombination innerhalb von 15 Minuten;
- höchstens 30 fehlgeschlagene Versuche je IP-Adresse innerhalb von 15 Minuten;
- bei Überschreitung HTTP 429 mit `Retry-After`;
- keine dauerhafte Kontosperre;
- gespeicherte Kennungen sind SHA-256-pseudonymisiert; rohe E-Mail-Adressen und IP-Adressen werden nicht in der Rate-Limit-Tabelle abgelegt;
- ein erfolgreicher Login löscht nur den Konto-/IP-Zähler, nicht den gemeinsamen IP-Zähler;
- ausgewertet wird `REMOTE_ADDR`; `X-Forwarded-For` wird ohne ausdrücklich konfigurierte vertrauenswürdige Proxy-Kette nicht verwendet.

Die Tabelle für das Login-Rate-Limiting ist Bestandteil der vollständigen aktuellen MySQL-/MariaDB- und SQLite-Schemata. Diese Schemata sind nur für neue, leere Datenbanken bestimmt; sie dürfen nicht über eine bestehende Datenbank importiert werden. Für die bestehende Manitu-Working-Datenbank sind keine alten Einzelmigrationen auszuführen, sofern keine gesonderte Update-Anweisung dies ausdrücklich vorsieht.

Die Implementierung wird in der CI mit einer MySQL-8-Datenbank getestet. Ergänzend bestehen HTTP-Integrationstests für die API-Berechtigungen und Parallelzugriffstests für kritische Teamleitungsänderungen. Die Tests decken gezielte Szenarien ab, ersetzen aber keine vollständige Prüfung aller API-Routen oder eine unabhängige Sicherheitsabnahme.

## 7. Rollen-, Team- und Objektberechtigungen

Jede fachliche API-Aktion muss serverseitig prüfen:
1. Ist die Sitzung gültig und das globale Benutzerkonto aktiv?
2. Ist der Benutzer aktives Mitglied des angefragten Teams?
3. Besitzt er die erforderliche Rolle in genau diesem Team?
4. Gehört das angefragte Objekt zu diesem Team?
5. Gehört ein persönlicher Antrag/Tausch dem angemeldeten Benutzer oder liegt eine zulässige Teamleitungsaktion vor?
6. Ist die Aktion im aktuellen Status des Objekts zulässig?

IDs, ausgeblendete Schaltflächen oder clientseitige Prüfungen sind kein Berechtigungsnachweis.

### Globales Konto und teambezogene Mitgliedschaft

- Benutzerkonto und Passwort sind global und gelten für alle Teams.
- Rollen und Mitgliedschaftsstatus sind teambezogen.
- Aktivieren/Deaktivieren betrifft nur die Mitgliedschaft im ausgewählten Team.
- Ein Passwort-Reset durch eine Teamleitung betrifft ausdrücklich das globale Benutzerkonto und muss vor Ausführung angezeigt und protokolliert werden.

### Bereits behobener Fehler

Im aktuellen Entwicklungsstand wurde ein Fehler korrigiert, bei dem die Deaktivierung eines Teammitglieds das globale Benutzerkonto deaktivierte. Die Funktion arbeitet nun auf `team_memberships.is_active`, prüft die letzte aktive Teamleitung innerhalb des ausgewählten Teams und lässt deaktivierte Mitgliedschaften zur Reaktivierung sichtbar.

Die erste vollständige Routeninventur umfasst sämtliche fachlichen Endpunkte unter `/api/v1/team/*`. Die Rollenprüfung erfolgt über `TeamService::hasRole()`; diese prüft nun zusätzlich das globale Benutzerkonto und den Aktivstatus des Teams. Die Objektzugriffe in den Services wurden anhand ihrer SQL-Abfragen geprüft und teambezogene Bedingungen bei Änderungen ergänzt.

Zusätzlich wurden Dienstzuweisungen und Abwesenheiten auf aktive Beschäftigtenrollen begrenzt. Tauschaktionen prüfen die aktive Teammitgliedschaft und Beschäftigtenrolle beider Beteiligten erneut; Statusänderungen an Tauschangeboten sind auch im UPDATE nochmals auf die Team-ID begrenzt. Teammitglied-Deaktivierung und -Entfernung sperren das Team während der Prüfung, damit parallele Änderungen nicht alle Teamleitungen entfernen können.

Automatisierte SQLite-Tests prüfen die zentrale Rollenentscheidung für aktive/inaktive Konten, Mitgliedschaften, Teams und Rollen. Ergänzend führt die CI jetzt das vollständige `database/schema.sql` in einer frischen MySQL-8-Datenbank aus und testet reale Service-Operationen: teamübergreifende Frei-Anträge, Tauschangebote, Abwesenheiten sowie Poolübernahme, -zuweisung und -freigabe. Die Tests prüfen außerdem, dass eine Pool-Selbstübernahme eine aktive Beschäftigtenrolle verlangt. Zusätzlich startet `tests/api-authorization.php` den echten PHP-API-Einstieg in einem lokalen Testserver und führt HTTP-Anfragen mit Login, Sitzungs-Cookies und CSRF-Token aus. Geprüft werden nicht angemeldete Zugriffe, Lesen und Schreiben über fremde Team-IDs, Rollenunterschiede zwischen Teamleitung und Beschäftigten sowie der sofortige Entzug bei deaktivierter Mitgliedschaft oder deaktiviertem Benutzerkonto. Diese Tests belegen die geprüften API-Pfade; sie sind keine vollständige Sicherheitsabnahme aller API-Routen. Ergänzend führt `tests/concurrency-team-membership.php` zwei echte Mehrprozess-Tests gegen MySQL aus: Während eine Verbindung die Teamzeile sperrt und eine Teamleitung deaktiviert bzw. entfernt, wartet eine zweite Verbindung mit einer konkurrierenden Änderung. Nach Freigabe der Sperre muss der zweite Vorgang den aktualisierten Zustand lesen und die Entfernung der letzten aktiven Teamleitung ablehnen. Damit wird die Serialisierung durch `SELECT ... FOR UPDATE` für diese beiden Abläufe gezielt geprüft. Die Tests ersetzen keine vollständige Parallelitätsanalyse aller Datenbankoperationen. MariaDB-/Manitu-Integration bleibt ein zusätzlicher Prüfschritt.

## 8. Teamleitungszugriff auf sensible Mitarbeiterdaten

Teamleitungen dürfen erforderliche Informationen nur im Rahmen ihrer Aufgaben und für Teams abrufen, in denen sie die entsprechende Rolle besitzen. Für besonders sensible Daten sind zweckgebundener Zugriff, enger Datenumfang, nachvollziehbare Protokollierung, Begründung und gegebenenfalls erneute Authentifizierung vorzusehen. Benachrichtigungen betroffener Mitarbeiter sind entsprechend der fachlichen und rechtlichen Vorgaben umzusetzen.

Die konkrete Funktion für begründete Einzelzugriffe und automatische Benachrichtigungen ist noch nicht vollständig umgesetzt.

## 9. Audit, Backups und Wiederherstellung

Audit-Ereignisse liegen derzeit in derselben MySQL-Datenbank wie die Anwendung. Sie sind deshalb nicht manipulationsgeschützt und kein revisionssicherer Nachweis.

Vor Produktivbetrieb erforderlich sind unabhängige oder manipulationserschwerte Sicherung sicherheitsrelevanter Ereignisse, dokumentierte Backup-Zyklen, getrennte zugriffsgeschützte Ablage, verschlüsselte Backups, regelmäßige Wiederherstellungstests sowie fachlich und rechtlich festgelegte Aufbewahrungs- und Löschfristen.

## 10. Sicherheitsanforderungen für native Smartphone-Apps

Die späteren Android- und iOS-Apps verwenden dieselbe API und dieselben serverseitigen Berechtigungen wie der Browser. Zusätzlich umzusetzen sind sichere Speicherung von Sitzungstokens im Betriebssystem-Schlüsselspeicher, TLS-Zertifikatsprüfung, kontrollierte App-Updates, unterstützte Mindestversionen und serverseitiger Sitzungswiderruf bei Geräteverlust. Fachliche Berechtigungslogik darf nicht ausschließlich in der App liegen.

Es wird keine Windows-EXE und keine installierbare Desktop-Anwendung geben.

## 11. Freigabekriterien

Vor produktiver Nutzung echter Beschäftigtendaten sind mindestens erforderlich:
1. vollständige Rollen- und Objektberechtigungsprüfung mit Negativtests;
2. Erweiterung der Rate-Limit-Tests um weitere Grenz- und Lastfälle sowie Prüfung auf der konkreten Manitu-/MariaDB-Version;
3. Prüfung des sicheren Passwort-Reset- und Sitzungswiderrufs;
4. unabhängige Audit-Sicherung und vorgesehene Benachrichtigungen;
5. nachgewiesene Backup- und Wiederherstellungsfähigkeit;
6. Prüfung von AVV, TOM und Hostingbedingungen;
7. unabhängiger Sicherheitsreview;
8. Datenschutzprüfung einschließlich Informationspflichten, Aufbewahrung und Löschung.

## 12. Technische Referenzen

- OWASP Password Storage Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html
- OWASP Session Management Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
- OWASP Authorization Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html
- OWASP Logging Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html
- PHP password_hash(): https://www.php.net/manual/en/function.password-hash.php

**Freigabestatus:** Entwicklungsstand. Vorhandene Schutzmaßnahmen und CI-Prüfungen stellen keine vollständige Sicherheitsabnahme oder Produktivfreigabe dar.
