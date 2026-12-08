# Sicherheitsarchitektur – Dienstplanung

**Status:** Zielkonzept und Bedrohungsmodell; die beschriebenen Verschlüsselungsmechanismen sind noch nicht implementiert.  
**Stand:** 07.12.2026  
**Geltungsbereich:** Webanwendung mit JavaScript-Frontend, PHP-Backend und MySQL

## 0. Tatsächlicher Sicherheitsstand

Dieses Dokument beschreibt sowohl Sicherheitsziele als auch offene Architekturarbeiten. Die Zielmaßnahmen dürfen nicht als bereits umgesetzt verstanden werden.

Im gemeinsamen Ausgangsstand `main` (Basis des Entwicklungsbranches `sicherheit`) gilt:

- Anmeldung mit PHP-Sitzung und Argon2id-Passwort-Hashing;
- CSRF-Schutz für schreibende API-Aufrufe;
- restriktive Content-Security-Policy und Basis-Sicherheitsheader;
- zentrale Speicherung von Konten, Diensten, Anträgen und Tauschen;
- serverseitige Rollenprüfung für bestimmte Verwaltungsfunktionen und serverseitige Zugriffssperre der Verwaltungsseite;
- Audit-Ereignisse in derselben MySQL-Datenbank.

Noch nicht umgesetzt oder nicht vollständig abgenommen:
- clientseitige Ende-zu-Ende-Verschlüsselung und Schlüsselverwaltung;
- vollständige Rollen- und Objektberechtigungsprüfung sämtlicher fachlicher API-Endpunkte;
- Rate-Limiting;
- manipulationsgeschützte und unabhängige Audit-Sicherung;
- unabhängige Benachrichtigung über administrative Zugriffe;
- vollständiger Sicherheitsreview und Wiederherstellungstest.

**Kritisch:** Dienstzeiten und weitere fachliche Daten werden derzeit serverseitig im Klartext verarbeitet und in MySQL gespeichert. HTTPS verschlüsselt die Übertragung, aber nicht die Inhalte in der Datenbank. Die Anwendung ist deshalb nicht für echte sensible Mitarbeiter- oder Dienstplandaten freigegeben.

## 1. Sicherheitsziel

Die langfristige Zielanforderung ist, dass der Hosting-Anbieter im regulären Betrieb keine fachlichen Inhalte im Klartext lesen kann.

Die Architektur soll folgende Ziele erreichen:
1. Verbindungen ausschließlich über HTTPS;
2. Passwort-Hashing mit geeignetem Algorithmus;
3. fachliche Inhalte vor der Übertragung im Browser verschlüsseln;
4. Schlüssel nicht auf dem Webspace speichern;
5. Berechtigungen serverseitig prüfen;
6. sicherheitsrelevante Vorgänge nachvollziehbar protokollieren;
7. keine unbelegte Sicherheitsgarantie gegen einen aktiv bösartigen Hosting-Anbieter abgeben.

## 2. Bedrohungsmodell

### 2.1 Zu schützende Werte

- Namen, Kontaktdaten und Kontoeinstellungen;
- Arbeitszeitumfang und Abwesenheiten;
- Dienstzeiten, Dienstzuordnungen und Monatsübersichten;
- Anträge, Änderungswünsche und Schichttauschvorgänge;
- Begründungen administrativer Zugriffe;
- Verschlüsselungsschlüssel und Wiederherstellungsinformationen;
- Sitzungskennungen und Zugangsdaten;
- Änderungs- und Zugriffsprotokolle.

### 2.2 Angreifer und Risiken

| Bedrohung | Geplante Schutzmaßnahme | Verbleibendes Risiko |
|---|---|---|
| Fremder Internetangreifer | HTTPS, sichere Sitzungen, Eingabevalidierung, Prepared Statements, CSRF-Schutz, CSP | Unbekannte Schwachstellen bleiben möglich |
| Gestohlene Datenbankkopie | Clientseitig verschlüsselte fachliche Nutzdaten | Unverschlüsselte Metadaten können Rückschlüsse erlauben |
| Unberechtigter Mitarbeiter | Serverseitige Rollen- und Objektberechtigungen | Berechtigte Nutzer können sichtbare Inhalte kopieren |
| Missbrauch durch Teamleitung | Getrennte Konten, begrenzte Rechte, Protokollierung und Benachrichtigung | Gültige Team-Schlüssel ermöglichen Zugriff auf freigegebene Inhalte |
| Kompromittiertes Endgerät | Gerätesperre, begrenzte Sitzungen, geschützte Schlüssel | Malware und kompromittierte Browser bleiben erhebliches Risiko |
| Bösartiger Hosting-Anbieter | Clientseitige Verschlüsselung und unabhängige Client-Auslieferung | Der Anbieter kann im üblichen Shared Hosting den ausgelieferten JavaScript-Code verändern |
| Manipulation von Protokollen | Externe, unabhängige Ablage und Prüfsummen | Eine nur beim selben Hosting gespeicherte Hash-Kette ist nicht unabhängig beweiskräftig |

### 2.3 Vertrauensgrenzen

Es gibt drei getrennte Vertrauensbereiche:
- **Endgerät:** Hier werden Klartexte angezeigt und fachliche Daten ver- bzw. entschlüsselt.
- **Anwendungsserver:** PHP prüft Anmeldung, Rollen, Rechte, Sitzungen und speichert derzeit auch fachliche Klartexte.
- **Datenbank:** MySQL speichert derzeit Kontodaten und fachliche Dienstplandaten; eine clientseitige Verschlüsselung der Dienstplandaten ist noch nicht umgesetzt.

Der Hosting-Anbieter kontrolliert in einem gewöhnlichen Shared-Hosting-Modell sowohl PHP-Dateien als auch die Auslieferung der JavaScript-Dateien. Er ist deshalb trotz einer späteren clientseitigen Verschlüsselung nicht vollständig aus der Vertrauenskette entfernt.

## 3. Geplantes Verschlüsselungsmodell

### 3.1 Datenverschlüsselung

Fachliche Datensätze sollen im Browser verschlüsselt werden, bevor sie die REST-API erreichen. Für symmetrische Verschlüsselung ist AES-256-GCM über die Web Crypto API vorgesehen.

Jede Verschlüsselungsoperation benötigt einen frischen, kryptografisch zufälligen Initialisierungsvektor (IV). IV und Chiffrat werden gemeinsam gespeichert. Eine Wiederverwendung desselben IV mit demselben AES-GCM-Schlüssel ist unzulässig.

Die Web Crypto API stellt kryptografische Grundfunktionen bereit, ist aber keine fertige Anwendungsarchitektur. Schlüsselverteilung, Rotation, Wiederherstellung und Zugriffskontrolle müssen zusätzlich korrekt entworfen und getestet werden.

### 3.2 Datensatzschlüssel und Schlüsselumschläge

Als Entwurf wird Envelope Encryption geprüft:
1. Der Client erzeugt für einen Datensatz einen zufälligen Datenschlüssel.
2. Der Datensatz wird mit diesem Datenschlüssel verschlüsselt.
3. Der Datenschlüssel wird für jeden berechtigten Empfänger bzw. eine definierte Team-Schlüsselgruppe verpackt.
4. Der Server erhält nur Chiffrat, IV, Formatversion und verschlüsselte Schlüsselumschläge.
5. Der Server erhält keinen privaten Entschlüsselungsschlüssel.

Die endgültige Empfänger- und Gruppenverwaltung ist noch zu spezifizieren. Sie muss Teambeitritte, Austritte, Schlüsselrotation, Geräteverlust und Wiederherstellung behandeln.

### 3.3 Schlüssel nicht an das Passwort koppeln

Anmeldepasswort und Datenverschlüsselung sind zwei getrennte Sicherheitsmechanismen.
- Passwörter werden serverseitig mit Argon2id gehasht.
- Ein Passwort-Reset darf nicht automatisch den Datenbestand unlesbar machen.
- Ein Passwort-Hash ist kein Verschlüsselungsschlüssel.
- Für die Wiederherstellung von Datenverschlüsselungsschlüsseln wird ein separates Verfahren benötigt.

### 3.3.1 Globaler Passwort-Reset durch eine Teamleitung

Das Passwort ist eine Eigenschaft des globalen Benutzerkontos und gilt daher für alle Teams, denen das Konto angehört. Eine berechtigte Teamleitung darf den Reset über die Mitgliedsverwaltung eines ihrer Teams auslösen. Die Oberfläche muss vor der Aktion ausdrücklich darauf hinweisen, dass sich der Login in allen Teams ändert. Das Audit-Ereignis wird im Kontext des auslösenden Teams gespeichert und mit `scope: global_user_account` als globaler Kontoeingriff gekennzeichnet. Die Teammitgliedschaften und Teamrollen selbst werden dadurch nicht verändert.

### 3.4 Teamleitung und administrativer Zugriff

Die fachliche Anforderung erlaubt mehreren Teamleitungen den Zugriff auf erforderliche Mitarbeiterdaten. Deshalb muss die spätere Schlüsselarchitektur diese Rolle ausdrücklich berücksichtigen.

Ein administrativer Zugriff soll:
1. erneute Authentifizierung verlangen;
2. Mitarbeiter und erforderlichen Datenumfang festlegen;
3. eine Begründung verlangen;
4. serverseitig protokolliert werden;
5. eine Benachrichtigung über einen unabhängigen Kanal auslösen;
6. Umfang, Identität und Zeitpunkt nachvollziehbar erfassen.

Dieser Mechanismus ist noch nicht implementiert. Ein Browserclient allein kann einen böswilligen Teamleiter nicht zuverlässig daran hindern, bereits erhaltene Schlüssel außerhalb der Oberfläche zu verwenden.

## 4. Grenze der Ende-zu-Ende-Verschlüsselung

Wenn der Server nur Chiffrate sieht, kann er fachliche Inhalte nicht selbst auswerten. Das betrifft insbesondere Mindestbesetzung, Überschneidungen, Monatsstunden und Konfliktprüfung beim Schichttausch.

Diese Prüfungen müssten dann im Browser stattfinden. Der Server kann weiterhin Identität, Rolle, Zugriffsrechte, Datensatzbesitz, Versionsnummern und zulässige API-Aktionen prüfen, aber nicht ohne Weiteres die fachliche Korrektheit verschlüsselter Inhalte beweisen.

Daraus entsteht ein Zielkonflikt zwischen maximalem Schutz vor dem Hosting-Anbieter und zentraler fachlicher Durchsetzung. Die endgültige Architektur muss diesen Konflikt ausdrücklich lösen.

## 5. JavaScript-Auslieferung als kritischer Punkt

Bei einer Browseranwendung lädt der Browser JavaScript-Dateien vom Webserver. Ein Anbieter, der diese Dateien austauschen kann, könnte theoretisch Code ausliefern, der Klartext oder Schlüssel abgreift.

HTTPS verhindert Manipulation durch gewöhnliche Netzwerkteilnehmer, nicht aber durch den Betreiber des Ursprungsservers selbst.

Für einen produktiven Einsatz sind deshalb reproduzierbare Builds, signierte Release-Artefakte, veröffentlichte Prüfsummen, restriktive CSP, minimale Drittanbieter-Abhängigkeiten und eine unabhängige Client-Auslieferung zu prüfen. Eine Signatur allein löst das Problem nicht, wenn der kompromittierte Server auch die Prüflogik austauschen kann.

## 6. Anmeldung und Sitzungen

Aktuell umgesetzt sind Argon2id-Passwort-Hashing, serverseitige Sitzungen, Sitzungsregeneration nach Anmeldung, CSRF-Schutz für schreibende Aufrufe und grundlegende Sicherheitsheader.

Die Sicherheitsarchitektur sieht zusätzlich vor:
- generische Anmeldefehler;
- begrenzte Sitzungsdauer;
- Cookies mit `Secure`, `HttpOnly` und geeignetem `SameSite`;
- erneute Authentifizierung für besonders schützenswerte Aktionen;
- Rate-Limits gegen automatisierte Anmeldeversuche.

Nicht alle Zielmaßnahmen sind derzeit vollständig implementiert oder unabhängig geprüft. Insbesondere fehlt Rate-Limiting.

## 7.1 Erste Ergebnisse der Berechtigungsprüfung

Die erste Prüfung des API-Einstiegs und der zugehörigen Services hat gezeigt, dass zahlreiche Teamrouten bereits eine serverseitige Rollenprüfung besitzen. Das allein reicht nicht aus: Jede Objekt-ID muss zusätzlich gegen das angegebene Team und – bei persönlichen Vorgängen – gegen den angemeldeten Benutzer geprüft werden.

Ein konkreter teamübergreifender Fehler wurde im Branch `sicherheit` behoben:
- Das bisherige Deaktivieren eines Mitglieds änderte `users.is_active` und sperrte damit das globale Konto auch in anderen Teams.
- Die Deaktivierung wirkt jetzt auf `team_memberships.is_active` des ausgewählten Teams.
- Die Prüfung der letzten aktiven Teamleitung bezieht sich auf genau dieses Team.
- Die Mitgliederverwaltung zeigt deaktivierte Teammitgliedschaften weiterhin an, damit sie reaktiviert werden können.
- Ein global deaktiviertes Benutzerkonto kann eine Teamleitung nicht durch Aktivieren einer einzelnen Mitgliedschaft wieder freischalten.

Diese Korrektur ist zunächst nur im Branch `sicherheit` enthalten. Die vollständige Prüfung aller Objektzugriffe und automatisierte Negativtests sind weiterhin offen.

## 7. API und Datenbank

- PHP verwendet PDO mit Prepared Statements.
- SQL-Zugriffe sollen nicht durch Verkettung ungeprüfter Benutzereingaben erzeugt werden.
- Der Datenbankbenutzer soll nur notwendige Rechte erhalten.
- API-Fehler dürfen keine Stacktraces, SQL-Fehler oder Geheimnisse an Clients ausgeben.
- Jede API-Aktion muss Berechtigungen serverseitig prüfen.
- IDs allein sind kein Berechtigungsnachweis.
- Rate-Limits sind vorzusehen.

Die vollständige Berechtigungsprüfung aller fachlichen API-Endpunkte ist noch zu vervollständigen und zu testen.

## 8. Protokollierung und Benachrichtigung

Die Anwendung speichert Audit-Ereignisse für wesentliche Aktionen. Identitäts-Schnappschüsse bleiben auch nach einer Kontolöschung erhalten.

Die Audit-Ereignisse liegen derzeit in derselben MySQL-Datenbank wie die Anwendung. Sie sind nicht manipulationsgeschützt und werden nicht automatisch in ein unabhängiges externes System gespiegelt. Sie sind deshalb kein revisionssicherer Nachweis.

Für den produktiven Betrieb ist ein unabhängiges Ziel für sicherheitsrelevante Ereignisse erforderlich. Die Benachrichtigung über administrative Zugriffe darf nicht ausschließlich in der Sitzung oder im Postfach des zugreifenden Teamleiters erscheinen.

## 9. Backups, Löschung und Schlüsselrotation

Vor Produktivbetrieb sind erforderlich:
- verschlüsselte Datenbank-Backups außerhalb des Webspaces;
- getrennte und zugriffsgeschützte Ablage;
- regelmäßige Wiederherstellungstests;
- dokumentierte Schlüsselrotation;
- Prüfung von Zugriffsrechten und Schlüsselumschlägen beim Ausscheiden eines Mitarbeiters;
- fachlich und rechtlich festgelegte Lösch- und Aufbewahrungsfristen.

Ein vollständiger automatisierter Backup-/Restore-Workflow ist derzeit nicht Bestandteil der Anwendung.

## 10. Freigabekriterien

Vor Verwendung echter Daten sind mindestens erforderlich:
1. Clientseitige Verschlüsselung und Schlüsselverwaltung;
2. überprüfte Schlüsselverteilung und Wiederherstellung;
3. vollständige Rollen- und Objektberechtigungsprüfungen;
4. unabhängige Audit-Sicherung und administrative Benachrichtigung;
5. Rate-Limiting und sicherer Passwort-Reset;
6. Backup- und Wiederherstellungstest;
7. unabhängiger Sicherheitsreview;
8. überprüftes Auslieferungsverfahren für den Clientcode.

## 11. Quellen und technische Referenzen

- OWASP Password Storage Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html
- OWASP Session Management Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
- OWASP Cryptographic Storage Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Cryptographic_Storage_Cheat_Sheet.html
- MDN Web Crypto API: https://developer.mozilla.org/en-US/docs/Web/API/Web_Crypto_API
- PHP password_hash(): https://www.php.net/manual/en/function.password-hash.php

---

**Wichtige Festlegung:** Der aktuelle Stand ist ein Entwicklungsprototyp mit zentral gespeicherten Dienstzeiten, die serverseitig im Klartext verarbeitet werden. Er darf nicht als produktiv sichere Dienstplanlösung für echte Mitarbeiterdaten verstanden werden.


## 12. Login-Schutz (Branch `sicherheit`)

Der Login verwendet datenbankgestütztes Rate-Limiting, das auch auf einfachem PHP-/MySQL-Shared-Hosting ohne Redis funktioniert:

- höchstens 10 fehlgeschlagene Versuche je Konto-/IP-Kombination innerhalb von 15 Minuten;
- höchstens 30 fehlgeschlagene Versuche je IP-Adresse innerhalb von 15 Minuten;
- bei Überschreitung HTTP 429 mit `Retry-After`;
- keine dauerhafte Kontosperre: Ein Angreifer kann ein fremdes Konto dadurch nicht dauerhaft blockieren;
- nur SHA-256-Kennungen werden gespeichert, nicht die Klartext-E-Mail oder IP-Adresse;
- ein erfolgreicher Login löscht nur den Konto-/IP-Zähler, nicht den gemeinsamen IP-Zähler;
- es wird ausschließlich `REMOTE_ADDR` ausgewertet. `X-Forwarded-For` wird ohne ausdrücklich konfigurierte vertrauenswürdige Proxy-Kette nicht verwendet.

Der Dummy-Hash bei unbekannten E-Mail-Adressen verwendet ebenfalls Argon2id mit denselben Standardkosten wie reguläre Konten. Das reduziert Timing-Unterschiede bei der Kontoabfrage.

Für bestehende Datenbanken muss vor dem ersten Einsatz einmalig `database/add-login-rate-limits.sql` ausgeführt werden. Neue Datenbanken erhalten die Tabelle bereits über `database/schema.sql`. Die Tabelle ist bewusst nicht Teil der Dienstplan-Reset-Skripte.
