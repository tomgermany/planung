# Sicherheitsarchitektur – Dienstplanung

**Geltungsbereich:** Browseranwendung mit PHP-Backend und MySQL bei Manitu; spätere native Android- und iOS-Clients  
**Stand:** 08.12.2026  
**Status:** Sicherheitsarbeiten auf Branch `sicherheit`; noch keine Produktivfreigabe

## 1. Verbindliches Vertrauens- und Betriebsmodell

Manitu wird als vertrauenswürdiger, vertraglich gebundener Hosting-Anbieter behandelt. Vor produktivem Einsatz sind insbesondere zu prüfen und abzuschließen:

- Vereinbarung zur Auftragsverarbeitung (AVV) nach Art. 28 DSGVO;
- technische und organisatorische Maßnahmen (TOM) des Anbieters;
- Hosting-Vertrag, Unterauftragnehmer, Speicher- und Verarbeitungsorte;
- Backup-, Lösch- und Wiederherstellungsregelungen;
- eigene Verantwortlichkeiten des Betreibers für Benutzerkonten, Berechtigungen, Endgeräte und Datenexporte.

Eine AVV oder ein deutscher Serverstandort allein beweist keine vollständige DSGVO-Konformität. Die konkrete Verarbeitung, Rechtsgrundlage, Informationspflichten, Aufbewahrung und Zugriffsorganisation müssen ebenfalls geprüft werden.

**Nicht Projektziel:** Eine Ende-zu-Ende-Verschlüsselung, die Manitu technisch vom Klartext ausschließt. Die PHP-Anwendung darf fachliche Daten serverseitig verarbeiten, damit Berechtigungen, Dienstplanregeln und Validierungen zentral durchgesetzt werden können. Der Hosting-Anbieter gehört damit ausdrücklich zur Vertrauenskette.

Das ist keine Freigabe für beliebige Zugriffe: Mitarbeitende, Teamleitungen und technische Administratoren erhalten nur die jeweils erforderlichen Rechte. Zugriffe auf besonders schützenswerte Mitarbeiterdaten müssen begrenzt, begründet und nachvollziehbar sein.

## 2. Plattformarchitektur

- Browser: vollständiger, installationsfreier Zugang; bleibt der primäre Zugang.
- Android und iOS: native Apps als spätere Clients.
- Windows: Browserzugang; keine EXE und keine installierbare Desktop-Anwendung.
- Alle Clients verwenden dieselbe PHP-API, dieselben Benutzerkonten, dieselben Rollen und dieselbe zentrale MySQL-Datenbank.
- Fachliche Regeln und Berechtigungsentscheidungen liegen im PHP-Backend. Die Clientoberfläche ist keine Sicherheitsgrenze.

Die Smartphone-Apps dürfen keine abweichenden Berechtigungsregeln oder eine zweite Fachlogik erhalten. API-Authentifizierung und Sitzungskonzept müssen für Browser und native Clients geeignet sein; die konkrete Token-/Sitzungslösung wird vor der App-Implementierung festgelegt.

## 3. Zu schützende Werte und Risiken

Zu schützen sind insbesondere Kontodaten, Namen und Kontaktdaten, Dienstpläne, Abwesenheiten, Frei-Anträge, Tausche, Vertragsstunden, interne Teamleitungsnotizen, Audit-Ereignisse, Sitzungen und Zugangsdaten.

| Bedrohung | Vorgesehene bzw. vorhandene Gegenmaßnahmen |
|---|---|
| Externer Internetangreifer | HTTPS, sichere Sitzungen, Eingabevalidierung, Prepared Statements, CSRF-Schutz, CSP, Rate-Limiting |
| Gestohlene Datenbankkopie | Zugriffsbeschränkung, verschlüsselte Datenträger und Backups durch Hosting/Backup-System, zusätzliche Verschlüsselung sensibler Felder bei begründetem Bedarf |
| Unberechtigter Benutzer | Serverseitige Rollen-, Team- und Objektberechtigungen bei jeder API-Aktion |
| Missbrauch durch Teamleitung | Teambezogene Rechte, globale Kontofunktionen ausdrücklich kennzeichnen, Auditierung und begründete Zugriffe |
| Kompromittiertes Endgerät | Gerätesperre, aktuelle Browser/App-Versionen, kurze Sitzungen, sichere lokale Speicherung und Logout |
| Missbrauch technischer Administration | Getrennte Konten, minimale Zugriffsrechte, sichere Geheimnisverwaltung, Protokollierung |
| Manipulation von Audit-Daten | unabhängige Sicherung bzw. externe Ablage und regelmäßige Kontrolle |

## 4. Verschlüsselung und Datenhaltung

- Sämtliche Verbindungen müssen HTTPS verwenden.
- Passwörter werden nicht im Klartext gespeichert, sondern mit Argon2id gehasht.
- Datenbank- und Backup-Schutz auf Infrastrukturebene ist mit dem Hoster zu klären und nachzuweisen.
- Geheimnisse und Datenbankzugangsdaten liegen außerhalb des Webroots und nicht im Git-Repository.
- Der Datenbankbenutzer erhält nur die notwendigen Rechte.
- Für besonders sensible Felder kann zusätzlich eine anwendungsseitige Verschlüsselung geprüft werden. Sie muss mit Suche, Dienstplanung, Berechtigungen, Backups und Wiederherstellung vereinbar sein und ist derzeit nicht pauschal als umgesetzt anzusehen.

Die serverseitige Verarbeitung fachlicher Daten ist eine bewusste Architekturentscheidung. Die Anwendung verspricht nicht, dass der Hosting-Anbieter technisch keinen Klartextzugriff haben könnte.

## 5. Anmeldung und Sitzungen

Vorhanden sind Argon2id-Passwort-Hashing, serverseitige Sitzungen, Sitzungsregeneration nach Anmeldung, CSRF-Schutz für schreibende API-Aufrufe und grundlegende Sicherheitsheader.

Für alle Clients gelten:
- eindeutige persönliche Konten; keine geteilten Teamleiterkonten;
- generische Anmeldefehler;
- sichere Sitzungs- bzw. Tokenverwaltung;
- begrenzte Gültigkeit und Möglichkeit zum Widerruf;
- erneute Authentifizierung für besonders sensible Aktionen;
- sichere Abmeldung und Schutz vor Session-Fixation;
- keine Zugangsdaten oder Tokens in URLs oder Logs.

Für native Apps ist vor Implementierung ein geeignetes API-Authentifizierungsverfahren festzulegen. Langzeitgeheimnisse dürfen nicht ungeschützt in der App oder im Klartextspeicher liegen.

## 6. Login-Rate-Limiting (Branch `sicherheit`)

Die Login-Route verwendet datenbankgestütztes Rate-Limiting, das ohne Redis auf PHP-/MySQL-Shared-Hosting funktioniert:

- höchstens 10 fehlgeschlagene Versuche je Konto-/IP-Kombination innerhalb von 15 Minuten;
- höchstens 30 fehlgeschlagene Versuche je IP-Adresse innerhalb von 15 Minuten;
- bei Überschreitung HTTP 429 mit `Retry-After`;
- keine dauerhafte Kontosperre;
- gespeicherte Kennungen sind SHA-256-pseudonymisiert; rohe E-Mail-Adressen und IP-Adressen werden nicht in der Rate-Limit-Tabelle abgelegt;
- ein erfolgreicher Login löscht nur den Konto-/IP-Zähler, nicht den gemeinsamen IP-Zähler;
- ausgewertet wird `REMOTE_ADDR`; `X-Forwarded-For` wird ohne ausdrücklich konfigurierte vertrauenswürdige Proxy-Kette nicht verwendet.

Für bestehende Datenbanken muss einmalig `database/add-login-rate-limits.sql` ausgeführt werden. Neue Datenbanken erhalten die Tabelle über `database/schema.sql`.

Die Implementierung ist durch Syntax-/CI-Prüfungen geprüft, aber SQL-Verhalten, Parallelzugriffe und Grenzfälle benötigen noch Datenbank-Integrationstests. Rate-Limiting ist daher umgesetzt, aber noch nicht abschließend sicherheitsabgenommen.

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
- Das Aktivieren/Deaktivieren eines Mitglieds betrifft nur die Mitgliedschaft im ausgewählten Team.
- Ein Passwort-Reset durch eine Teamleitung betrifft ausdrücklich das globale Benutzerkonto und muss vor Ausführung entsprechend angezeigt und protokolliert werden.

### Bereits behobener Fehler

Im Branch `sicherheit` wurde ein Fehler korrigiert, bei dem die Deaktivierung eines Teammitglieds das globale Benutzerkonto deaktivierte. Die Funktion arbeitet nun auf `team_memberships.is_active`, prüft die letzte aktive Teamleitung innerhalb des ausgewählten Teams und lässt deaktivierte Mitgliedschaften zur Reaktivierung sichtbar.

Die systematische Prüfung aller API-Aktionen und automatisierte Negativtests sind noch nicht abgeschlossen.

## 8. Teamleitungszugriff auf sensible Mitarbeiterdaten

Teamleitungen dürfen erforderliche Informationen nur im Rahmen ihrer Aufgaben und für Teams abrufen, in denen sie die entsprechende Rolle besitzen. Für besonders sensible Daten sind vorzusehen:

- zweckgebundener Zugriff und möglichst enger Datenumfang;
- nachvollziehbare Protokollierung von Person, Team, Zeitpunkt und Aktion;
- Begründung und gegebenenfalls erneute Authentifizierung;
- Benachrichtigung betroffener Mitarbeiter, soweit fachlich und rechtlich vorgesehen;
- Schutz der Audit-Daten vor unbemerkter Veränderung.

Die konkrete Funktion für begründete Einzelzugriffe und automatische Benachrichtigungen ist noch nicht vollständig umgesetzt.

## 9. Audit, Backups und Wiederherstellung

Audit-Ereignisse liegen derzeit in derselben MySQL-Datenbank wie die Anwendung. Sie sind deshalb nicht manipulationsgeschützt und kein revisionssicherer Nachweis.

Vor Produktivbetrieb erforderlich:
- unabhängige oder manipulationserschwerte Sicherung sicherheitsrelevanter Ereignisse;
- dokumentierte Backup-Zyklen und Aufbewahrungsfristen;
- getrennte, zugriffsgeschützte Backup-Ablage;
- verschlüsselte Backups;
- regelmäßige Wiederherstellungstests;
- dokumentierte Prozesse für Datenkorrektur, Auskunft und Löschung.

## 10. Sicherheitsanforderungen für native Smartphone-Apps

Die späteren Android- und iOS-Apps verwenden dieselbe API und dieselben serverseitigen Berechtigungen wie der Browser.

Zusätzlich zu prüfen und umzusetzen:
- sichere Speicherung von Sitzungstokens im Betriebssystem-Schlüsselspeicher;
- Schutz vor Token-Auslesen und ungewollter Protokollierung;
- TLS-Zertifikatsprüfung ohne unsichere Ausnahmen;
- kontrollierte App-Updates und unterstützte Mindestversionen;
- Möglichkeit, verlorene Geräte bzw. Sitzungen serverseitig abzumelden;
- keine fachliche Berechtigungslogik ausschließlich in der App.

Es wird keine Windows-EXE und keine installierbare Desktop-Anwendung geben.

## 11. Freigabekriterien

Vor produktiver Nutzung echter Beschäftigtendaten sind mindestens erforderlich:
1. vollständige Rollen- und Objektberechtigungsprüfung mit Negativtests;
2. Datenbank-Integrationstests für Login-Rate-Limiting;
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

**Freigabestatus:** Entwicklungsstand. Die vorhandenen Schutzmaßnahmen und CI-Prüfungen stellen keine vollständige Sicherheitsabnahme oder Produktivfreigabe dar.
