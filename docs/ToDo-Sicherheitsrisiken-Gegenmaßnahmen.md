# ToDo – Sicherheitsrisiken und Gegenmaßnahmen

**Stand:** 20.12.2026
**Zweck:** Ergebnis einer Bedrohungsanalyse aus Angreiferperspektive (Code-Review von Web-Anwendung, mobiler App, Infrastruktur und Betrieb). Ergänzt die Freigabekriterien in [Architektur-und-Sicherheit.md](Architektur-und-Sicherheit.md), Abschnitt 7, um konkrete, priorisierte Maßnahmen.

Die Anwendung ist grundsätzlich solide gebaut: durchgängig parametrisierte Datenbankzugriffe, Argon2id-Passwort-Hashing, serverseitiges CSRF-Token mit konstanter Vergleichszeit, strikte Session-Cookies, Rate-Limiting und konsequentes HTML-Escaping. Die folgenden Punkte sind keine akuten Lücken im Code, sondern Stellen, an denen ein Angreifer realistisch ansetzen würde – organisatorisch, im Betriebsumfeld oder an Stellen, die bewusste Entscheidungen offenlassen.

## Status auf einen Blick

| # | Risiko | Priorität | Status |
|---|---|---|---|
| 1 | Produktivdomain im öffentlichen Repository sichtbar | hoch | ✅ erledigt (CSP in `mobile/index.html` auf Platzhalter umgestellt) |
| 2 | DocumentRoot-/`.htaccess`-Schutz nur unter Apache wirksam | hoch | offen |
| 3 | Kein zweiter Faktor (2FA/MFA) | hoch | offen |
| 4 | Keine Benachrichtigung bei sicherheitsrelevanten Kontoereignissen | hoch | offen |
| 5 | Langsames, verteiltes Brute-Force bleibt unentdeckt | mittel | offen |
| 6 | Proxy-/NAT-Problem bei `REMOTE_ADDR` (Manitu) ungeklärt | mittel | offen (bereits in Architekturdokument vermerkt) |
| 7 | ntfy-Topic als einziger Schutz der Teamnachrichten | mittel | offen |
| 8 | Audit-Log nicht manipulationssicher | mittel | offen (bereits als Freigabekriterium vermerkt) |
| 9 | Destruktive Reset-Skripte ohne zusätzliche Zugriffsschranke | mittel | offen |
| 10 | Kein Root-/Jailbreak-Check in der mobilen App | niedrig | offen |
| 11 | Kein serverseitiges Sofort-Invalidieren bei Geräteverlust (nur bei nächstem API-Aufruf) | niedrig | offen |
| 12 | Ungepinnte Abhängigkeiten der mobilen App (`^9.0.0`) | niedrig | offen |
| 13 | Passwortverteilung bei Neuanlage ist rein organisatorisch | niedrig | offen |

## 1. Produktivdomain im öffentlichen Repository sichtbar — erledigt

Die Content-Security-Policy in `mobile/index.html` enthielt die echte Domain im Klartext (`connect-src … https://<Domain>`) und war damit für jeden Leser des öffentlichen Repositories sichtbar – eine fertige Zieladresse für Phishing oder gezielte Angriffe. Der Eintrag wurde zwischenzeitlich durch einen Platzhalter ersetzt.

**Weiterhin zu beachten:** Künftige Commits, Screenshots, Issue-Kommentare oder Testdaten dürfen ebenfalls keine echte Domain, keine echten Zugangsdaten und keine realen Namen enthalten, solange das Repository öffentlich ist.

## 2. DocumentRoot-/`.htaccess`-Schutz nur unter Apache wirksam

Die Sperre für `src/`, `database/`, `docs/`, `tests/`, `.git` usw. in der mitgelieferten `.htaccess` wirkt nur, wenn der Webserver Apache mit `mod_rewrite` ist und `AllowOverride` das zulässt. Bei einem anderen Webserver (z. B. nginx) oder einer abweichenden Hoster-Konfiguration griffe diese Sperre nicht, und bei falsch gesetztem DocumentRoot lägen Quellcode, Datenbankschema und Dokumentation offen im Netz.

**Maßnahmen:**
- DocumentRoot zwingend auf `public/` setzen (das ist bereits die empfohlene Variante) und die `.htaccess`-Ausweichlösung nur als Rückfallebene behandeln.
- Nach jedem Deployment aktiv prüfen, dass `/src/…`, `/database/…`, `/docs/…`, `/.git/config` über HTTP mit 403/404 antworten – nicht nur einmalig, sondern wiederkehrend (z. B. als Checklistenpunkt in `betrieb.md`, Abschnitt 5, oder automatisiert).

## 3. Kein zweiter Faktor (2FA/MFA)

Ein erbeutetes Passwort (Phishing, Wiederverwendung aus einem fremden Datenleck) genügt aktuell für vollen Zugriff auf ein Konto, einschließlich Teamleitungsrechten.

**Maßnahme:** Zumindest für Konten mit der Rolle `team_lead` eine TOTP-basierte Zweitfaktor-Prüfung ergänzen (z. B. mit einer PHP-Bibliothek für RFC 6238); für Mitarbeiterkonten optional anbieten.

## 4. Keine Benachrichtigung bei sicherheitsrelevanten Kontoereignissen

Login von neuem Gerät, Passwortänderung, Geräte-Widerruf und Passwort-Reset durch die Teamleitung laufen ohne Information an den betroffenen Menschen. Ein unbemerkter Kontomissbrauch bliebe damit lange unentdeckt.

**Maßnahme:** E-Mail-Benachrichtigung bei diesen Ereignissen einführen, sobald ein Mailversand-Kanal zur Verfügung steht (siehe auch Architektur-und-Sicherheit.md, offener Punkt „E-Mail und persönliche Push“).

## 5. Langsames, verteiltes Brute-Force bleibt unentdeckt

Die bestehenden Rate-Limits (z. B. 20 Fehlversuche je Konto in 15 Minuten) verhindern schnelle Angriffe, aber nicht einen sehr langsamen Versuch über viele Tage oder über viele verschiedene Konten/IP-Adressen hinweg. Es gibt kein CAPTCHA und keine übergreifende Anomalieerkennung.

**Maßnahme:** Optional eine langfristige, lose Zähllogik ergänzen (z. B. Tages- oder Wochenfenster zusätzlich zum bestehenden 15-Minuten-Fenster) sowie ein CAPTCHA ab einer bestimmten Fehlversuchsschwelle.

## 6. Proxy-/NAT-Problem bei `REMOTE_ADDR` (Manitu)

Bereits in Architektur-und-Sicherheit.md als offener Punkt vermerkt: Liefert Manitu eine gemeinsame Proxy-Adresse als `REMOTE_ADDR`, können IP-Netz-Limits viele echte Nutzer gemeinsam betreffen oder – umgekehrt – von einem Angreifer zur gezielten Umgehung genutzt werden.

**Maßnahme:** Mit Manitu klären, ob und wie ein Reverse Proxy eingesetzt wird, bevor `mobile.trusted_proxies` befüllt wird; bis dahin aufmerksam beobachten, ob Nutzer unerwartet Rate-Limit-Fehler melden.

## 7. ntfy-Topic als einziger Schutz der Teamnachrichten

Wird der öffentliche Standarddienst `ntfy.sh` ohne Zugriffstoken verwendet, ist der Topic-Name „geheim durch Unwissenheit“. Wird er erraten, versehentlich geteilt (Screenshot, Chat) oder mitgeschnitten, kann jeder mitlesen, wann wer Urlaub hat oder ein Dienst getauscht wurde.

**Maßnahme:** Grundsätzlich einen Zugriffstoken je Team-Topic vergeben, auch bei Nutzung von `ntfy.sh`; langfristig Betrieb eines eigenen ntfy-Servers prüfen (siehe Architektur-und-Sicherheit.md, Freigabekriterium 7).

## 8. Audit-Log nicht manipulationssicher

Bereits als Freigabekriterium dokumentiert: Wer Datenbankzugriff erhält (z. B. über kompromittierte Hosting-Zugangsdaten), kann Audit-Einträge verändern oder löschen, ohne dass dies auffällt.

**Maßnahme:** Unabhängige, möglichst append-only Sicherung sicherheitsrelevanter Audit-Einträge umsetzen, bevor echte Mitarbeiterdaten verarbeitet werden.

## 9. Destruktive Reset-Skripte ohne zusätzliche Zugriffsschranke

`reset-all.sql` und `reset-rosters.sql` löschen unwiderruflich Daten. Jeder mit Datenbankzugriff (auch nur versehentlich über großzügige phpMyAdmin-Rechte) kann sie ausführen.

**Maßnahme:** Datenbankbenutzerrechte für den laufenden Anwendungsbetrieb auf das Nötige beschränken (kein `DROP`/`TRUNCATE` für den Anwendungsuser), Reset-Skripte nur mit einem separaten, stärker geschützten administrativen Zugang ausführen, und vor jeder Ausführung ein frisches Backup sicherstellen (steht bereits so in der Doku, hier als zusätzliche technische Schranke empfohlen).

## 10. Kein Root-/Jailbreak-Check in der mobilen App

Auf einem gerooteten oder jailbreakten Gerät sind Keystore-/Keychain-Schutzmechanismen schwächer; ein gespeicherter Refresh-Token lässt sich dort leichter auslesen.

**Maßnahme:** Root-/Jailbreak-Erkennung ergänzen (z. B. über ein Capacitor-Plugin) und bei positivem Befund die dauerhafte Tokenspeicherung verweigern oder zumindest deutlich warnen.

## 11. Kein serverseitiges Sofort-Invalidieren bei Geräteverlust

Ein Widerruf wirkt erst beim nächsten API-Aufruf des Geräts; ohne Internetverbindung bleibt eine gestohlene Sitzung bis zum nächsten Kontakt mit dem Server nutzbar.

**Maßnahme:** Als Hintergrundaufgabe akzeptieren (kein Push-Widerruf ohne zusätzliche Infrastruktur sinnvoll umsetzbar); stattdessen die Access-Token-Lebensdauer von 15 Minuten als wirksame Obergrenze kommunizieren und nicht weiter verlängern.

## 12. Ungepinnte Abhängigkeiten der mobilen App

`mobile/package.json` verwendet Versionsbereiche (`^9.0.0`) statt fester Versionen; ein kompromittiertes Update eines Pakets (insbesondere des Drittanbieter-Plugins für Biometrie) würde automatisch übernommen.

**Maßnahme:** Abhängigkeiten auf exakte Versionen pinnen, `npm audit` regelmäßig ausführen und Updates bewusst statt automatisch einspielen.

## 13. Passwortverteilung bei Neuanlage ist rein organisatorisch

Initial- und temporäre Passwörter sollen laut Handbuch „über einen getrennten sicheren Kanal“ übermittelt werden – das ist keine technische, sondern eine organisatorische Kontrolle und damit anfällig für Social Engineering gegen die Teamleitung.

**Maßnahme:** Teamleitungen für Phishing/Social Engineering sensibilisieren; falls machbar, perspektivisch einen selbstständigen, tokenbasierten Erstanmeldelink statt eines übermittelten Klartextpassworts einführen.

---

Diese Liste ersetzt keine unabhängige Sicherheitsabnahme und keinen Penetrationstest, sondern priorisiert die aus einer Code- und Betriebsanalyse ersichtlichen nächsten Schritte vor einer echten Produktivfreigabe (vgl. Architektur-und-Sicherheit.md, Abschnitt 7).
