# Mobile-App (Capacitor)

Eigenständige Mitarbeiteroberfläche für Android, iOS und perspektivisch PWA. Die bestehende PHP-Anwendung bleibt Backend und fachliche Autorität.

## Voraussetzungen

- Node.js 24 und npm auf dem Entwicklungsrechner (Capacitor 9)
- Für Android: Android Studio und Android SDK
- Für iOS: macOS und Xcode (alternativ ein geeigneter macOS-Builddienst)

Node.js/npm werden nicht auf Manitu benötigt.

## Lokal starten

Im Verzeichnis `mobile/`:

```sh
npm install
npm run dev
```

## Produktions-Webbundle bauen

```sh
npm run build
npm test
```

Das erzeugte Bundle liegt in `dist/`.

## Capacitor vorbereiten

Die Android- und iOS-Pakete sind bereits in `package.json` enthalten. Nach dem ersten erfolgreichen Build:

```sh
npx cap add android
npx cap add ios
npx cap sync
```

Android Studio bzw. Xcode öffnen:

```sh
npm run cap:android
npm run cap:ios
```

Die nativen Projektordner werden erst durch `cap add` erzeugt. Die iOS-Plattform kann auf Windows nicht lokal gebaut oder signiert werden.

## API-Adresse

Die API-Basisadresse wird zentral in `src/config/api.js` aufgelöst. Für lokale Entwicklung eine Datei `.env` auf Basis von `.env.example` anlegen und `VITE_API_BASE_URL` setzen.

Die Adresse ist derzeit noch nicht automatisch fernkonfigurierbar. Ein späterer URL-/Domainwechselmechanismus bleibt eine geplante Erweiterung. Keine Serveradresse in einzelnen Screens hinterlegen.

## PWA-Grundlage

Das Projekt enthält ein Web-App-Manifest und einen Service Worker. Der Service Worker cached ausschließlich die statische App-Shell; API-Aufrufe und personenbezogene Dienstplandaten werden ausdrücklich nicht offline gespeichert. Für Installation und Service Worker ist HTTPS erforderlich (außer localhost).

## Native Anmeldung und Sitzungsoptionen

- Native Anmeldung über `/api/v1/mobile/auth/login`; die PWA nutzt weiterhin PHP-Sitzung und CSRF.
- Access-Token bleibt ausschließlich im Arbeitsspeicher und läuft nach 15 Minuten ab.
- Der Refresh-Token wird nur bei ausdrücklicher Auswahl dauerhaft im iOS-Keychain bzw. Android-Keystore abgelegt.
- Zur Auswahl stehen biometrisches Entsperren (`BIOMETRY_CURRENT_SET`), „Angemeldet bleiben“ ohne Biometrie oder keine dauerhafte Anmeldung.
- Ohne dauerhafte Anmeldung bleibt der Refresh-Token nur im Arbeitsspeicher; nach einem vollständigen App-Neustart ist eine neue Passwortanmeldung erforderlich.
- Refresh-Tokens werden bei jeder Verwendung rotiert. Der Client bündelt parallele Refresh-Aufrufe, damit kein Token versehentlich doppelt verwendet wird.
- PWA/Web wird vor jedem Plugin-Aufruf abgewiesen. Es gibt keinen localStorage-Fallback für Zugangsdaten oder Tokens; dort wird nur die nicht geheime Auswahl zur Sitzungswiederherstellung gespeichert.
- Bei fehlender Biometrie oder einem Fehler des sicheren Speichers wird nicht auf ungeschützte Token-Speicherung ausgewichen.
- Logout entfernt den Refresh-Token, setzt die Wiederanmeldeoption zurück und bereinigt den temporären nativen Teilen-Cache.

Verwendet wird `@capgo/capacitor-native-biometric` in der zu Capacitor 9 passenden Hauptversion 9 (MPL-2.0). Die native Plugin-Integration muss auf echten Android- und iOS-Geräten geprüft werden. Insbesondere die iOS-Face-ID-Nutzungsbeschreibung in `Info.plist` ist vor einem iOS-Gerätebuild zu ergänzen.

## Aktueller Funktionsumfang

- Monatliche Kalendernavigation
- Umschaltung zwischen „Meine Dienste“ und „Team“
- Login-Oberfläche für native App und PWA
- native Tokenverwaltung mit optionaler biometrischer Speicherung, optionalem „Angemeldet bleiben“ oder rein sitzungsgebundener Anmeldung
- explizite Abmeldung
- zentraler API-Client mit getrennten nativen/PWA-Authentifizierungswegen
- echte Monatsdienste aus der PHP-API
- Umschaltung zwischen persönlichen Diensten und Teamübersicht
- Frei-Anträge aus den Tagesdetails über die vorhandenen PHP-API-Endpunkte
- zentrale Vorgangsübersicht mit persönlichem Frei-Antragsverlauf, eingehenden und ausgehenden Tauschangeboten sowie eigenen Abwesenheiten (Urlaub, Fortbildung, Freizeit, Sonstiges; Status Fest/Vorläufig)
- eingehende Tauschangebote können in der App angenommen oder abgelehnt werden; die Umsetzung des Tauschs bleibt Aufgabe der Teamleitung
- Navigation mit Kalender, Vorgänge und Mehr; Kontoeinstellungen/Geräteverwaltung verbleiben bis zur separaten mobilen Umsetzung in der PHP-Webanwendung
- kalenderbasierte Diensttausch-Auswahl: eigenen Dienst aus den Tagesdetails wählen und den Zieldienst direkt im Kalender antippen
- Persönlicher Monatsdienstplan als iCal-Datei für Mitarbeiter und Teamleitung
- Gesamter Team-Monatsdienstplan als iCal-Datei ausschließlich für Teamleitungen
- Einzelne Dienste aus den Tagesdetails als Text, PNG-Bild oder PDF teilen
- Mitarbeiterfarben aus dem bestehenden Backend, inklusive Teamlegende
- Anzeige der Dienstzeiten und Fortsetzung über Mitternacht
- CI-Prüfung des Webbundles und der PWA-Speicherschutz-Grenze

Nicht in der mobilen Oberfläche integriert sind die vollständige Geräteverwaltung und native Push-Integration. Die Geräteverwaltung erfolgt derzeit über die Kontoeinstellungen bzw. die Team-Verwaltungsseite der Webanwendung. Die mobile Kalenderoberfläche verwendet echte API-Daten und keine erfundenen Beispieldienste.

## Kalenderexport und Teilen

Die native Teilen-Funktion verwendet `@capacitor/share` und `@capacitor/filesystem`, damit Android und iOS ihre systemeigenen Teilen-Menüs einschließlich Dateifreigabe öffnen. Temporäre PNG-/PDF-Dateien werden nach Abschluss des Teilen-Aufrufs aus `Directory.Cache` gelöscht; beim Logout wird zusätzlich das Verzeichnis `planung-share` entfernt. Die mobilen Exportfunktionen verwenden ausschließlich die bereits für den angemeldeten Benutzer und das ausgewählte Team geladenen Monatsdienste. Persönliche iCal-Dateien enthalten nur Dienste des angemeldeten Kontos. Der Team-iCal-Export wird in der Oberfläche nur für Teamleitungen des aktuell ausgewählten Teams angeboten. Einzelne Dienste können aus den Tagesdetails als Text, PNG oder PDF geteilt werden. Das Betriebssystem stellt kompatible Teilen-Ziele bereit; falls die Dateifreigabe nicht unterstützt wird, wird die Datei stattdessen zum Download angeboten.

## Content Security Policy und native Projektdateien

`index.html` setzt eine CSP mit `default-src 'self'`, begrenztem `connect-src` zur API, `script-src 'self'`, `style-src 'self'`, `object-src 'none'` und `base-uri 'none'`. Inline-Style-Attribute sind ausschließlich für dynamische Kalenderfarben zugelassen (`style-src-attr 'unsafe-inline'`); Inline-Skripte bleiben gesperrt.

`mobile/.gitignore` schließt unter anderem Android-Keystores, `keystore.properties`, `local.properties`, `google-services.json`, `GoogleService-Info.plist`, `Pods/` und `xcuserdata/` aus. Das verhindert neue versehentliche Commits dieser lokalen bzw. vertraulichen Dateien; bereits getrackte Dateien müssen separat aus Git entfernt werden.

## Sicherheitshinweis

Die vorhandene PHP-Cookie-/CSRF-Anmeldung wird nicht als native Authentifizierung verwendet. Die native API nutzt einen getrennten, widerrufbaren Token- und Gerätefluss. Erlaubte Capacitor-Ursprünge sind serverseitig begrenzt; für lokale Vite-Entwicklung muss `http://localhost:5173` bei Bedarf in `mobile.allowed_origins` der lokalen Serverkonfiguration ergänzt werden. Zugangsdaten oder Tokens dürfen nicht in Web-Storage abgelegt werden.

## Persönliche Vorgangsübersicht

Die mobile Vorgangsübersicht fragt Frei-Anträge, Tauschangebote und Dienstplanänderungen ausschließlich für den im Kalender ausgewählten Monat ab; die Monatsfilterung erfolgt bereits serverseitig in den Datenbankabfragen. Abwesenheiten bleiben dagegen als persönliche Jahresübersicht sichtbar. Alle Bereiche beziehen sich ausschließlich auf das angemeldete Konto. Die gesonderte Dienstplanänderungsansicht liest ausschließlich tatsächliche Dienständerungen aus `audit_events`, die nach der ersten Veröffentlichung eines Monats entstanden sind. Ein genehmigter Frei-Antrag erscheint dort als Dienstlöschung; ein umgesetzter Tausch als Löschung und Neuanlage der betroffenen Dienste. Der fachliche Status der Anträge und Angebote wird weiterhin ausschließlich aus `free_requests` und `shift_swap_offers` bezogen. Die persönliche Abwesenheitsroute gibt nur Zeitraum, Abwesenheitskategorie und Planungsstatus zurück; interne Notizen und Freitextgründe werden nicht abgefragt. Für „Sonstiges“ werden insbesondere keine konkreten Anlässe wie Krankheit oder Elternzeit ausgegeben. Die vorhandene Teamleitungsroute zur Einsicht in vertrauliche Abwesenheitsdetails wird von der mobilen App nicht verwendet.
