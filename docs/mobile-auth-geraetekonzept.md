# Native Anmeldung und Geräteverwaltung

## Ziel und Abgrenzung

Die native Capacitor-App erhält einen eigenen Authentifizierungsweg. Die bestehende Browser-Anmeldung über PHP-Sitzungscookie und CSRF bleibt unverändert. Es werden weder Browser-Sitzungscookies in der App wiederverwendet noch Zugangsdaten oder Tokens in Local Storage, Session Storage oder IndexedDB gespeichert.

Die PHP-API bleibt die fachliche und sicherheitsbezogene Autorität. Benutzerstatus, Teammitgliedschaften und Rollen werden serverseitig bei den jeweiligen API-Aktionen geprüft.

## Sicherheitsmodell

### Zugriffstoken

- Kryptografisch zufälliges, undurchsichtiges Bearer-Token.
- Kurze Lebensdauer (Startwert: 15 Minuten; zentral konfigurierbar).
- Nur gehashter Tokenwert in der Datenbank; niemals Klartext speichern oder protokollieren.
- Bei jeder Anfrage über `Authorization: Bearer …`.
- Nur über HTTPS übertragen.
- Keine Berechtigungen/Rollen im Token kodieren; die API liest aktuelle Rechte aus der Datenbank.

### Refresh-Token

- Kryptografisch zufälliges, undurchsichtiges Token mit längerer, begrenzter Laufzeit.
- Nur gehashter Wert serverseitig speichern.
- Einmalige Verwendung mit Rotation bei jeder Erneuerung.
- Das vorherige Refresh-Token wird atomar ungültig.
- Wird ein bereits verbrauchtes Token erneut vorgelegt, wird das gesamte betroffene Gerät einschließlich aller Token-Familien widerrufen (Schutz vor Token-Replay).
- Logout und Gerätewiderruf machen die weitere Erneuerung unmöglich.

Als Startwerte gelten 15 Minuten für Zugriffstokens, 30 Tage für ein einzelnes Refresh-Token und maximal 90 Tage absolute Laufzeit pro Token-Familie. Die Laufzeiten sind derzeit zentral als Konstanten im PHP-Token-Service definiert; eine Rotation verlängert die absolute 90-Tage-Grenze nicht.

### Gerätespeicher

- Android: Refresh-Token in Android Keystore-geschütztem Speicher.
- iOS: Refresh-Token im Keychain.
- Zugriffstoken möglichst nur im Arbeitsspeicher halten.
- Biometrie schützt lokal den Zugriff auf den gespeicherten Schlüssel/das Token. Biometrische Merkmale werden weder übertragen noch serverseitig gespeichert.
- Keine Geräte-Fingerprints als Sicherheitsnachweis verwenden; die Gerätekennung ist eine zufällige App-Installations-ID und kein Authentifizierungsfaktor.

## Geräteverwaltung

Jede App-Installation erhält einen eigenen Geräteeintrag. Ein Benutzer kann seine eigenen Geräte sehen und einzeln abmelden/widerrufen. Der eigene Gerätewiderruf ist bereits über die native API verfügbar. Teamleitungen erhalten eine teambezogene Übersicht, aber keine pauschale Möglichkeit, ein persönliches Gerät eines Benutzers für dessen andere Teams abzuschalten.

Ein teambezogener Zugriffsentzug muss daher von einem globalen Gerätewiderruf getrennt bleiben. Die genaue Bedienoberfläche und die Team-Sperrwirkung werden vor der Implementierung der Verwaltungsendpunkte festgelegt.

Anzuzeigende Metadaten sollen datensparsam sein:
- frei wählbarer bzw. vom Betriebssystem gelieferter Gerätename,
- Plattform (Android/iOS),
- Zeitpunkt der Registrierung,
- letzte Aktivität,
- Status (aktiv/widerrufen).

Keine dauerhafte Speicherung von IP-Adresse, genauer Standortdaten oder unnötigen Geräte-Fingerprints. Falls eine IP für Missbrauchserkennung kurzfristig benötigt wird, gelten dafür getrennte, begrenzte Protokollierungsregeln.

## Vorgesehene API-Endpunkte

Alle Endpunkte liegen unter `/api/v1/mobile/` und sind ausschließlich für den Token-Flow vorgesehen.

| Methode | Pfad | Zweck |
|---|---|---|
| POST | `/auth/login` | Passwort prüfen und Gerät registrieren |
| POST | `/auth/refresh` | Refresh-Token rotieren und neues Zugriffstoken ausgeben |
| POST | `/auth/logout` | Aktuelle Geräteanmeldung widerrufen |
| GET | `/auth/me` | Aktuellen Benutzer und seine Teams liefern |
| GET | `/devices` | Eigene registrierte Geräte auflisten |
| DELETE | `/devices/{id}` | Eigenes Gerät widerrufen |

Die oben genannten Endpunkte sind im Branch `mobile` als erste native Authentifizierungsstufe implementiert. Die nativen Ursprünge `https://localhost` und `capacitor://localhost` sind für CORS freigegeben; zusätzliche Entwicklungsursprünge können über `mobile.allowed_origins` in `config.local.php` ergänzt werden. Die Geräteverwaltung ist zunächst auf die eigenen Geräte des angemeldeten Benutzers beschränkt. Teamleitungsaktionen benötigen gesonderte teamgebundene Endpunkte und Berechtigungsprüfungen und sind noch nicht implementiert.

Für Mitarbeiterdaten wird ein separater Pfad verwendet: `/api/v1/mobile/data/…`. Er leitet nur eine feste Positivliste bestehender Mitarbeiter-Endpunkte an die vorhandene Fachlogik weiter. Dazu gehören Kalenderdienste, Monatsstatus, Abwesenheiten, persönliche Frei-Anträge, persönliche Tauschangebote und die Übernahme offener Pooldienste. Verwaltungsendpunkte sind nicht freigegeben; teamweite Leitungslisten werden auch bei Konten mit mehreren Rollen in der mobilen Mitarbeiteransicht ausgeblendet. Die vorhandenen Team- und Rollenprüfungen bleiben maßgeblich.

## Login und Passwortwechsel

- Der bestehende Login-Rate-Limiter wird auch für native Passwortanmeldungen verwendet.
- Fehlerantworten dürfen nicht verraten, ob ein Konto existiert oder deaktiviert ist.
- Deaktivierte Konten erhalten keine nutzbare Geräteanmeldung.
- Konten mit `must_change_password` erhalten zunächst nur einen eingeschränkten Authentifizierungszustand. Bis zum erfolgreichen Passwortwechsel dürfen keine Dienstplan- oder Teamdaten abgerufen werden.
- Der Passwortwechsel muss serverseitig erfolgen. Ein Teamleitungs-Passwortreset sperrt sofort alle nativen Geräte des betroffenen Benutzerkontos. Auch ein selbst ausgeführter Passwortwechsel widerruft sämtliche Geräte; danach ist eine vollständige Neuanmeldung erforderlich.

## Datenbankentwurf

Die vollständige Neuanlage erhält die neuen Tabellen über `database/schema.sql`. Für die bereits vorhandene Working-Model-Datenbank wird zusätzlich ein klar abgegrenztes SQL-Upgrade-Skript bereitgestellt; das vollständige Schema darf nicht erneut über eine bestehende Datenbank importiert werden.

Vorgesehene Tabellen:
- `mobile_devices`: Benutzer, Installationskennung, Plattform, Anzeigename, Registrierungs-/Aktivitätszeitpunkt, Widerrufsstatus.
- `mobile_refresh_tokens`: gehashte Refresh-Token, Gerätezuordnung, Token-Familie, gleitende Ablaufzeit, feste Ablaufgrenze der Token-Familie sowie Verbrauchs-/Widerrufszeitpunkt.
- `mobile_access_tokens`: gehashte kurzlebige Zugriffstoken, Gerätezuordnung und Ablaufzeit.
- Eine getrennte teambezogene Gerätesperre nur dann, wenn die Teamleitung tatsächlich einen Gerätezugriff auf genau ihr Team blockieren können soll.

Alle Fremdschlüssel, eindeutigen Kennungen und Indizes werden so angelegt, dass Tokenrotation und Widerruf transaktional und ohne parallele Doppelverwendung erfolgen.

## Audit und Datenschutz

- Registrierung, Refresh-Replay, Logout und Widerruf werden sicherheitsrelevant protokolliert.
- Audit-Einträge enthalten Benutzer-/Gerätebezug und Aktion, aber niemals Tokens, Passwörter oder vollständige Authorization-Header.
- Geräteübersichten zeigen nur erforderliche Metadaten.
- Ein globaler Gerätewiderruf durch den Benutzer betrifft nur dieses Gerät; ein Teamleiter darf nicht versehentlich alle Geräte eines teamübergreifend eingesetzten Benutzers widerrufen.

## Implementierungsreihenfolge

1. Datenbankschema und Upgrade-SQL ergänzen.
2. Native Token- und Geräte-Services implementieren (Erzeugung, Hashing, Rotation, Ablauf, Widerruf, Replay-Erkennung).
3. Native Auth-Endpunkte ergänzen, ohne Browser-Session-Flow zu verändern.
4. Gemeinsame API-Authentifizierung so erweitern, dass native Tokens nur an explizit unterstützten Endpunkten akzeptiert werden.
5. Tests für Ablauf, Rotation, Replay, Widerruf, deaktivierte Konten, Teamwechsel und parallele Refresh-Anfragen ergänzen.
6. Erst danach Login-Oberfläche und sichere native Speicherung in Capacitor integrieren.

## Noch nicht umgesetzt

Im Branch `mobile` sind der Token-Service, die nativen Login-/Refresh-/Logout-/Me-Endpunkte sowie die eigene Geräteübersicht und der eigene Gerätewiderruf umgesetzt. Ebenfalls vorhanden sind Service-Tests für Hashing, Rotation, Replay-Widerruf, Logout, Passwortwechsel und deaktivierte Konten. Noch offen sind insbesondere die Integration der Bearer-Authentifizierung in die übrigen mobilen Datenendpunkte, Teamleitungs-Geräteverwaltung, parallele Refresh-Integrationstests, Ablauf-/Aufbewahrungstests sowie die Capacitor-Speicherintegration. Vor einem produktiven Einsatz sind vollständige Tests und ein Sicherheitsreview erforderlich.
