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

## Native Anmeldung und Biometrie

- Native Anmeldung über `/api/v1/mobile/auth/login`; die PWA nutzt weiterhin PHP-Sitzung und CSRF.
- Access-Token bleibt ausschließlich im Arbeitsspeicher und läuft nach 15 Minuten ab.
- Nur der Refresh-Token wird im iOS-Keychain bzw. Android-Keystore abgelegt.
- Das Lesen des Refresh-Tokens verlangt `BIOMETRY_CURRENT_SET` (Face ID/Touch ID/Fingerabdruck). Nach Änderung der registrierten biometrischen Merkmale ist eine erneute Passwortanmeldung nötig.
- Refresh-Tokens werden bei jeder Verwendung rotiert. Der Client bündelt parallele Refresh-Aufrufe, damit kein Token versehentlich doppelt verwendet wird.
- PWA/Web wird vor jedem Plugin-Aufruf abgewiesen; es gibt keinen localStorage-Fallback.
- Wenn ein Gerät keine nutzbare Biometrie besitzt oder der Secure Storage nicht verfügbar ist, wird der Login nicht unsicher herabgestuft: Der Benutzer bleibt nur bis zum Ablauf des 15-Minuten-Access-Tokens angemeldet und muss sich danach erneut mit Passwort anmelden.

Verwendet wird `@capgo/capacitor-native-biometric` in der zu Capacitor 9 passenden Hauptversion 9 (MPL-2.0). Die native Plugin-Integration muss nach Erzeugung der Android-/iOS-Projekte noch auf echten Geräten geprüft werden. Insbesondere die iOS-Face-ID-Nutzungsbeschreibung in `Info.plist` ist vor einem iOS-Gerätebuild zu ergänzen.

## Aktueller Funktionsumfang

- Monatliche Kalendernavigation
- Umschaltung zwischen „Meine Dienste“ und „Team“
- Login-Oberfläche für native App und PWA
- native Tokenverwaltung mit biometrisch geschütztem Refresh-Token
- explizite Abmeldung
- zentraler API-Client mit getrennten nativen/PWA-Authentifizierungswegen
- echte Monatsdienste aus der PHP-API
- Umschaltung zwischen persönlichen Diensten und Teamübersicht
- Persönlicher Monatsdienstplan als iCal-Datei für Mitarbeiter und Teamleitung
- Gesamter Team-Monatsdienstplan als iCal-Datei ausschließlich für Teamleitungen
- Einzelne Dienste aus den Tagesdetails als Text, PNG-Bild oder PDF teilen
- Mitarbeiterfarben aus dem bestehenden Backend, inklusive Teamlegende
- Anzeige der Dienstzeiten und Fortsetzung über Mitternacht
- CI-Prüfung des Webbundles und der PWA-Speicherschutz-Grenze

Noch nicht in der mobilen Oberfläche integriert sind Frei-Anträge, Diensttausch, vollständige Geräteverwaltung und native Push-Integration. Die mobile Kalenderoberfläche ist jetzt an die echte API angebunden; sie verwendet keine erfundenen Beispieldienste.

## Kalenderexport und Teilen

Die native Teilen-Funktion verwendet `@capacitor/share` und `@capacitor/filesystem`, damit Android und iOS ihre systemeigenen Teilen-Menüs einschließlich Dateifreigabe öffnen. Die mobilen Exportfunktionen verwenden ausschließlich die bereits für den angemeldeten Benutzer und das ausgewählte Team geladenen Monatsdienste. Persönliche iCal-Dateien enthalten nur Dienste des angemeldeten Kontos. Der Team-iCal-Export wird in der Oberfläche nur für Teamleitungen des aktuell ausgewählten Teams angeboten. Einzelne Dienste können aus den Tagesdetails als Text, PNG oder PDF geteilt werden. Das Betriebssystem stellt kompatible Teilen-Ziele bereit; falls die Dateifreigabe nicht unterstützt wird, wird die Datei stattdessen zum Download angeboten.

## Sicherheitshinweis

Die vorhandene PHP-Cookie-/CSRF-Anmeldung wird nicht als native Authentifizierung verwendet. Die native API nutzt einen getrennten, widerrufbaren Token- und Gerätefluss. Erlaubte Capacitor-Ursprünge sind serverseitig begrenzt; für lokale Vite-Entwicklung muss `http://localhost:5173` bei Bedarf in `mobile.allowed_origins` der lokalen Serverkonfiguration ergänzt werden. Zugangsdaten oder Tokens dürfen nicht in Web-Storage abgelegt werden.
