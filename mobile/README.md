# Mobile-App (Capacitor)

Eigenständige Mitarbeiteroberfläche für Android, iOS und perspektivisch PWA. Die bestehende PHP-Anwendung bleibt Backend und fachliche Autorität.

## Voraussetzungen

- Node.js LTS und npm auf dem Entwicklungsrechner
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
```

Das erzeugte Bundle liegt in `dist/`.

## Capacitor vorbereiten

Nach dem ersten erfolgreichen Build können die nativen Plattformen ergänzt werden:

```sh
npm install @capacitor/android @capacitor/ios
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

## Aktueller Funktionsumfang

- Monatliche Kalendernavigation
- Umschaltung zwischen „Meine Dienste“ und „Team“
- responsive mobile Oberfläche mit sicherer Berücksichtigung von Safe Areas
- zentraler API-Client als Integrationspunkt

Die PHP-API für native Anmeldung, Tokenrotation und die eigene Geräteverwaltung ist als Backend-Grundlage vorhanden. Noch nicht in der mobilen Oberfläche integriert sind Login, sichere Tokenablage, echte Dienstplandaten, Mitarbeiterfarben aus der API, Frei-Anträge, Diensttausch und native Push-Integration. Die Kalenderansicht zeigt deshalb ausdrücklich keine erfundenen Beispieldienste.

## Sicherheitshinweis

Die vorhandene PHP-Cookie-/CSRF-Anmeldung wird nicht als native Authentifizierung verwendet. Die native API nutzt einen getrennten, widerrufbaren Token- und Gerätefluss. Erlaubte Capacitor-Ursprünge sind serverseitig begrenzt; für lokale Vite-Entwicklung muss `http://localhost:5173` bei Bedarf in `mobile.allowed_origins` der lokalen Serverkonfiguration ergänzt werden. Zugangsdaten oder Tokens dürfen nicht in Web-Storage abgelegt werden.
