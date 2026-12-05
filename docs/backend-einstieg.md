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

Das bevorzugte Webroot ist ausschließlich das Verzeichnis public/. Die Ordner src/, database/, bin/, docs/ und tests/ müssen außerhalb des öffentlich erreichbaren Verzeichnisses liegen.

Wenn der Hoster nur das Repository-Hauptverzeichnis als Webroot zulässt, schützt die dortige .htaccess interne Ordner, die lokale Konfigurationsdatei und leitet öffentliche Anfragen in public/ weiter. Das funktioniert nur bei Apache mit aktivierter Rewrite-Unterstützung und entsprechender AllowOverride-Konfiguration. Die tatsächliche Serverkonfiguration muss beim Hoster geprüft werden.

## 3. Datenbank

Das vollständige Schema liegt in database/schema.sql. Für bereits installierte Datenbanken enthält database/migrations/001_create_shifts.sql die zusätzliche Tabelle für teambezogene Dienstzeiten.

Die Rollen employee und team_lead sind teambezogen. Ein Benutzer kann beide Rollen besitzen und in mehreren Teams unterschiedliche Rollen haben. Es gibt keinen fest eingebauten Einzeladministrator.

Die Tabelle shifts speichert Datum, Beginn, Ende, bisherige Mitarbeiterkennung, Dienstart und optionale Notiz teambezogen. Die Dienstzeiten werden aktuell serverseitig im Klartext verarbeitet; eine clientseitige Verschlüsselung und Schlüsselverwaltung ist weiterhin offen.

## 4. Serverkonfiguration

Die Datenbankverbindung unterstützt zwei Konfigurationswege:

1. Umgebungsvariablen APP_DB_HOST, APP_DB_NAME, APP_DB_USER, APP_DB_PASSWORD und optional APP_DB_PORT;
2. eine lokale Datei config.local.php im Projektverzeichnis, also eine Ebene oberhalb des empfohlenen Webroots public/.

Die lokale Datei muss ein PHP-Array mit einem Abschnitt database zurückgeben. Eine Vorlage ohne Zugangsdaten liegt in config.local.example.php. Die echte Datei wird durch .gitignore ausgeschlossen und durch die Root-.htaccess zusätzlich gesperrt. Sie darf nicht im Verzeichnis public/ liegen.

Umgebungsvariablen haben Vorrang vor den Werten aus der lokalen Datei. Zugangsdaten dürfen niemals in Git eingecheckt oder über HTTP erreichbar abgelegt werden.

## 5. Erstes Teamleiterkonto

Für Shared Hosting ohne SSH steht public/setup.php als geschützte browserbasierte Ersteinrichtung zur Verfügung. Die lokale config.local.php muss dafür außerhalb von public/ liegen und zusätzlich einen zufälligen installer_key mit mindestens 64 Zeichen enthalten. Der Schlüssel darf nicht in Git eingecheckt oder über das Chatfenster geteilt werden.

Die Installationsseite ist ausschließlich über HTTPS erreichbar. Sie prüft CSRF-Token, Installationsschlüssel und Argon2id in der tatsächlichen PHP-FPM-Umgebung. Sie legt Team, Benutzerkonto, Mitgliedschaft und die Rollen employee sowie team_lead in einer Transaktion an. Ein MySQL-Advisory-Lock schützt vor parallelen Erstinstallationen. Sobald Benutzer oder Teams vorhanden sind, wird die Einrichtung verweigert. Nach erfolgreicher Einrichtung ist installer_key aus config.local.php zu entfernen.

Das Passwort muss mindestens 14 Zeichen lang sein. Es wird ausschließlich mit Argon2id gespeichert; ein unsicherer Fallback ist nicht vorgesehen.

Das Skript bin/create-first-team.php bleibt als Alternative für Server mit SSH-/CLI-Zugang erhalten. Es nimmt die Werte APP_BOOTSTRAP_EMAIL, APP_BOOTSTRAP_NAME, APP_BOOTSTRAP_PASSWORD und APP_BOOTSTRAP_TEAM aus Umgebungsvariablen entgegen und ist ausschließlich für die Kommandozeile bestimmt.
## 6. Aktuelle API-Endpunkte

Alle Endpunkte liegen unter /api/v1/.

| Methode | Endpunkt | Zweck |
|---|---|---|
| GET | /auth/csrf | CSRF-Token für die aktuelle Sitzung anfordern |
| POST | /auth/login | Mit E-Mail und Passwort anmelden |
| GET | /auth/me | Aktuelle Benutzeridentität und Teamrollen abrufen |
| POST | /auth/logout | Sitzung beenden |
| POST | /auth/change-password | Eigenes Passwort ändern |
| GET | /team/members?team_id=... | Teammitglieder (Teamleitung) auflisten |
| POST | /team/members | Mitarbeiterkonto anlegen (Teamleitung) |
| GET | /team/shifts?team_id=...&month=YYYY-MM | Gemeinsame Dienstzeiten des Monats abrufen (Teammitglied) |\n| POST | /team/shifts | Dienst speichern (Teamleitung) |
| POST | /team/shifts/import | Vorhandene lokale Dienste einmalig übernehmen (Teamleitung) |\n| POST | /team/shifts/delete | Dienst löschen (Teamleitung) |

Schreibende Anfragen benötigen den Header X-CSRF-Token. Die Sitzung wird serverseitig gehalten; das Cookie ist HttpOnly und SameSite=Strict. Bei HTTPS wird das Secure-Attribut gesetzt.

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

Die Teamleiteroberfläche kann weitere Konten mit E-Mail-Adresse, Anzeigename und Initialpasswort anlegen. Jedes Konto erhält die Rolle employee; optional wird zusätzlich team_lead vergeben. Initialpasswörter müssen mindestens 14 Zeichen lang sein und sind dem Mitarbeiter über einen getrennten sicheren Kanal mitzuteilen. Mitarbeiter können ihr Passwort nach der Anmeldung selbst ändern.

Die vorhandene Anmeldung und Kontenverwaltung sind Entwicklungsbausteine und noch keine vollständige produktive Sicherheitslösung. Insbesondere fehlen derzeit Rate-Limiting, ein sicherer Passwort-Reset durch die Teamleitung, Deaktivierung/Ausscheiden von Konten, eine unabhängige Audit-Sicherung und die Verschlüsselung fachlicher Daten.
