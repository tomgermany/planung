# Mobile-App (Capacitor)

Eigenständige Mitarbeiteroberfläche für Android und als vorbereitete iOS-Plattform. Die bestehende PHP-Anwendung bleibt Backend und fachliche Autorität. Die App verwendet dieselben Konten, Teams und serverseitigen Berechtigungen wie die Browseranwendung.

## Voraussetzungen für die Entwicklung

- Node.js 24 und npm auf dem Entwicklungsrechner (Capacitor 9)
- Für Android: Android Studio, Android SDK und Android Platform Tools
- Für iOS: macOS und Xcode; ein iOS-Gerätebuild und die Geräteabnahme stehen noch aus

Node.js/npm werden nicht auf dem Webserver benötigt.

## Lokal starten und testen

Im Verzeichnis `mobile/`:

```sh
npm install
npm run dev
```

JavaScript-Tests und Produktionsbundle:

```sh
npm test
npm run build
```

Das erzeugte Webbundle liegt in `dist/`.

## Android-App synchronisieren und bauen

Das Android-Plattformprojekt ist bereits vorhanden. Nach Änderungen am Webcode muss zuerst das Bundle gebaut und anschließend in das native Projekt synchronisiert werden:

```sh
npm install
npm test
npm run build
npx cap sync android
```

Danach kann das Projekt in Android Studio geöffnet werden:

```sh
npm run cap:android
```

Alternativ lässt sich die Debug-APK unter Windows mit PowerShell erstellen:

```powershell
cd mobile\android
.\gradlew.bat clean
.\gradlew.bat assembleDebug
```

Die Debug-APK entsteht unter:

`mobile/android/app/build/outputs/apk/debug/app-debug.apk`

### APK auf einem Android-Gerät installieren

Android Platform Tools müssen installiert sein. Wenn `adb` nicht in der PATH-Umgebungsvariable liegt, kann die ausführbare Datei direkt über den üblichen Android-SDK-Pfad aufgerufen werden:

```powershell
$adb = "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe"
& $adb devices
& $adb install -r .\app\build\outputs\apk\debug\app-debug.apk
& $adb shell monkey -p de.tomgermany.planung 1
```

Die Installationsbefehle für die APK werden im Verzeichnis `mobile\android` ausgeführt. Vor dem Installieren muss das Android-Gerät per USB verbunden und die USB-Debugging-Abfrage auf dem Gerät bestätigt sein.

Das native Android-Projekt wird nur einmalig angelegt. `npx cap add android` ist nur erforderlich, wenn das Plattformverzeichnis tatsächlich noch nicht existiert; es ist kein regulärer Schritt bei jedem Update.

## iOS-Plattform

Für iOS sind macOS und Xcode erforderlich. Falls das iOS-Plattformprojekt noch nicht vorhanden ist, wird es einmalig mit `npx cap add ios` angelegt. Anschließend:

```sh
npm run build
npx cap sync ios
npm run cap:ios
```

Vor einem iOS-Gerätebuild sind insbesondere die Face-ID-Nutzungsbeschreibung in `Info.plist`, die nativen Berechtigungen und die Geräteintegration zu prüfen. Die bisher dokumentierten manuellen Ende-zu-Ende-Tests beziehen sich auf Android; eine iOS-Abnahme ist noch offen.

## API-Adresse

Die API-Basisadresse wird zentral in `src/config/api.js` aufgelöst. Für lokale Entwicklung eine Datei `.env` auf Basis von `.env.example` anlegen und `VITE_API_BASE_URL` setzen.

Die Adresse ist derzeit nicht automatisch fernkonfigurierbar. Keine Serveradresse in einzelnen Screens hinterlegen.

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

Verwendet wird `@capgo/capacitor-native-biometric` in der zu Capacitor 9 passenden Hauptversion 9 (MPL-2.0). Die Android-Integration einschließlich biometrischer Sitzungswiederherstellung wurde auf einem realen Gerät getestet. Die iOS-Integration benötigt noch eine eigene Geräteabnahme.

## Aktueller Funktionsumfang

- Monatliche Kalendernavigation
- Umschaltung zwischen persönlicher Ansicht und Teamübersicht
- Native Anmeldung mit optionaler biometrischer Wiederherstellung, optionalem „Angemeldet bleiben“ oder rein sitzungsgebundener Anmeldung
- Echte Monatsdienste und Monatsstatus aus der PHP-API
- Frei-Anträge aus den Tagesdetails
- Persönliche Vorgangsübersicht mit Frei-Antragsverlauf, eingehenden und ausgehenden Tauschangeboten, Dienstplanänderungen und eigenen Abwesenheiten
- Frei-Anträge, Tauschangebote und Dienstplanänderungen werden in Vorgänge auf den im Kalender ausgewählten Monat begrenzt; Abwesenheiten bleiben jahresweit sichtbar
- Eingehende Tauschangebote können angenommen oder abgelehnt werden; die Umsetzung des Tauschs bleibt Aufgabe der Teamleitung
- Navigation mit Kalender, Vorgänge und Mehr; Kontoeinstellungen und Geräteverwaltung verbleiben in der PHP-Webanwendung
- Kalenderbasierte Diensttausch-Auswahl: eigenen Dienst aus den Tagesdetails wählen und den Zieldienst direkt im Kalender antippen
- Persönlicher Monatsdienstplan als iCal-Datei für Mitarbeiter und Teamleitung
- Gesamter Team-Monatsdienstplan als iCal-Datei ausschließlich für Teamleitungen
- Einzelne Dienste aus den Tagesdetails als Text, PNG-Bild oder PDF teilen
- Mitarbeiterfarben aus dem bestehenden Backend, inklusive Teamlegende
- Anzeige der Dienstzeiten und Fortsetzung über Mitternacht

Nicht in der mobilen Oberfläche integriert sind die vollständige Geräteverwaltung und native Push-Integration. Die Geräteverwaltung erfolgt derzeit über die Kontoeinstellungen bzw. die Team-Verwaltungsseite der Webanwendung. Die App benötigt für aktuelle Kalender- und Vorgangsdaten eine Internetverbindung.

## Kalenderexport und Teilen

Die native Teilen-Funktion verwendet `@capacitor/share` und `@capacitor/filesystem`, damit Android und iOS ihre systemeigenen Teilen-Menüs einschließlich Dateifreigabe öffnen. Temporäre PNG-/PDF-Dateien werden nach Abschluss des Teilen-Aufrufs aus `Directory.Cache` gelöscht; beim Logout wird zusätzlich das Verzeichnis `planung-share` entfernt. Die mobilen Exportfunktionen verwenden ausschließlich die bereits für den angemeldeten Benutzer und das ausgewählte Team geladenen Monatsdienste. Persönliche iCal-Dateien enthalten nur Dienste des angemeldeten Kontos. Der Team-iCal-Export wird in der Oberfläche nur für Teamleitungen des aktuell ausgewählten Teams angeboten. Einzelne Dienste können aus den Tagesdetails als Text, PNG oder PDF geteilt werden. Das Betriebssystem stellt kompatible Teilen-Ziele bereit; falls die Dateifreigabe nicht unterstützt wird, wird die Datei stattdessen zum Download angeboten.

## Persönliche Vorgangsübersicht

Die mobile Vorgangsübersicht fragt Frei-Anträge, Tauschangebote und Dienstplanänderungen ausschließlich für den im Kalender ausgewählten Monat ab; die Monatsfilterung erfolgt bereits serverseitig in den Datenbankabfragen. Abwesenheiten bleiben dagegen als persönliche Jahresübersicht sichtbar. Alle Bereiche beziehen sich ausschließlich auf das angemeldete Konto. Die gesonderte Dienstplanänderungsansicht liest ausschließlich tatsächliche Dienständerungen aus `audit_events`, die nach der ersten Veröffentlichung eines Monats entstanden sind. Ein genehmigter Frei-Antrag erscheint dort als Dienstlöschung; ein umgesetzter Tausch als Löschung und Neuanlage der betroffenen Dienste. Der fachliche Status der Anträge und Angebote wird weiterhin ausschließlich aus `free_requests` und `shift_swap_offers` bezogen. Die persönliche Abwesenheitsroute gibt nur Zeitraum, Abwesenheitskategorie und Planungsstatus zurück; interne Notizen und Freitextgründe werden nicht abgefragt. Für „Sonstiges“ werden insbesondere keine konkreten Anlässe wie Krankheit oder Elternzeit ausgegeben. Die vorhandene Teamleitungsroute zur Einsicht in vertrauliche Abwesenheitsdetails wird von der mobilen App nicht verwendet.

## Content Security Policy und native Projektdateien

`index.html` setzt eine CSP mit `default-src 'self'`, begrenztem `connect-src` zur API, `script-src 'self'`, `style-src 'self'`, `object-src 'none'` und `base-uri 'none'`. Inline-Style-Attribute sind ausschließlich für dynamische Kalenderfarben zugelassen (`style-src-attr 'unsafe-inline'`); Inline-Skripte bleiben gesperrt.

`mobile/.gitignore` schließt unter anderem Android-Keystores, `keystore.properties`, `local.properties`, `google-services.json`, `GoogleService-Info.plist`, `Pods/` und `xcuserdata/` aus. Das verhindert neue versehentliche Commits dieser lokalen bzw. vertraulichen Dateien; bereits getrackte Dateien müssen separat aus Git entfernt werden.

## Sicherheitshinweis

Die vorhandene PHP-Cookie-/CSRF-Anmeldung wird nicht als native Authentifizierung verwendet. Die native API nutzt einen getrennten, widerrufbaren Token- und Gerätefluss. Erlaubte Capacitor-Ursprünge sind serverseitig begrenzt; für lokale Vite-Entwicklung muss `http://localhost:5173` bei Bedarf in `mobile.allowed_origins` der lokalen Serverkonfiguration ergänzt werden. Zugangsdaten oder Tokens dürfen nicht in Web-Storage abgelegt werden.
