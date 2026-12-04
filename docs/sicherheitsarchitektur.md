# Sicherheitsarchitektur – Dienstplanung

**Status:** Architekturentwurf für den ersten Entwicklungsstand  
**Stand:** 04.12.2026  
**Geltungsbereich:** Webanwendung mit JavaScript-Frontend, PHP-Backend und MySQL

## 1. Sicherheitsziel

Die Anwendung verarbeitet personenbezogene Mitarbeiterdaten und vertrauliche Dienstplandaten. Das Sicherheitsziel ist deshalb nicht nur der Schutz vor fremden Internetangreifern. Auch der Hosting-Anbieter soll im regulären Betrieb keine fachlichen Inhalte im Klartext lesen können.

Die Architektur verfolgt diese Ziele:

1. Verbindungen werden ausschließlich über HTTPS aufgebaut.
2. Passwörter werden ausschließlich mit einem geeigneten Passwort-Hash gespeichert.
3. Fachliche Inhalte werden vor der Übertragung im Browser verschlüsselt.
4. PHP und MySQL speichern und transportieren für den fachlichen Inhalt grundsätzlich nur Chiffrate.
5. Schlüssel werden nicht auf dem Webspace abgelegt.
6. Berechtigungen werden serverseitig geprüft; die Oberfläche ersetzt keine Zugriffskontrolle.
7. Sicherheitsrelevante Vorgänge werden nachvollziehbar protokolliert.
8. Die Anwendung darf keine vollständige Sicherheit gegen einen aktiv bösartigen Hosting-Anbieter behaupten, solange dieser den ausgelieferten Browsercode kontrolliert.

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

| Bedrohung | Schutzmaßnahme | Verbleibendes Risiko |
|---|---|---|
| Fremder Internetangreifer | HTTPS, sichere Sitzungen, Eingabevalidierung, Prepared Statements, CSRF-Schutz, CSP | Unbekannte Schwachstellen bleiben möglich |
| Gestohlene Datenbankkopie | Clientseitig verschlüsselte fachliche Nutzdaten | Unverschlüsselte technische Metadaten können Rückschlüsse erlauben |
| Unberechtigter Mitarbeiter | Serverseitige Rollen- und Objektberechtigungen | Berechtigte Nutzer können sichtbare Inhalte kopieren |
| Missbrauch durch Teamleitung | Getrennte Konten, begrenzte Rechte, Protokollierung und Benachrichtigung | Ein Teamleiter mit gültigem Schlüssel kann entschlüsselbare Inhalte lesen |
| Kompromittiertes Endgerät | Gerätesperre, kurze Sitzungsdauer, Schlüssel nicht dauerhaft exportierbar | Malware und kompromittierte Browser bleiben ein erhebliches Risiko |
| Bösartiger oder kompromittierter Hosting-Anbieter | Verschlüsselung vor dem Upload, Schlüssel nicht auf dem Webspace | Der Anbieter kann ausgelieferten JavaScript-Code verändern und damit Schlüssel oder Klartext abgreifen |
| Manipulation von Protokollen | Verkettete Prüfsummen und externe, unabhängige Ablage | Eine nur beim selben Hosting gespeicherte Hash-Kette ist nicht unabhängig beweiskräftig |

### 2.3 Vertrauensgrenzen

Es gibt drei getrennte Vertrauensbereiche:

- **Endgerät:** Hier werden Klartexte angezeigt und fachliche Daten ver- bzw. entschlüsselt.
- **Anwendungsserver:** PHP prüft Anmeldung, Rollen, Rechte, Sitzungen und speichert verschlüsselte Nutzdaten.
- **Datenbank:** MySQL speichert Kontometadaten sowie verschlüsselte fachliche Datensätze.

Der Hosting-Anbieter kontrolliert in einem gewöhnlichen Shared-Hosting-Modell sowohl PHP-Dateien als auch die Auslieferung der JavaScript-Dateien. Er ist deshalb trotz clientseitiger Verschlüsselung nicht vollständig aus der Vertrauenskette entfernt.

## 3. Verschlüsselungsmodell

### 3.1 Datenverschlüsselung

Fachliche Datensätze sollen im Browser verschlüsselt werden, bevor sie die REST-API erreichen. Für die symmetrische Verschlüsselung wird AES-256-GCM über die Web Crypto API vorgesehen.

Jede Verschlüsselungsoperation benötigt einen frischen, kryptografisch zufälligen Initialisierungsvektor (IV). IV und Chiffrat werden gemeinsam gespeichert. Der IV ist kein Geheimnis. Eine Wiederverwendung desselben IV mit demselben AES-GCM-Schlüssel ist unzulässig.

Die Web Crypto API stellt kryptografische Grundfunktionen bereit, ist aber keine fertige Anwendungsarchitektur. Schlüsselverteilung, Rotation, Wiederherstellung und Zugriffskontrolle müssen zusätzlich korrekt entworfen und getestet werden.

### 3.2 Datensatzschlüssel und Schlüsselumschläge

Vorgesehen ist ein Envelope-Encryption-Modell:

1. Der Client erzeugt für einen Datensatz einen zufälligen Datenschlüssel.
2. Der Datensatz wird mit diesem Datenschlüssel verschlüsselt.
3. Der Datenschlüssel wird für jeden berechtigten Empfänger bzw. eine definierte Team-Schlüsselgruppe verpackt.
4. Der Server erhält nur Chiffrat, IV, Algorithmus-/Formatversion und verschlüsselte Schlüsselumschläge.
5. Der Server erhält keinen privaten Entschlüsselungsschlüssel.

Die endgültige Empfängerschlüssel- und Gruppenverwaltung wird vor der Speicherung echter personenbezogener Daten spezifiziert. Sie muss insbesondere Teambeitritte, Austritte, Schlüsselrotation, Geräteverlust und Wiederherstellung behandeln.

### 3.3 Schlüssel nicht an das Passwort koppeln

Das Anmeldepasswort und die Datenverschlüsselung sind zwei getrennte Sicherheitsmechanismen.

- Passwörter werden serverseitig mit `password_hash()` und bevorzugt Argon2id gehasht, sofern die Hosting-PHP-Version und deren Build Argon2id unterstützen.
- Ein Passwort-Reset darf nicht automatisch den Datenbestand unlesbar machen.
- Ein Passwort-Hash ist kein Verschlüsselungsschlüssel.
- Für die Wiederherstellung von Datenverschlüsselungsschlüsseln wird ein separates, bewusst gestaltetes Verfahren benötigt.

### 3.4 Teamleitung und administrativer Zugriff

Die fachliche Anforderung erlaubt mehreren Teamleitern den Zugriff auf erforderliche Mitarbeiterdaten. Deshalb muss die Schlüsselarchitektur diese Rolle ausdrücklich berücksichtigen.

Ein möglicher Entwurf ist, Datenschlüssel für die berechtigten Mitarbeiter und für die Team-Schlüsselgruppe zu verpacken. Das ermöglicht Teamleitern den Zugriff, bedeutet aber zugleich: Wer einen gültigen privaten Team-Schlüssel besitzt, kann die entsprechenden Daten entschlüsseln.

Ein administrativer Zugriff muss über einen gesonderten Ablauf erfolgen:

1. Teamleiter authentifiziert sich erneut.
2. Er wählt den betroffenen Mitarbeiter und den benötigten Datenumfang.
3. Er gibt einen Grund an.
4. Der Server protokolliert die Anforderung und erzeugt eine Benachrichtigung über einen unabhängigen Kanal.
5. Erst danach wird der Zugriff freigegeben.
6. Zugriff, Umfang, Identität, Zeitpunkt und Anlass werden protokolliert.

Wichtig: Ein Browserclient allein kann einen böswilligen Teamleiter nicht zuverlässig daran hindern, bereits erhaltene Schlüssel außerhalb der Oberfläche zu verwenden. Die Benachrichtigung und Protokollierung müssen deshalb serverseitig bzw. über einen unabhängigen Benachrichtigungsdienst erfolgen. Auch das schützt nicht gegen einen Hosting-Anbieter, der den ausgelieferten Clientcode manipuliert.

## 4. Grenze der Ende-zu-Ende-Verschlüsselung

Wenn der Server nur Chiffrate sieht, kann er fachliche Inhalte nicht selbst auswerten. Das betrifft insbesondere:

- Prüfung der Mindestbesetzung;
- Erkennung von Überschneidungen;
- Berechnung geplanter Monatsstunden;
- Konfliktprüfung bei Schichttausch;
- Auswertung von Abwesenheiten und Blocktagen.

Diese Prüfungen werden im Browser durchgeführt. Der Server kann weiterhin Identität, Rolle, Zugriffsrechte, Datensatzbesitz, Versionsnummern und zulässige API-Aktionen prüfen. Er kann aber nicht beweisen, dass eine verschlüsselte Dienstplanänderung fachlich korrekt ist.

Daraus entsteht ein bewusster Zielkonflikt:

- **Maximaler Schutz vor dem Hosting-Anbieter:** Fachliche Inhalte bleiben für den Server unlesbar.
- **Zentrale fachliche Durchsetzung:** Der Server müsste Inhalte entschlüsseln können oder in einer vertrauenswürdigen Ausführungsumgebung arbeiten.

Für das erste Modell wird clientseitige Verarbeitung bevorzugt. Die Anwendung muss fachliche Prüfungen vor dem Speichern durchführen und Änderungen mit Versionsnummern gegen konkurrierende Bearbeitung absichern. Eine unabhängige Prüfung der Clientlogik bleibt notwendig.

## 5. JavaScript-Auslieferung als kritischer Punkt

Bei einer Browseranwendung lädt der Browser JavaScript-Dateien vom Webserver. Ein Anbieter, der diese Dateien austauschen kann, könnte theoretisch Code ausliefern, der Klartext oder Schlüssel abgreift.

HTTPS verhindert die Manipulation durch gewöhnliche Netzwerkteilnehmer, nicht aber durch den Betreiber des Ursprungsservers selbst.

Für einen späteren produktiven Einsatz sind daher zu prüfen:

- reproduzierbare und nachvollziehbare Builds;
- signierte Release-Artefakte und veröffentlichte Prüfsummen;
- restriktive Content Security Policy;
- minimale Drittanbieter-Abhängigkeiten;
- keine fremden Analyse- oder Werbeskripte;
- unabhängige Auslieferung der Clientdateien;
- mittelfristig eine native App mit überprüfbarem, signiertem Release.

Eine Signatur allein löst das Problem im Browser nicht, wenn der kompromittierte Server auch die Prüflogik austauschen kann. Für besonders hohe Anforderungen ist eine vom Hosting unabhängige, vertrauenswürdige Client-Auslieferung notwendig.

## 6. Anmeldung und Sitzungen

- Passwörter werden niemals im Klartext gespeichert oder protokolliert.
- Bevorzugt wird Argon2id über PHP `password_hash()`; die tatsächliche Verfügbarkeit wird bei der Installation geprüft.
- Wenn Argon2id nicht verfügbar ist, wird nicht stillschweigend ein schwächerer Eigenbau verwendet. Die konkrete Fallback-Entscheidung wird dokumentiert.
- Anmeldung und Passwortänderung verwenden generische Fehlermeldungen, um Konten nicht unnötig offenzulegen.
- Session-IDs werden nach erfolgreicher Anmeldung erneuert.
- Session-Cookies erhalten mindestens `Secure`, `HttpOnly` und `SameSite=Lax`.
- Sitzungen erhalten eine begrenzte Laufzeit und werden serverseitig beendet.
- Schreibende API-Aufrufe werden gegen CSRF abgesichert.
- Teamleiteraktionen erfordern eine erneute Authentifizierung, wenn sie besonders schützenswert sind.

## 7. API und Datenbank

- PHP verwendet PDO mit Prepared Statements.
- SQL-Zugriffe werden nicht durch Stringverkettung aus Benutzereingaben erzeugt.
- Der Datenbankbenutzer erhält nur die für die Anwendung benötigten Rechte.
- Die API gibt keine Stacktraces, SQL-Fehler oder Geheimnisse an Clients aus.
- Jede API-Aktion prüft die Berechtigung serverseitig.
- IDs allein gelten niemals als Berechtigungsnachweis.
- Die API akzeptiert nur erwartete HTTP-Methoden und definierte Eingabeformate.
- Rate-Limits und Schutz gegen wiederholte Anmeldeversuche sind vorzusehen.

## 8. Protokollierung und Benachrichtigung

Das Anwendungsprotokoll enthält mindestens handelnde Benutzer-ID, Aktion, betroffenen Objekttyp, Objekt-ID, Zeitpunkt und Ergebnis. Vertrauliche Klartexte, Passwörter, Sitzungstoken und private Schlüssel gehören nicht in Logs.

Eine Hash-Kette kann nachträgliche Veränderungen erkennbar machen, wenn jeder Eintrag den Hash des Vorgängers enthält. Sie ist jedoch nicht unabhängig beweiskräftig, wenn ein Angreifer die gesamte Kette neu erzeugen kann.

Für den produktiven Betrieb ist deshalb ein zweites, unabhängiges Ziel für sicherheitsrelevante Audit-Ereignisse erforderlich. Die Benachrichtigung über administrative Zugriffe darf nicht ausschließlich in der Sitzung oder im Postfach des zugreifenden Teamleiters erscheinen.

## 9. Backups, Löschung und Schlüsselrotation

- Datenbank-Backups müssen verschlüsselt und getrennt vom Webspace aufbewahrt werden.
- Backups dürfen keine privaten Schlüssel enthalten.
- Wiederherstellungen müssen regelmäßig getestet werden.
- Schlüsselrotation muss alte Datensätze kontrolliert migrieren können.
- Beim Ausscheiden eines Mitarbeiters müssen Zugriffsrechte und Schlüsselumschläge überprüft und gegebenenfalls rotiert werden.
- Löschfristen und Aufbewahrungspflichten sind vor dem Produktivbetrieb fachlich und rechtlich zu klären.

## 10. Entwicklungsstufen und Freigabekriterien

### Stufe A – Technisches Grundgerüst

- PHP- und JavaScript-Projektstruktur;
- Anmeldung und Rollenprüfung;
- MySQL-Schema;
- sichere Sitzungen;
- REST-API-Grundlage;
- automatisierte Tests.

In dieser Stufe dürfen ausschließlich Testdaten verwendet werden. Es gibt noch keine Freigabe zur Speicherung echter Mitarbeiter- oder Dienstplandaten.

### Stufe B – Clientseitige Verschlüsselung

- Datenformat und Versionierung;
- Schlüsselgenerierung und Schlüsselumschläge;
- AES-GCM-Verschlüsselung im Browser;
- Tests für Manipulation und falsche Schlüssel;
- sichere Geräte- und Wiederherstellungsabläufe.

### Stufe C – Team- und Administrationsmodell

- Schlüsselverteilung für Mitarbeiter und Teamleitung;
- administrative Zugriffskette;
- unabhängige Benachrichtigung;
- nachvollziehbare Audit-Ereignisse;
- Schlüsselrotation und Notfallwiederherstellung.

### Stufe D – Produktivitätsprüfung

Vor Verwendung echter Daten sind mindestens ein unabhängiger Sicherheitsreview, Tests der Berechtigungen, ein Wiederherstellungstest und ein überprüftes Auslieferungsverfahren erforderlich.

## 11. Quellen und technische Referenzen

- OWASP Password Storage Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html
- OWASP Session Management Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
- OWASP Cryptographic Storage Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Cryptographic_Storage_Cheat_Sheet.html
- MDN Web Crypto API: https://developer.mozilla.org/en-US/docs/Web/API/Web_Crypto_API
- MDN SubtleCrypto.encrypt(): https://developer.mozilla.org/en-US/docs/Web/API/SubtleCrypto/encrypt
- PHP password_hash(): https://www.php.net/manual/en/function.password-hash.php

---

**Wichtige Festlegung:** Das erste Arbeitsmodell ist ein technischer Prototyp mit Testdaten. Es darf nicht als produktiv sichere Dienstplanlösung für echte Mitarbeiterdaten verstanden werden, bevor die Schlüsselverwaltung, Client-Auslieferung, administrative Zugriffskette und unabhängige Protokollierung vollständig umgesetzt und geprüft sind.
