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
- Wird ein bereits verbrauchtes Token erneut vorgelegt, werden sämtliche Access- und Refresh-Tokens der betroffenen Installation ungültig (Schutz vor Token-Replay). Die Geräteinstallation selbst bleibt registriert, damit ein erneuter Login nach erfolgreicher Passwortprüfung möglich ist.
- Logout und Gerätewiderruf machen die weitere Erneuerung unmöglich.

Als Startwerte gelten 15 Minuten für Zugriffstokens, 30 Tage für ein einzelnes Refresh-Token und maximal 90 Tage absolute Laufzeit pro Token-Familie. Die Laufzeiten sind derzeit zentral als Konstanten im PHP-Token-Service definiert; eine Rotation verlängert die absolute 90-Tage-Grenze nicht.

### Gerätespeicher

- Android: Refresh-Token in Android Keystore-geschütztem Speicher.
- iOS: Refresh-Token im Keychain.
- Zugriffstoken möglichst nur im Arbeitsspeicher halten.
- Biometrie schützt lokal den Zugriff auf den gespeicherten Schlüssel/das Token. Biometrische Merkmale werden weder übertragen noch serverseitig gespeichert.
- Keine Geräte-Fingerprints als Sicherheitsnachweis verwenden; die Gerätekennung ist eine zufällige App-Installations-ID und kein Authentifizierungsfaktor.

## Geräteverwaltung

Jede App-Installation erhält beim erfolgreichen nativen Login einen eigenen Geräteeintrag. Die Installationskennung ist eine zufällige App-Installations-ID, keine IMEI und kein Hardware-Fingerabdruck.

Die Geräteverwaltung ist auf zwei Ebenen umgesetzt:

- **Mitarbeiter – Kontoeinstellungen:** sieht ausschließlich die eigenen registrierten Geräte und kann eine Registrierung global widerrufen. Dabei werden alle Token-Familien dieser Installation ungültig; die ausdrücklich widerrufene Installationskennung kann sich nicht erneut anmelden.
- **Teamleitung – Teammitglieder verwalten:** sieht ausschließlich Geräte aktiver Mitglieder des ausgewählten eigenen Teams. Eine vorübergehende Sperre kann aufgehoben werden. Ein dauerhafter Widerruf bleibt für dieses Team bestehen und kann nicht durch die Teamleitung aufgehoben werden.

Teambezogene Sperren werden getrennt vom globalen Gerätewiderruf gespeichert. Sie verhindern mobile Datenzugriffe auf genau dieses Team, lassen die Anmeldung und den Zugriff auf andere Teammitgliedschaften aber bestehen. Die API prüft diese Einschränkung serverseitig bei jeder freigegebenen mobilen Teamdaten-Anfrage; eine reine UI-Sperre wäre nicht ausreichend.

Geräte- und Teamleitungsaktionen werden nicht durch Löschen der Datensätze versteckt. Der aktuelle Status bleibt in den Gerätetabellen nachvollziehbar; Teamleitungsaktionen werden zusätzlich mit Team, Geräteinhaber, identifizierter Teamleitung, Aktion und Zeitpunkt in `audit_events` protokolliert.

Anzuzeigende Metadaten sind datensparsam:
- Gerätename,
- Plattform (Android/iOS),
- App-Version,
- letzte Aktivität,
- Registrierungsstatus.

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

Die oben genannten Endpunkte sind implementiert. Zusätzlich bestehen die browserseitigen Endpunkte `GET /api/v1/account/mobile-devices` und `DELETE /api/v1/account/mobile-devices/{id}` für die eigenen Geräte in den Kontoeinstellungen sowie `GET /api/v1/team/mobile-devices?team_id=…` und `POST /api/v1/team/mobile-devices/manage` für die Teamleitungsverwaltung. Die Teamleitungsendpunkte prüfen die Teamleiterrolle serverseitig und begrenzen Liste und Aktionen auf aktive Mitglieder des ausgewählten Teams.

Die nativen Ursprünge `https://localhost` und `capacitor://localhost` sind für CORS freigegeben; zusätzliche Entwicklungsursprünge können über `mobile.allowed_origins` in `config.local.php` ergänzt werden.

Für Mitarbeiterdaten wird ein separater Pfad verwendet: `/api/v1/mobile/data/…`. Er leitet nur eine feste Positivliste bestehender Mitarbeiter-Endpunkte an die vorhandene Fachlogik weiter. Dazu gehören Kalenderdienste, Monatsstatus, Abwesenheiten, persönliche Frei-Anträge, persönliche Tauschangebote und die Übernahme offener Pooldienste. Verwaltungsendpunkte sind nicht freigegeben; teamweite Leitungslisten werden auch bei Konten mit mehreren Rollen in der mobilen Mitarbeiteransicht ausgeblendet. Die vorhandenen Team- und Rollenprüfungen bleiben maßgeblich.

## Login- und Refresh-Rate-Limits

Alle Zähler liegen in `login_rate_limits`; gespeichert werden ausschließlich SHA-256-Hashes der Bucket-Kennungen. Die Zeitfenster betragen 15 Minuten und beginnen mit dem ersten Fehlversuch.

- IP-Netz: maximal 30 fehlgeschlagene Anmeldungen. IPv4 wird als /32, IPv6 als /64 normalisiert.
- Konto und IP-Netz: maximal 10 Fehlversuche.
- Konto unabhängig von der IP-Adresse: maximal 20 Fehlversuche. Damit hilft ein Wechsel der IPv4-Adresse oder des IPv6-Präfixes nicht beim Umgehen des Kontolimits.
- Mobile Refresh: maximal 60 fehlgeschlagene Versuche je IP-Netz und 10 je gehashtem Refresh-Token. Erfolgreiche Tokenrotationen werden nicht gezählt.
- Aktuelle Passwortbestätigung in `/api/v1/auth/change-password` und `/api/v1/auth/update-profile`: maximal 10 Fehlversuche je Benutzerkonto und zusätzlich 20 je Kombination aus Benutzerkonto und IP-Netz. Beide Endpunkte verwenden dieselben Zähler; ein Wechsel zwischen ihnen umgeht das Limit nicht. IPv6 wird auch hier auf /64 normalisiert. Bei Erreichen des Limits antwortet die API mit HTTP 429 und `Retry-After`.

Ein erfolgreicher Login löscht nur den Zähler für Konto+Netz; der kontoweite Zähler bleibt bestehen. Eine erfolgreiche aktuelle-Passwort-Prüfung löscht die beiden Passwortbestätigungs-Zähler des betreffenden Kontos und Netzes. Alte Zähler werden nach einem Tag gelegentlich bereinigt.

**Proxy-/Manitu-Grenze:** Bis Manitu bestätigt hat, ob und wie ein Reverse Proxy eingesetzt wird, verwendet die Anwendung ausschließlich `REMOTE_ADDR`. `X-Forwarded-For`, `Forwarded` und ähnliche Header werden ohne ausdrückliche Proxy-Konfiguration nicht ausgewertet. Das verhindert Spoofing über frei gesetzte Header. Falls `REMOTE_ADDR` auf dem konkreten Hosting jedoch die gemeinsame Proxy-Adresse statt der Besucheradresse enthält, kann das IP-Netz-Limit mehrere Besucher gemeinsam betreffen. Diese Hosting-Eigenschaft ist noch zu klären.

Die technische Unterstützung für vertrauenswürdige Proxies ist vorbereitet: In `config.local.php` kann unter `mobile.trusted_proxies` eine Liste bestätigter Proxy-IP-Adressen oder CIDR-Netze hinterlegt werden. Erst wenn `REMOTE_ADDR` zu einem dieser Netze gehört, wird die von diesem Proxy gelieferte `X-Forwarded-For`-Kette ausgewertet. Die Proxy-Konfiguration muss die Header-Kette zuverlässig überschreiben oder ergänzen; niemals beliebige Proxy-Netze oder das Internet pauschal als vertrauenswürdig eintragen. Im Beispiel `config.local.example.php` ist die Option kommentiert und standardmäßig deaktiviert.

Für bestehende Datenbanken sind die einmaligen Erweiterungen `database/mysql-mariadb/upgrade-login-rate-limits.sql` bzw. `database/sqlite/upgrade-login-rate-limits.sql` auszuführen. Bei einer frischen Datenbank ist die Erweiterung bereits im vollständigen Schema enthalten.

## Login und Passwortwechsel

- Der bestehende Login-Rate-Limiter wird auch für native Passwortanmeldungen verwendet.
- Fehlerantworten dürfen nicht verraten, ob ein Konto existiert oder deaktiviert ist.
- Deaktivierte Konten erhalten keine nutzbare Geräteanmeldung.
- Konten mit `must_change_password` erhalten zunächst nur einen eingeschränkten Authentifizierungszustand. Bis zum erfolgreichen Passwortwechsel dürfen keine Dienstplan- oder Teamdaten abgerufen werden.
- Der Passwortwechsel muss serverseitig erfolgen. Ein Teamleitungs-Passwortreset und ein selbst ausgeführter Passwortwechsel widerrufen sofort sämtliche nativen Access- und Refresh-Tokens des Benutzerkontos. Die Geräteinstallationen bleiben dabei registriert. Nach dem erzwungenen bzw. selbst ausgeführten Passwortwechsel ist eine erneute Anmeldung mit dem aktuellen Passwort auf derselben Installation möglich.

## Datenbankentwurf

Die vollständige Neuanlage erhält die neuen Tabellen über `database/schema.sql` bzw. `database/sqlite/schema.sql`. Für bestehende Datenbanken werden die gezielten Upgrade-Skripte `database/mysql-mariadb/upgrade-mobile-auth.sql` und `database/sqlite/upgrade-mobile-auth.sql` verwendet; das vollständige Schema darf nicht erneut über eine bestehende Datenbank importiert werden.

Vorgesehene Tabellen:
- `mobile_devices`: Benutzer, Installationskennung, Plattform, Anzeigename, Registrierungs-/Aktivitätszeitpunkt, Widerrufsstatus.
- `mobile_refresh_tokens`: gehashte Refresh-Token, Gerätezuordnung, Token-Familie, gleitende Ablaufzeit, feste Ablaufgrenze der Token-Familie sowie Verbrauchs-/Widerrufszeitpunkt.
- `mobile_access_tokens`: gehashte kurzlebige Zugriffstoken, Gerätezuordnung und Ablaufzeit.
- `app_maintenance_state`: letzter erfolgreicher Lauf der intervallgesteuerten Wartungsaufgaben.
- `mobile_device_team_restrictions`: aktueller teambezogener Sperr-/Widerrufsstatus je Geräteinstallation und Team; die Historie der Aktionen liegt in `audit_events`.

Alle Fremdschlüssel, eindeutigen Kennungen und Indizes werden so angelegt, dass Tokenrotation und Widerruf transaktional und ohne parallele Doppelverwendung erfolgen. Der Index `idx_mobile_refresh_family_expiry` unterstützt die regelmäßige Bereinigung nach Ablauf der Familiengrenze.

### Aufbewahrung und Bereinigung

- Refresh-Token-Datensätze werden erst gelöscht, wenn `family_expires_at` erreicht oder überschritten ist. Das gilt ausdrücklich auch für verbrauchte und widerrufene Tokens: Bis zu diesem Zeitpunkt müssen sie für die Replay-Erkennung auffindbar bleiben.
- Access-Token-Datensätze dürfen nach `expires_at` oder nach einem Widerruf entfernt werden; sie werden nicht zur Refresh-Replay-Erkennung benötigt.
- Geräte- und Audit-Datensätze werden von der Token-Bereinigung nicht verändert.
- `MobileAuthService::runScheduledTokenCleanupIfDue()` prüft bei regulären API-Aufrufen, ob die letzte Bereinigung mindestens 24 Stunden zurückliegt. Nur dann werden bis zu zehn Pakete mit jeweils maximal 1.000 Datensätzen pro Token-Tabelle innerhalb einer Transaktion gelöscht.
- `app_maintenance_state` speichert den letzten erfolgreichen Lauf. Eine Zeilensperre serialisiert parallele PHP-FPM-Aufrufe; dadurch startet nicht jeder Request eine eigene Bereinigung.
- Die Wartung läuft sowohl bei Browser- als auch bei nativen API-Aufrufen. Fehler werden serverseitig protokolliert, blockieren aber nicht die eigentliche Benutzeranfrage.
- Es ist kein Cronjob und keine zusätzliche Serverkonfiguration erforderlich. Die vollständigen Schemata und Upgrade-Skripte legen die Steuerungstabelle samt Startdatensatz an.
- Bestehende MySQL-/MariaDB-Datenbanken erhalten den Familienablaufindex durch `database/mysql-mariadb/upgrade-mobile-auth.sql`; SQLite erhält ihn durch `database/sqlite/upgrade-mobile-auth.sql`. Die vollständigen Schemata enthalten ihn ebenfalls.

## Audit und Datenschutz

- Registrierung, Refresh-Replay, Logout und Widerruf werden sicherheitsrelevant protokolliert. Ein Replay widerruft alle Tokens der Installation, setzt aber nicht `mobile_devices.revoked_at`.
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

## Aktueller Stand der nativen Client-Implementierung

Die native App und die PWA verwenden getrennte Authentifizierungswege. Die PHP-API bleibt für Rollen, Berechtigungen und fachliche Prüfungen maßgeblich.

### Anmeldung und dauerhafte Sitzung

- Das kurzlebige Access-Token (15 Minuten) bleibt ausschließlich im Arbeitsspeicher.
- Der Refresh-Token wird nur dann dauerhaft im Android-Keystore bzw. iOS-Keychain gespeichert, wenn der Benutzer dies beim Login auswählt.
- Es gibt drei Einstellungen: biometrisch entsperren, angemeldet bleiben ohne Biometrie oder keine dauerhafte Anmeldung.
- Bei biometrischer Speicherung wird der Zugriff über `BIOMETRY_CURRENT_SET` geschützt. Bei „Angemeldet bleiben“ wird der native sichere Speicher ohne biometrische Abfrage verwendet.
- Ohne eine der beiden dauerhaften Optionen bleibt der Refresh-Token nur im Arbeitsspeicher. Nach einem App-Neustart ist eine neue Passwortanmeldung erforderlich.
- Ein Speicherfehler führt nicht zu einem unsicheren Fallback: Die aktuelle Sitzung kann weiterlaufen, die dauerhafte Anmeldung wird aber deaktiviert und der gespeicherte Refresh-Token entfernt.
- Die gewählte Einstellung ist ein Komfortwert und enthält selbst kein Geheimnis. Zugangstokens und Refresh-Tokens werden nicht in localStorage, Session Storage oder IndexedDB gespeichert.
- Die PWA verwendet weiterhin die PHP-Sitzung mit Cookie und CSRF-Schutz. Native Plugins werden im Browser/PWA-Modus nicht aufgerufen.

### Mobile Funktionen

- Monatskalender mit persönlicher Ansicht und Teamübersicht sowie Monatsstatus.
- Frei-Anträge aus den Tagesdetails; die vorhandenen PHP-Endpunkte und Geschäftsregeln bleiben maßgeblich.
- Diensttausch: eigener Dienst aus den Tagesdetails auswählen, anschließend den Zieldienst direkt im Teamkalender antippen. Es wird keine separate Zieldienstliste verwendet.
- Persönlicher Monatsdienstplan als iCal für Mitarbeitende und Teamleitungen.
- Gesamter Team-Monatsdienstplan als iCal ausschließlich für Teamleitungen.
- Einzelne Dienste aus den Tagesdetails als Text, PNG-Bild oder PDF über die native Teilen-Funktion teilen.
- iCal- und PDF-Erzeugung liegt in `mobile/src/services/share-formats.js`; Regressionstests prüfen unter anderem CRLF-Zeilenenden, iCal-Escaping sowie PDF-Streamlängen und Querverweise.
- Temporäre Bild- und PDF-Dateien werden im nativen Cache abgelegt und nach Abschluss des Teilen-Vorgangs wieder gelöscht. Beim Logout wird zusätzlich das Verzeichnis `planung-share` entfernt. Fehler beim Aufräumen dürfen die Abmeldung nicht verhindern.

### Geräteverwaltung

- Mitarbeitende können ihre eigenen registrierten Geräte in den Kontoeinstellungen der Webanwendung einsehen und global widerrufen.
- Teamleitungen können Geräte aktiver Mitglieder des ausgewählten Teams in der Web-Verwaltung einsehen, teambezogen sperren bzw. dauerhaft für dieses Team widerrufen.
- Die native App-Oberfläche selbst enthält keine vollständige Geräteverwaltung. Serverseitige API-Prüfungen setzen teambezogene Sperren auch dann durch, wenn ein Client die Oberfläche manipulieren sollte.

### Clientseitige zusätzliche Schutzmaßnahmen

- `mobile/index.html` enthält eine Content Security Policy: Ressourcen standardmäßig nur von `self`, API-Verbindungen zusätzlich zur festgelegten HTTPS-API, keine Inline-Skripte, keine Plugins/Objekte und keine fremde Basis-URL. Inline-Style-Attribute sind für die dynamischen Mitarbeiterfarben ausdrücklich zugelassen; externe Stylesheets bleiben auf `self` beschränkt.
- `mobile/.gitignore` schließt Android-Signaturschlüssel und lokale Build-Konfiguration sowie iOS-/Firebase-Konfigurationsdateien und nutzerspezifische Xcode-/CocoaPods-Verzeichnisse aus. Bereits getrackte Dateien werden durch `.gitignore` nicht nachträglich aus Git entfernt.
- Die native App verwendet keine unsichere Web-Storage-Ausweichlösung für Zugangsdaten oder Tokens.

### Token- und Gerätewiderruf

- Passwortänderung durch den Benutzer und Passwortreset durch die Teamleitung widerrufen die bestehenden Access- und Refresh-Tokens des Kontos, markieren aber nicht die Geräteinstallation als dauerhaft widerrufen. Nach erneuter Passwortprüfung kann dieselbe Installation wieder angemeldet werden.
- Ein Refresh-Replay oder eine erkannte Refresh-Race-Situation widerruft alle Tokens der betroffenen Installation und wird auditiert. Die Geräteinstallation bleibt registriert, damit ein erneuter Login nach erfolgreicher Passwortprüfung möglich ist.
- Nur ein ausdrücklicher globaler Gerätewiderruf durch den Benutzer bzw. ein dafür vorgesehener administrativer Widerruf setzt den dauerhaften Gerätestatus. Eine teambezogene Sperre bleibt auf das betreffende Team begrenzt.

## Noch offen

- iOS-Plattformprojekt erzeugen, bauen und auf einem echten iOS-Gerät abnehmen; die bisher dokumentierten manuellen Ende-zu-Ende-Tests beziehen sich auf Android.
- iOS-Face-ID-Nutzungsbeschreibung in der `Info.plist` ergänzen und native Berechtigungen/Capabilities für beide Plattformen abschließend prüfen.
- Sicherheitsrandfälle wie Refresh-Replay, Tokenablauf, Gerätewiderruf, Biometrieabbruch und Neu-Registrierung zusätzlich auf realen Geräten durchtesten.
- Nach Deployment auf Manitu CORS, Weitergabe des Authorization-Headers und die tatsächliche IP-Adresse in `REMOTE_ADDR` prüfen. Erst nach bestätigter Proxy-Konfiguration dürfen vertrauenswürdige Proxy-Netze eingetragen werden.
- Native Push-Integration ist noch nicht umgesetzt.

Vor einem produktiven Einsatz sind vollständige Tests, ein Sicherheitsreview und eine Prüfung der Plugin-Lizenz-/Releasebedingungen erforderlich.
