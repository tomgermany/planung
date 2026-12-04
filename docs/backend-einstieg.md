# PHP-Backend und API-Einstieg

**Status:** Entwicklungsgrundlage, noch keine Produktivfreigabe.

## 1. Voraussetzungen

- PHP 8.2 oder neuer;
- PDO und PDO-MySQL;
- MySQL 8.0 oder kompatibles MariaDB;
- HTTPS;
- Argon2id-Unterstützung für die Einrichtung des ersten Kontos.

Der Webserver benötigt kein Node.js. Die JavaScript-Dateien werden statisch vom Webserver ausgeliefert.

## 2. Öffentliche und interne Dateien

Das bevorzugte Webroot ist ausschließlich das Verzeichnis `public/`. Die Ordner `src/`, `database/`, `bin/`, `docs/` und `tests/` müssen außerhalb des öffentlich erreichbaren Verzeichnisses liegen.

Wenn der Hoster nur das Repository-Hauptverzeichnis als Webroot zulässt, schützt die dortige `.htaccess` interne Ordner und leitet öffentliche Anfragen in `public/` weiter. Das funktioniert nur bei Apache mit aktivierter Rewrite-Unterstützung und entsprechender AllowOverride-Konfiguration. Die tatsächliche Serverkonfiguration muss beim Hoster geprüft werden.

## 3. Datenbank

Das Schema liegt in `database/schema.sql`. Es legt zunächst Teams, Benutzerkonten, Teammitgliedschaften, Rollen und eine erste Audit-Tabelle an.

Die Rollen `employee` und `team_lead` sind teambezogen. Ein Benutzer kann beide Rollen besitzen und in mehreren Teams unterschiedliche Rollen haben. Es gibt keinen fest eingebauten Einzeladministrator.

Das Schema enthält noch keine fachlichen Dienstplandaten. Diese werden erst ergänzt, wenn das Verschlüsselungsformat und die Schlüsselverwaltung umgesetzt sind.

## 4. Serverkonfiguration

Die Datenbankverbindung liest diese Umgebungsvariablen:

- `APP_DB_HOST`
- `APP_DB_NAME`
- `APP_DB_USER`
- `APP_DB_PASSWORD`

Die Werte dürfen nicht in Git eingecheckt oder über HTTP erreichbar abgelegt werden. Falls der Hoster keine Umgebungsvariablen für PHP anbietet, muss eine Konfigurationsdatei außerhalb des Webroots eingebunden werden; diese Anpassung ist vor dem Deployment vorzunehmen.

## 5. Erstes Teamleiterkonto

Das Skript `bin/create-first-team.php` ist ausschließlich für die Kommandozeile bestimmt. Es legt nur dann ein Konto an, wenn die Benutzertabelle noch leer ist. Das Passwort wird mit Argon2id gehasht; ein unsicherer Fallback ist nicht vorgesehen.

Benötigte zusätzliche Umgebungsvariablen:

- `APP_BOOTSTRAP_EMAIL`
- `APP_BOOTSTRAP_NAME`
- `APP_BOOTSTRAP_PASSWORD`
- `APP_BOOTSTRAP_TEAM`

Das Passwort muss mindestens 14 Zeichen lang sein. Nach der einmaligen Ausführung sind die Bootstrap-Variablen zu entfernen. Das Skript darf nicht als Web-Endpunkt eingebunden werden.

## 6. Aktuelle API-Endpunkte

Alle Endpunkte liegen unter `/api/v1/`.

| Methode | Endpunkt | Zweck |
|---|---|---|
| GET | `/auth/csrf` | CSRF-Token für die aktuelle Sitzung anfordern |
| POST | `/auth/login` | Mit E-Mail und Passwort anmelden |
| GET | `/auth/me` | Aktuelle Benutzeridentität und Teamrollen abrufen |
| POST | `/auth/logout` | Sitzung beenden |
| POST | `/auth/change-password` | Eigenes Passwort ändern |
| GET | `/team/members?team_id=...` | Teammitglieder (Teamleitung) auflisten |
| POST | `/team/members` | Mitarbeiterkonto anlegen (Teamleitung) |

Schreibende Anfragen benötigen den Header `X-CSRF-Token`. Die Sitzung wird serverseitig gehalten; das Cookie ist HttpOnly und SameSite=Strict. Bei HTTPS wird das Secure-Attribut gesetzt.

## 7. Noch offene Sicherheitsarbeiten

Vor einer Produktivfreigabe sind mindestens erforderlich:

- Rate-Limiting und Schutz gegen automatisierte Anmeldeversuche;
- Passwortänderung und sicherer Passwort-Reset;
- serverseitige Autorisierung für jeden fachlichen API-Endpunkt;
- Audit-Protokollierung mit unabhängiger Sicherung;
- vollständige Schlüsselverwaltung und clientseitige Verschlüsselung;
- sichere Konfiguration und Prüfung der PHP-Sitzung beim tatsächlichen Hoster;
- Tests für Rollen- und Objektzugriffe;
- Sicherheitsreview und Wiederherstellungstest.

Die Teamleiteroberfläche kann weitere Konten mit E-Mail-Adresse, Anzeigename und Initialpasswort anlegen. Jedes Konto erhält die Rolle `employee`; optional wird zusätzlich `team_lead` vergeben. Initialpasswörter müssen mindestens 14 Zeichen lang sein und sind dem Mitarbeiter über einen getrennten sicheren Kanal mitzuteilen. Mitarbeiter können ihr Passwort nach der Anmeldung selbst ändern.

Die vorhandene Anmeldung und Kontenverwaltung sind Entwicklungsbausteine und noch keine vollständige produktive Sicherheitslösung. Insbesondere fehlen derzeit Rate-Limiting, ein sicherer Passwort-Reset durch die Teamleitung, Deaktivierung/Ausscheiden von Konten, eine unabhängige Audit-Sicherung und die Verschlüsselung fachlicher Daten.
