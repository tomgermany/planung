# Mobile-App – Historische Bestandsaufnahme und Architektur-Ausgangslage

**Dokumenttyp:** Historische Planungsnotiz aus der Zeit vor Beginn der Mobile-Implementierung.  
**Status:** Überholt. Die darin beschriebene Ausgangslage ist nicht der aktuelle Funktionsstand. Die inzwischen implementierten Funktionen stehen in [mobile/README.md](../mobile/README.md); bestätigte Gerätetests sind im [Testprotokoll](mobile-testprotokoll.md) dokumentiert.

## 1. Ziel und Leitplanken

Die mobile Anwendung wird als eigenständige Mitarbeiteroberfläche mit JavaScript und Capacitor vorbereitet. Die bestehende PHP-Anwendung bleibt die fachliche Autorität und wird nicht als vollständige Website in eine WebView verpackt. Die App verwendet dieselbe PHP-REST-API und dieselben zentralen Rollen-, Team- und Geschäftsregeln.

- Backend und Datenbank bleiben die zentrale Quelle der Wahrheit.
- Fachliche Regeln und Berechtigungen bleiben serverseitig.
- Die bestehende PHP-Browseranwendung sollte durch die ergänzende mobile Oberfläche funktional unverändert bleiben.
- Entwicklung und Builds erfolgen auf dem Entwicklerrechner; Node.js wird nicht auf Manitu benötigt.
- Funktionen für einen späteren API-Domain-/URL-Wechsel werden vorerst nicht implementiert. Die API-Adresse wird später über eine zentrale Konfigurationsstelle bezogen und darf nicht in einzelnen Screens fest codiert sein.
- Vor einer Produktivfreigabe sind eigene Sicherheits- und Datenschutzprüfungen notwendig.

## 2. Festgestellter Ist-Zustand

### 2.1 Mobile-Projekt und Build

Zum damaligen Erhebungszeitpunkt waren noch keine Dateien für eine eigenständige Mobile-App vorhanden:
- kein Verzeichnis `mobile/`
- keine `capacitor.config.ts`
- keine Android- oder iOS-Projektdateien
- keine mobile eigene `package.json`

Die Root-`package.json` enthält aktuell nur den Node-Testaufruf `node --test tests/*.test.js`. Die vorhandenen JavaScript-Module liegen unter `public/assets/js/`.

### 2.2 Anmeldung und API-Sicherheit

Die bestehende Browser-API verwendet PHP-Sitzungen:
- `POST /api/v1/auth/login` meldet per E-Mail und Passwort an und regeneriert die PHP-Sitzungskennung.
- `GET /api/v1/auth/csrf` liefert ein CSRF-Token.
- Schreibende API-Aufrufe benötigen `X-CSRF-Token`.
- `GET /api/v1/auth/me` prüft die Sitzung und den Kontostatus.
- `POST /api/v1/auth/logout` beendet die Sitzung.
- Der Browser-Client `public/assets/js/auth.js` nutzt relative API-Pfade und `credentials: 'same-origin'`.

Es gibt derzeit keine native Token-Anmeldung, keine Refresh-/Widerrufslogik für mobile Tokens, keine Geräte-Registrierung und keine Geräteverwaltung. Die bestehende PHP-Cookie-Sitzung wird deshalb nicht ungeprüft als native App-Anmeldung übernommen. Für Capacitor ist ein eigener, serverseitig widerrufbarer Token- und Gerätefluss zu entwerfen. Token-Geheimnisse dürfen nur geschützt im Betriebssystem-Schlüsselspeicher liegen; Biometrie entsperrt lokal den Zugriff und wird nicht an den Server übertragen.

### 2.3 Kalender, Mitarbeiterfarben und Abwesenheiten

Der bestehende Endpunkt `GET /api/v1/team/shifts?team_id=…&month=YYYY-MM` liefert den gemeinsamen Teamdienstplan. Die Antwort enthält bereits Mitarbeitername und `employeeColor`; die Farbe wird serverseitig aus der teambezogenen `calendar_color` abgeleitet. `TeamService::listMembers()` liefert ebenfalls `calendar_color`.

Damit kann die Mobile-App die vorhandene Farbverteilung verwenden, ohne eine zweite Farbpalette oder abweichende Zuordnung einzuführen. Die Kalenderansicht soll monatlich navigierbar sein und zwischen eigener Dienstansicht und Teamansicht umschalten. Die persönliche Ansicht kann aus den autorisierten Teamdaten clientseitig gefiltert werden; die Teamansicht benötigt weiterhin die Teamdaten.

Der Abwesenheitsendpunkt für die Kalenderansicht liefert datenschutzreduzierte Abwesenheiten ohne Gründe und interne Notizen. Diese Trennung muss in der App beibehalten werden.

### 2.4 Frei-Anträge

Vorhanden:
- Mitarbeiter können für einen eigenen Dienst einen Frei-Antrag anlegen.
- Teamleitungen sehen offene Anträge und können entscheiden.
- Mitarbeiter erhalten offene Dienst-IDs sowie eine Liste abgelehnter Anträge.

Noch nicht vollständig:
- Ein Verlauf genehmigter Anträge wird dem Mitarbeiter derzeit nicht über die vorhandene GET-Antwort bereitgestellt.
- Für die Mobile-App ist eine vollständige, persönliche Statushistorie (offen, genehmigt, abgelehnt) vorzusehen.

### 2.5 Diensttausch

Vorhanden ist der direkte Tausch zweier konkreter Dienste:
1. Mitarbeiter bietet einen eigenen Dienst gegen einen konkreten Dienst eines Kollegen an.
2. Der Empfänger nimmt an oder lehnt ab.
3. Die Teamleitung setzt einen angenommenen Tausch um.
4. Die Umsetzung prüft die aktuelle Tauschbarkeit erneut und erfolgt transaktional.

Noch nicht vorhanden:
- öffentliche/teambekannte Angebotsbörse für einen angebotenen Dienst ohne vorab ausgewählten Gegendienst
- Interessensbekundungen und Gegenvorschläge durch andere Mitarbeiter
- Rücknahme eines noch offenen Angebots durch den Ersteller

Diese neue Angebotsvariante benötigt eigene Zustände, eindeutige Eigentümer-/Teamprüfungen, transaktionale Konkurrenzkontrolle und erneute fachliche Konfliktprüfung bei der endgültigen Umsetzung. Die bestehende direkte Tauschvariante bleibt erhalten.

### 2.6 ntfy-Benachrichtigungen

Der vorhandene Dienst versendet teamweite Nachrichten für:
- Änderungen des Monatsstatus
- Entscheidungen über Frei-Anträge
- umgesetzte Diensttausche

Die ntfy-Konfiguration liegt serverseitig in `config.local.php`. Die Benachrichtigungen werden teambezogen an ein Topic gesendet. Es gibt keine persönliche Push-Infrastruktur und keinen allgemeinen Benachrichtigungsverlauf in der Mitarbeiter-App. Gesendete Nachrichtentexte werden nach erfolgreichem Versand aus der Warteschlange entfernt.

Die vereinbarte teamweite ntfy-Nutzung bleibt bestehen. Alle Abonnenten des jeweiligen Team-Topics können die Nachricht sehen; deshalb müssen Inhalte datensparsam und neutral bleiben. ntfy ist Hinweis-/Transportkanal, nicht Zustellnachweis. Ein App-eigener Benachrichtigungsverlauf wäre ein separates Backend-Feature und ist nicht automatisch durch ntfy abgedeckt.

### 2.7 Geräteverwaltung

In API und Datenbankschema sind derzeit keine mobilen Geräte, Refresh-Tokens oder Gerätewiderrufe abgebildet. Geräteverwaltung und Teamleitungsfunktionen für Gerätesperren müssen deshalb neu entworfen werden. Da Benutzerkonten teamübergreifend sein können, muss zwischen globalem Gerätewiderruf und einer nur teambezogenen Zugriffssperre unterschieden werden.

## 3. Konsequenzen für die Umsetzung

1. Zuerst wird ein eigenständiges Mobile-Projekt mit Capacitor und JavaScript angelegt; die bestehende Browseroberfläche bleibt separat.
2. Vor dem produktiven Login der nativen App werden Token-Lebenszyklus, Gerätebindung, Widerruf, Auditierung und Berechtigungsmodell festgelegt und getestet.
3. Bestehende Kalender-, Abwesenheits-, Frei- und direkte Tauschendpunkte werden soweit möglich wiederverwendet.
4. Fehlende Funktionen (genehmigte Frei-Historie, Tauschbörse, Angebotsrücknahme, Geräteverwaltung und zusätzliche ntfy-Ereignisse) werden als gezielte Backend-Erweiterungen geplant.
5. Die vorhandenen Mitarbeiterfarben werden unverändert übernommen.
6. Die API-Basisadresse wird später zentral konfigurierbar gehalten. Fernkonfiguration, Signierung und Domainwechselmechanismus sind ausdrücklich nicht Teil der ersten Implementierung.
7. Die CI sollte die mobile App ebenso prüfen wie die bestehenden PHP- und Browserfunktionen; diese bleiben Teil der Regressionstest-Basis.

## 4. Vorgeschlagene Umsetzungsreihenfolge

- **Phase 1 – Mobile-Grundgerüst:** Capacitor-Projekt, Routing, Designsystem, zentrale API-Konfiguration (zunächst aktuelle Adresse), Build- und Testablauf.
- **Phase 2 – sichere native Anmeldung:** Geräte- und Tokenmodell, Refresh/Widerruf, geschützte Speicherung, Audit und Tests.
- **Phase 3 – Kalender:** Monatsnavigation, eigene/Team-Umschaltung, Mitarbeiterfarben, datenschutzreduzierte Abwesenheiten, Tagesdetails.
- **Phase 4 – Mitarbeiterfunktionen:** Frei-Anträge mit vollständigem Verlauf, direkter Tausch und Tauschbörse.
- **Phase 5 – Benachrichtigungen und Geräte:** ntfy-Ereignisse, verständliche Topic-Einrichtung, Geräteübersicht und abgestufte Sperr-/Widerrufsrechte.
- **Phase 6 – PWA und native Builds:** PWA-Verhalten, Android-Build, iOS-Build über einen verfügbaren macOS/Xcode-Builddienst.
- **Phase 7 – Abnahme:** Regression, Berechtigungs- und Sicherheitstests, Geräte- und Plattformtests sowie Dokumentation.

## 5. Offene Architekturentscheidungen vor der Implementierung

Die folgenden Details sind noch nicht als endgültig festgelegt zu behandeln:
- genaue Lebensdauer und Rotation von Access-/Refresh-Tokens
- exaktes Geräte- und Teamzugriffsmodell einschließlich Zuständigkeit für globale Sperren
- Zustandsmodell und Ablauf der Tauschbörse (Interesse, Gegenvorschlag, Auswahl, Bestätigung, Umsetzung)
- ob zusätzlich zu ntfy ein persistenter App-Posteingang benötigt wird
- PWA-Hosting und Web-Push-Strategie

Diese Punkte werden vor der jeweiligen Implementierungsphase konkretisiert. Keine Änderung an der bestehenden PHP-Anmeldung darf die Browseranwendung unbeabsichtigt beeinträchtigen.
