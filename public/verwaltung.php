<?php
declare(strict_types=1);

/*
 * Serverseitige Zugriffskontrolle: Die Verwaltungsseite wird erst ausgegeben,
 * nachdem Sitzung, Kontostatus und Teamleiterrolle direkt in der Datenbank
 * geprüft wurden. Die JavaScript-Prüfung bleibt nur eine zusätzliche UI-Schranke.
 */
require_once dirname(__DIR__) . '/src/Config/Database.php';
require_once dirname(__DIR__) . '/src/Security/SessionManager.php';

\App\Security\SessionManager::start();

$sessionUser = $_SESSION['user'] ?? null;
if (!is_array($sessionUser) || !isset($sessionUser['id'])) {
    header('Location: /', true, 302);
    exit;
}

try {
    $database = \App\Config\Database::connect();
    $accountCheck = $database->prepare(
        'SELECT is_active, must_change_password FROM users WHERE id = :user_id LIMIT 1'
    );
    $accountCheck->execute(['user_id' => (int) $sessionUser['id']]);
    $account = $accountCheck->fetch();

    if (!is_array($account) || (int) $account['is_active'] !== 1) {
        \App\Security\SessionManager::destroy();
        header('Location: /', true, 302);
        exit;
    }

    // Konten mit erzwungenem Passwortwechsel müssen zuerst die Kontoeinrichtung abschließen.
    if ((int) $account['must_change_password'] === 1) {
        header('Location: /', true, 302);
        exit;
    }

    $teamLeadCheck = $database->prepare(
        'SELECT 1
         FROM user_roles ur
         INNER JOIN team_memberships tm
             ON tm.user_id = ur.user_id AND tm.team_id = ur.team_id
         WHERE ur.user_id = :user_id
           AND ur.role_key = \'team_lead\'
           AND tm.is_active = 1
         LIMIT 1'
    );
    $teamLeadCheck->execute(['user_id' => (int) $sessionUser['id']]);

    if ($teamLeadCheck->fetchColumn() === false) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>403 – Kein Zugriff</title>'
            . '<body><main><h1>403 – Kein Zugriff</h1>'
            . '<p>Diese Seite ist ausschließlich für aktive Teamleitungen zugänglich.</p>'
            . '<p><a href="/">Zur Dienstplanübersicht</a></p></main></body></html>';
        exit;
    }
} catch (\Throwable $exception) {
    // Bei Datenbank- oder Konfigurationsfehlern gilt: kein Zugriff (fail closed).
    error_log('Zugriff auf Verwaltungsseite konnte nicht geprüft werden: ' . $exception->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo 'Die Verwaltungsseite ist derzeit nicht verfügbar. Bitte später erneut versuchen.';
    exit;
}


/**
 * Gibt die HTML-Einstiegsseite des Prototyps mit restriktiven Basis-Headern aus.
 *
 * In dieser Entwicklungsstufe werden ausschließlich synthetische Demodaten
 * im Browser gespeichert. PHP überträgt keine fachlichen Mitarbeiterdaten.
 *
 * @return void
 */
function renderPrototypePage(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    ?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="Interaktiver Prototyp einer teamweiten Dienstplanung">
<title><?= ($_GET['monitoring'] ?? '') === '1' ? 'Monitoring – Dienstplanung' : 'Verwaltung – Dienstplanung' ?></title>
<link rel="stylesheet" href="/assets/css/app.css?v=20261215-03">
<script type="module" src="/assets/js/app.js?v=20261215-02"></script>
</head>
<body class="<?= ($_GET['monitoring'] ?? '') === '1' ? 'monitoring-page' : 'admin-page' ?>">
<header class="topbar"><strong class="topbar-brand"><svg class="topbar-brand-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="17" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M16 2v4M8 2v4M3 9h18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M8 13h.01M12 13h.01M16 13h.01M8 17h.01M12 17h.01" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg><span>Dienstplanung</span></strong><div class="topbar-account"><select id="team-selector" class="team-selector" aria-label="Aktives Team" hidden></select><span id="current-user"></span><a id="monitoring-link" class="button secondary" href="/monitoring.php" hidden><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16v5M16 14.639V21M20 10.656V21m2-18-8.646 8.646a.5.5 0 0 1-.708 0L9.354 8.354a.5.5 0 0 0-.707 0L2 15M4 18.463V21M8 14.656V21"/></svg>Monitoring</a><a class="button secondary" href="/jahresplanung.php?team_id=<?= (int) ($_GET['team_id'] ?? 0) ?>"><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M16 2v3M8 2v3M3 9h18M17 13h-6M13 17H7M7 13h.01M17 17h.01"/></svg>Jahresplanung</a><a id="dashboard-link" class="button secondary" href="<?= ($_GET['monitoring'] ?? '') === '1' ? '/verwaltung.php' : '/' ?>" hidden><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M16 2v3M8 2v3M3 9h18M17 13h-6M13 17H7M7 13h.01M17 17h.01"/></svg><?= ($_GET['monitoring'] ?? '') === '1' ? 'Zur Verwaltung' : 'Zur Dienstplanübersicht' ?></a><button id="password-toggle" class="button secondary" type="button" hidden><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/></svg>Kontoeinstellungen</button><button id="logout-button" class="button secondary" type="button" hidden><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m16 17 5-5-5-5M21 12H9M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/></svg>Abmelden</button></div></header>
<main class="page-shell">
<section id="login-view" class="login-panel panel" hidden>
<h1>Anmeldung</h1>
<p class="muted">Bitte mit dem vom Team eingerichteten Benutzerkonto anmelden.</p>
<form id="login-form" autocomplete="on">
<label for="login-email">E-Mail-Adresse</label><input id="login-email" name="email" type="email" autocomplete="username" required maxlength="254">
<label for="login-password">Passwort</label><input id="login-password" name="password" type="password" autocomplete="current-password" required maxlength="1024">
<button id="login-submit" class="button primary full" type="submit">Anmelden</button>
<p id="login-message" class="form-message" role="status" aria-live="polite"></p>
</form>
</section>
<div id="app-content" hidden>
<section id="admin-page-heading" class="page-heading"><div><p class="eyebrow">Teamleitung</p><h1><?= ($_GET['monitoring'] ?? '') === '1' ? 'Monitoring' : 'Verwaltung' ?></h1><p class="muted"><?= ($_GET['monitoring'] ?? '') === '1' ? 'Quartals- und Jahresübersicht der Dienste je Mitarbeiter.' : 'Einstellungen und administrative Funktionen für den gemeinsamen Dienstplan.' ?></p></div></section>
<section id="admin-access-denied" class="panel" hidden><h1>Kein Zugriff</h1><p>Die Verwaltungsseite ist ausschließlich für Teamleitungen vorgesehen.</p><a class="button secondary" href="/">Zur Dienstplanübersicht</a></section>
<section id="password-panel" class="panel password-panel" hidden>
<h2>Eigene Kontoeinstellungen</h2>
<p class="muted">Hier kannst du deinen Namen, deine E-Mail-Adresse und bei Bedarf dein Passwort ändern. Zur Bestätigung ist immer dein aktuelles Passwort erforderlich.</p>
<form id="password-form">
<label for="profile-name">Anzeigename</label><input id="profile-name" name="display_name" maxlength="120" autocomplete="name" required>
<label for="profile-email">E-Mail-Adresse (auch für die nächste Anmeldung)</label><input id="profile-email" name="email" type="email" maxlength="254" autocomplete="email" required>
<label for="current-password">Aktuelles Passwort zur Bestätigung</label><input id="current-password" name="current_password" type="password" autocomplete="current-password" required>
<label for="new-password">Neues Passwort (optional, mindestens 14 Zeichen)</label><input id="new-password" name="new_password" type="password" autocomplete="new-password" minlength="14" maxlength="1024">
<label for="confirm-password">Neues Passwort wiederholen</label><input id="confirm-password" name="confirm_password" type="password" autocomplete="new-password" minlength="14" maxlength="1024">
<button id="password-submit" class="button primary full" type="submit">Kontodaten speichern</button>
<p id="password-message" class="form-message" role="status" aria-live="polite"></p>
</form>
<section class="device-settings-section">
<h3>Registrierte Mobilgeräte</h3>
<p class="muted">Hier siehst du die App-Installationen, die mit deinem Konto angemeldet wurden. Ein Widerruf meldet die betreffende Installation ab und verhindert eine erneute Anmeldung mit dieser Installationskennung.</p>
<div class="table-wrap"><table><thead><tr><th>Gerät</th><th>Plattform</th><th>App-Version</th><th>Letzte Aktivität</th><th>Status / Aktion</th></tr></thead><tbody id="own-mobile-devices-body"><tr><td colspan="5">Geräteübersicht wird beim Öffnen geladen …</td></tr></tbody></table></div>
<p id="own-mobile-devices-message" class="form-message" role="status" aria-live="polite"></p>
</section>
</section>
<section id="plan-backup-panel" class="panel" hidden>
 <div class="panel-heading"><div><h2>Dienstplansicherung</h2><p class="muted">Sichert alle im ausgewählten Kalenderjahr als „Fertig“ markierten Monate. Unveränderte Monate werden nicht erneut gespeichert; geänderte und erneut fertiggestellte Monate erhalten eine neue, unveränderliche Version.</p></div><div class="monitoring-year-control"><label for="plan-backup-year">Kalenderjahr</label><select id="plan-backup-year"></select></div></div>
 <div class="dialog-actions">
  <button id="plan-backup-create" class="button primary" type="button">Fertige Monate jetzt sichern</button>
  <button id="plan-backup-restore" class="button secondary" type="button" disabled>Ausgewählte Monate wiederherstellen</button>
 </div>
 <p class="muted">Für eine Wiederherstellung können mehrere Monate ausgewählt werden. Alle ausgewählten Monate werden gemeinsam und nur nach ausdrücklicher Bestätigung zurückgesetzt. Frühere Sicherungsversionen bleiben erhalten.</p>
 <div class="table-wrap"><table><thead><tr><th>Auswahl</th><th>Monat</th><th>Version</th><th>Gesichert am</th><th>Gesichert durch</th><th>Prüfsumme (SHA-256)</th></tr></thead><tbody id="plan-backup-body"><tr><td colspan="6">Sicherungshistorie wird geladen …</td></tr></tbody></table></div>
 <p id="plan-backup-message" class="form-message" role="status" aria-live="polite"></p>
</section>
<section id="monitoring-panel" class="panel monitoring-panel" hidden>
 <div class="panel-heading"><div><h2>Dienstbelastung und Planungs-Stundenkonto</h2><p class="muted">Jeder Dienst zählt als eine Belastungseinheit – ein Nachtdienst also genauso als ein Dienst wie ein Früh- oder Spätdienst. Für Dienstanzahlen zählt das Startdatum: Freitag-Nachtdienste zählen zu den Werktagen, Samstag- und Sonntagsdienste zum Wochenende. Bei der Frage, ob ein Wochenende vollständig frei ist, zählt ein Freitag-Nachtdienst wegen seines Endes am Samstagmorgen bereits als Wochenendbelastung.</p></div><div class="monitoring-year-control"><label for="monitoring-year">Kalenderjahr</label><select id="monitoring-year"></select></div></div>
 <p class="muted">Die Nachtdienst-Anrechnung von derzeit 12,5&nbsp;% beeinflusst ausschließlich das Planungs-Stundenkonto. Sie verändert nicht die Dienstbelastung. Das Stundenkonto ist ein Planungsrichtwert und keine minutengenaue Lohn- oder Arbeitszeitabrechnung. Vertragssollwerte stammen aus der zentralen Vertragshistorie des Teams.</p>
 <div id="monitoring-charts" class="monitoring-charts" aria-label="Grafische Jahresübersicht"></div>
 <section class="monitoring-detail-section">
  <h3>Dienstbelastung</h3>
  <p class="muted">Alle Dienste des Zeitraums, unabhängig davon, ob sie an Werktagen oder am Wochenende beginnen. Jeder Früh-, Spät- und Nachtdienst zählt genau einmal.</p>
  <div class="table-wrap"><table class="monitoring-table monitoring-detail-table"><thead><tr>
   <th>Mitarbeiter</th><th>Zeitraum</th><th>Frühdienste</th><th>Spätdienste</th><th>Nachtdienste</th><th>Sonstige</th><th>Dienste gesamt</th>
  </tr></thead><tbody id="monitoring-duty-body"><tr><td colspan="7">Auswertung wird vorbereitet …</td></tr></tbody></table></div>
 </section>
 <section class="monitoring-detail-section">
  <h3>Wochenendbelastung</h3>
  <p class="muted">Ausgewiesen werden vollständig freie Wochenenden (Samstag und Sonntag dienstfrei) sowie alle beschäftigungsfreien Sonntage unabhängig vom Samstag.</p>
  <div class="table-wrap"><table class="monitoring-table monitoring-detail-table"><thead><tr>
   <th>Mitarbeiter</th><th>Zeitraum</th><th>WE-Früh</th><th>WE-Spät</th><th>WE-Nacht</th><th>WE-sonstige</th><th>WE-Dienste gesamt</th><th>Freie Wochenenden</th><th>Freie Sonntage</th>
  </tr></thead><tbody id="monitoring-weekend-body"><tr><td colspan="9">Auswertung wird vorbereitet …</td></tr></tbody></table></div>
 </section>
 <section class="monitoring-detail-section">
  <h3>Planungs-Stundenkonto</h3>
  <p class="muted">Sollstunden gegenüber den angerechneten Iststunden. Nachtdienste werden hier mit dem teamweit eingestellten Prozentsatz berücksichtigt; diese Werte dienen ausschließlich der Orientierung bei der Dienstplanung.</p>
  <div class="table-wrap"><table class="monitoring-table monitoring-detail-table"><thead><tr>
   <th>Mitarbeiter</th><th>Zeitraum</th><th>Sollstunden</th><th>Angerechnete Iststunden</th><th>Differenz</th>
  </tr></thead><tbody id="monitoring-hours-body"><tr><td colspan="5">Auswertung wird vorbereitet …</td></tr></tbody></table></div>
 </section>
 <p id="monitoring-message" class="form-message" role="status" aria-live="polite"></p>
 </section>
 <section id="page-heading" class="page-heading"><div><p class="eyebrow">Dienstplanübersicht</p><h1 id="month-heading">Dienstplan</h1><p id="management-heading-note" class="muted">Mindestbesetzung: mindestens eine Person zu jeder Zeit</p></div><div class="month-controls"><button class="button secondary" id="previous-month" type="button">Zurück</button><button class="button secondary" id="next-month" type="button">Weiter</button></div></section>
<section id="summary-grid" class="summary-grid" aria-label="Monatsübersicht">
<article class="summary-card"><span>Geplante Dienste</span><strong id="summary-shifts">0</strong></article>
<article class="summary-card"><span>Geplante Stunden</span><strong id="summary-hours">0,0 h</strong></article>
<article class="summary-card"><span>Tage mit Besetzungslücken</span><strong id="summary-gaps">0</strong></article>
<article class="summary-card"><span>Fehlende Besetzungszeit</span><strong id="summary-gap-hours">0,0 h</strong></article>
</section>

<section class="panel calendar-panel">
<div class="panel-heading"><div><h2>Geplante Dienste</h2><p id="calendar-description" class="muted">Monatskalender mit Diensten, Mitarbeitern und Uhrzeiten. Nachtdienste sind am Starttag eingetragen.</p></div><div class="plan-status-area"><span id="draft-status" class="status-pill" data-status="entwurf">Entwurf</span><div id="plan-status-admin" class="plan-status-admin" hidden><label for="plan-status-select">Monatsstatus ändern</label><select id="plan-status-select"><option value="entwurf">Entwurf</option><option value="bearbeitung">Bearbeitung</option><option value="fertig">Fertig</option></select><button id="plan-status-save" class="button primary small" type="button">Status übernehmen</button><p id="plan-status-message" class="form-message" role="status" aria-live="polite"></p></div></div></div>
<div id="shift-calendar" class="calendar-grid" aria-label="Kalender der geplanten Dienste"></div>
</section>



<section id="team-schedule-changes-panel" class="panel schedule-changes-panel" hidden>
<div class="panel-heading"><div><h2>Teamweite Dienstplanänderungen</h2><p class="muted">Diese Übersicht enthält alle Änderungen an bereits veröffentlichten Diensten dieses Teams. Die persönliche Mitarbeiteransicht bleibt davon getrennt.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Änderung</th><th>Dienst</th><th>Betroffene Mitarbeiter</th><th>Geändert von</th><th>Zeitpunkt</th></tr></thead><tbody id="team-schedule-changes-body"><tr><td colspan="5">Änderungen werden geladen …</td></tr></tbody></table></div>
<p id="team-schedule-changes-message" class="form-message" role="status" aria-live="polite"></p>
</section>
<section id="free-requests-panel" class="panel free-requests-panel" hidden>
<div class="panel-heading"><div><h2>Offene Anträge auf Frei</h2><p class="muted">Anträge aus allen Monaten. Genehmigung entfernt den betroffenen Dienst und öffnet einen zuvor fertigen Monat wieder zur Bearbeitung; bei Ablehnung bleibt der Dienst bestehen.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Mitarbeiter</th><th>Monat</th><th>Betroffener Dienst</th><th>Uhrzeit</th><th>Dienstart</th><th>Status</th><th>Aktionen</th></tr></thead><tbody id="free-requests-body"><tr><td colspan="7">Anträge werden geladen …</td></tr></tbody></table></div>
<p id="free-requests-message" class="form-message" role="status" aria-live="polite"></p>
</section>

<section id="ntfy-notifications-panel" class="panel" hidden>
<div class="panel-heading"><div><h2>ntfy-Benachrichtigungen</h2>
<p class="muted">Hier erscheinen Nachrichten, die noch nicht vom ntfy-Server bestätigt wurden. Bei einem Fehler bitte anderweitig informieren und den Versand manuell erneut anstoßen. Eine Lesebestätigung auf dem Handy ist nicht möglich.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Ereignis</th><th>Erstellt</th><th>Versuche</th><th>Versandstatus</th><th>Aktion</th></tr></thead>
<tbody id="ntfy-notifications-body"><tr><td colspan="5">Versandstatus wird geladen …</td></tr></tbody></table></div>
<p id="ntfy-notifications-message" class="form-message" role="status" aria-live="polite"></p>
</section>

<section id="employee-shift-swaps-panel" class="panel shift-swap-panel" hidden>
<div class="panel-heading"><div><h2>Deine Tauschangebote</h2><p class="muted">Eingehende Angebote kannst du annehmen oder ablehnen. Neue Hinweise werden während der Anmeldung automatisch etwa alle 30 Sekunden geladen; frühere Entscheidungen bleiben sichtbar.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Angeboten von</th><th>Angebotener Dienst</th><th>Tauschpartner</th><th>Gegendienst</th><th>Status</th><th>Aktionen</th></tr></thead><tbody id="employee-shift-swaps-body"></tbody></table></div>
</section>
<section id="team-shift-swaps-panel" class="panel shift-swap-panel" hidden>
<div class="panel-heading"><div><h2>Angenommene Tausche – Umsetzung ausstehend</h2><p class="muted">Beide Mitarbeiter haben zugestimmt. Neue angenommene Tausche erscheinen hier automatisch (Aktualisierung etwa alle 30 Sekunden). Mit einem Klick werden die Dienste im Dienstplan getauscht; eine Genehmigung ist nicht erforderlich.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Anbietender Mitarbeiter</th><th>Bisheriger Dienst</th><th>Tauschpartner</th><th>Bisheriger Dienst</th><th>Status</th><th>Aktion</th></tr></thead><tbody id="team-shift-swaps-body"></tbody></table></div>
</section>
<section id="shift-entry-panel" class="panel shift-entry-panel">
<div class="panel-heading"><div><h2>Dienst eintragen</h2><p class="muted">Der Dienst wird zentral in der Teamdatenbank gespeichert und ist anschließend auf allen Geräten sichtbar.</p></div></div>
<form id="shift-form" class="shift-form">
<div class="shift-form-fields">
<div><label for="shift-date">Diensttag</label><input id="shift-date" name="date" type="date" required></div>
<div><label for="shift-employee">Mitarbeiter</label><select id="shift-employee" name="employeeId" required>
<option value="">Mitarbeiter auswählen</option></select></div>
<div class="shift-type-field"><label for="shift-type">Dienstart</label><select id="shift-type" name="typeCode"><option value="">Individuelle Uhrzeit</option></select></div>
<div><label for="shift-start">Beginn</label><input id="shift-start" name="start" type="time" value="06:00" required></div>
<div><label for="shift-end">Ende</label><input id="shift-end" name="end" type="time" value="14:00" required></div>
<div class="note-field"><label for="shift-note">Interne Notiz</label><input id="shift-note" name="note" type="text" maxlength="80" placeholder="Optional"></div>
<div class="submit-field"><button class="button primary full" type="submit">Dienst hinzufügen</button></div>
</div>
<p id="form-message" class="form-message" role="status" aria-live="polite"></p>
</form>
</section>

<section id="coverage-panel" class="panel coverage-panel">
<div class="panel-heading"><div><h2>Besetzungsprüfung</h2><p class="muted">Jeder Kalendertag wird minutengenau gegen mindestens eine Person Besetzung geprüft. Rot markierte Tage zeigen die fehlenden Zeiten.</p></div></div>
<div id="coverage-calendar" class="calendar-grid coverage-calendar" aria-label="Kalender der Besetzungsprüfung"></div>
</section>

<section id="employee-hours-panel" class="panel employee-hours-panel">
<div class="panel-heading"><div><h2>Monatsstunden je Mitarbeiter</h2><p class="muted">Monatssumme plus höchste Wochenarbeitszeit in den Kalenderwochen des ausgewählten Monats. Überschreitungen des Wochen-Solls werden markiert.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Mitarbeiter</th><th>Vertragliches Soll</th><th>Monatliches Soll</th><th>Geplant</th><th>Frühdienste</th><th>Spätdienste</th><th>Nachtdienste</th><th>Differenz</th><th>Höchste Wochenzeit / Prüfung</th></tr></thead><tbody id="employee-hours-body"></tbody></table></div>
</section>

<section id="absence-admin-panel" class="panel team-admin-panel" hidden>
<div class="panel-heading"><div><h2>Mehr­tägige Abwesenheiten</h2><p class="muted">Erfasst werden Mitarbeiter, Zeitraum und Abwesenheitsart. Im Dienstplan erscheint ausschließlich „Abwesend: Name“.</p></div></div>
<form id="team-absence-form" class="member-form">
<input id="absence-id" type="hidden" value="">
<label for="absence-employee">Mitarbeiter</label>
<select id="absence-employee" name="employee_id" required><option value="">Mitarbeiter auswählen</option></select>
<div class="shift-type-time-fields">
<div><label for="absence-start">Erster Abwesenheitstag</label><input id="absence-start" name="start_date" type="date" required></div>
<div><label for="absence-end">Letzter Abwesenheitstag (einschließlich)</label><input id="absence-end" name="end_date" type="date" required></div>
</div>
<div class="shift-type-time-fields">
<div><label for="absence-category">Abwesenheitsart</label><select id="absence-category" name="absence_category" required><option value="urlaub">Urlaub</option><option value="fortbildung">Fortbildung</option><option value="freizeit">Freizeit</option><option value="sonstiges">Sonstiges</option></select></div>
<div><label for="absence-status">Planungsstatus</label><select id="absence-status" name="absence_status" required><option value="fest">Fest</option><option value="vorlaeufig">Vorläufig</option></select></div>
</div>
<div class="dialog-actions">
<button id="absence-submit" class="button primary" type="submit">Abwesenheit speichern</button>
<button id="absence-cancel-edit" class="button secondary" type="button" hidden>Bearbeitung abbrechen</button>
</div>
<p id="absence-message" class="form-message" role="status" aria-live="polite"></p>
</form>
<h3>Hinterlegte Abwesenheiten</h3>
<div class="table-wrap"><table><thead><tr><th>Mitarbeiter</th><th>Zeitraum</th><th>Abwesenheitsart</th><th>Planungsstatus</th><th>Aktionen</th></tr></thead><tbody id="team-absences-body"><tr><td colspan="5">Abwesenheiten werden geladen …</td></tr></tbody></table></div>
<p class="muted">Abwesenheiten werden über mehrere Tage automatisch auf jedem betroffenen Kalendertag angezeigt. Eine Abwesenheit löscht keine bereits eingetragenen Dienste. Solche Dienste werden in der Besetzungsprüfung als Konflikt ausgewiesen und zählen dort nicht als verfügbare Besetzung.</p>
</section>

<section id="team-admin-panel" class="panel team-admin-panel" hidden>
<div class="panel-heading"><div><h2>Teammitglieder verwalten</h2><p class="muted">Konten können aktiviert, deaktiviert, zurückgesetzt oder endgültig gelöscht werden. Kalenderfarben gelten teamweit.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Name</th><th>E-Mail</th><th>Rollen</th><th>Status</th><th>Kalenderfarbe / Aktionen</th></tr></thead><tbody id="team-members-body"></tbody></table></div>
<h3>Registrierte Mobilgeräte</h3>
<p class="muted">Nur Geräte aktiver Mitglieder dieses Teams werden angezeigt. Eine vorübergehende Sperre und ein dauerhafter Widerruf gelten ausschließlich für dieses Team; andere Teamzugänge bleiben unberührt.</p>
<div class="table-wrap"><table><thead><tr><th>Mitarbeiter</th><th>Gerät</th><th>Plattform</th><th>App-Version</th><th>Letzte Aktivität</th><th>Registrierungsstatus / Aktionen</th></tr></thead>
<tbody id="team-mobile-devices-body"><tr><td colspan="6">Geräte werden geladen …</td></tr></tbody></table></div>
<p id="team-mobile-devices-message" class="form-message" role="status" aria-live="polite"></p>
<h3>Neues Konto anlegen</h3>
<form id="team-member-form" class="member-form">
<label for="member-name">Name</label><input id="member-name" name="display_name" maxlength="120" required>
<label for="member-email">E-Mail-Adresse</label><input id="member-email" name="email" type="email" maxlength="254" required>
<label for="member-password">Initialpasswort (mindestens 14 Zeichen)</label><input id="member-password" name="initial_password" type="password" minlength="14" maxlength="1024" required>
<label class="checkbox-label"><input id="member-team-lead" name="also_team_lead" type="checkbox"> Zusätzlich Teamleiterrechte vergeben</label>
<button class="button primary" type="submit">Mitarbeiterkonto anlegen</button>
<p id="team-member-message" class="form-message" role="status" aria-live="polite"></p>
</form>
</section>
<section id="employee-hours-admin-panel" class="panel team-admin-panel" hidden>
<div class="panel-heading"><div><h2>Monatliche Sollstunden festlegen</h2><p class="muted">Eine Änderung gilt ab dem ausgewählten Monat dauerhaft, bis eine weitere Änderung eingetragen wird. Frühere Monate bleiben unverändert.</p></div></div>
<form id="monthly-hours-form" class="member-form">
<label for="hours-employee">Mitarbeiter</label>
<select id="hours-employee" name="employeeId" required>
<option value="">Mitarbeiter auswählen</option></select>
<label for="hours-effective-month">Gültig ab Monat</label><input id="hours-effective-month" name="effectiveMonth" type="month" required>
<label for="hours-unit">Vertragsgrundlage</label>
<select id="hours-unit" name="hoursUnit">
<option value="weekly">Wochenstunden (vertraglich)</option>
<option value="monthly">Abweichendes Monatssoll</option>
</select>
<label id="hours-value-label" for="hours-value">Vertragliche Wochenstunden</label>
<input id="hours-value" name="hoursValue" type="number" min="0.01" max="100" step="0.01" placeholder="z. B. 20,00" required>
<button class="button primary" type="submit">Sollstunden speichern</button>
<p id="monthly-hours-message" class="form-message" role="status" aria-live="polite"></p>
</form>
<h3>Bisher hinterlegte Änderungen</h3>
<div class="table-wrap"><table><thead><tr><th>Mitarbeiter</th><th>Gültig ab</th><th>Vertragsgrundlage / Monatssoll</th></tr></thead><tbody id="monthly-hours-history-body"></tbody></table></div>
<p class="muted">Wochenstunden werden exakt gespeichert. Das Monatssoll wird mit Wochenstunden × 52 ÷ 12 berechnet; erst die Anzeige rundet auf zwei Nachkommastellen. Bei abweichenden Monatsverträgen kann stattdessen ein festes Monatssoll eingetragen werden. Die Daten gelten teamweit auf allen Geräten.</p>
<p class="muted">Die Wochenprüfung verwendet aus dem Monatssoll abgeleitete durchschnittliche Wochenstunden.</p>
</section>

<section id="shift-type-admin-panel" class="panel team-admin-panel" hidden>
<div class="panel-heading"><div><h2>Dienstarten festlegen</h2><p class="muted">Kürzel und Standardzeiten für Früh-, Spät-, Nacht- und weitere Dienste können hier gepflegt werden.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Kürzel</th><th>Bezeichnung</th><th>Standardzeit</th><th>Aktionen</th></tr></thead><tbody id="shift-types-body"></tbody></table></div>
<h3>Dienstart hinzufügen oder bearbeiten</h3>
<form id="shift-type-form" class="member-form">
<input id="shift-type-original" name="originalCode" type="hidden">
<label for="shift-type-code">Kürzel (2–5 Zeichen)</label><input id="shift-type-code" name="code" maxlength="5" required>
<label for="shift-type-name">Bezeichnung</label><input id="shift-type-name" name="name" maxlength="60" required>
<div class="shift-type-time-fields">
<div><label for="shift-type-start">Beginn</label><input id="shift-type-start" name="start" type="time" value="06:00" required></div>
<div><label for="shift-type-end">Ende</label><input id="shift-type-end" name="end" type="time" value="14:00" required></div>
</div>
<button class="button primary" type="submit">Dienstart speichern</button>
<p id="shift-type-message" class="form-message" role="status" aria-live="polite"></p>
</form>
</section>

<section id="night-shift-credit-panel" class="panel team-admin-panel" hidden>
<div class="panel-heading"><div><h2>Vergütung des Nachtdienstes</h2><p class="muted">Anrechnungsanteil der Bereitschaftsdienstzeit für Monatsstunden und Wochenprüfung. Standardmäßig werden 12,5 % (1/8) angerechnet.</p></div></div>
<form id="night-shift-credit-form" class="member-form">
<label for="night-shift-credit-percent">Anzurechnender Anteil in Prozent</label>
<input id="night-shift-credit-percent" name="night_shift_credit_percent" type="number" min="0" max="100" step="0.1" value="12.5" required>
<p class="muted">Beispiel: 12,5 % bedeutet, dass acht Stunden Nachtdienst mit einer Stunde angerechnet werden. Die gesamte Dienstzeit bleibt für die Besetzungsprüfung erhalten.</p>
<button class="button primary" type="submit">Vergütungsregel speichern</button>
<p id="night-shift-credit-message" class="form-message" role="status" aria-live="polite"></p>
</form>
</section>

<section id="schedule-model-panel" class="panel team-admin-panel" hidden>
<div class="panel-heading"><div><h2>Dienstplanmodell festlegen</h2><p class="muted">Die Teamleitung entscheidet, ob dieses Team nach einem festen Rotationsplan oder im Poolmodell arbeitet. Solange noch keine Dienste angelegt wurden, kann die Auswahl geändert werden.</p></div></div>
<form id="schedule-model-form" class="member-form">
<label for="schedule-model-select">Dienstplanmodell</label>
<select id="schedule-model-select" name="schedule_model" required>
<option value="">Bitte auswählen</option>
<option value="rotation">Rotationsmodell – feste Sechs-Wochen-Rotation</option>
<option value="pool">Poolmodell – Mitarbeiter übernehmen offene Dienste selbst</option>
</select>
<button class="button primary" type="submit">Dienstplanmodell speichern</button>
<p id="schedule-model-message" class="form-message" role="status" aria-live="polite"></p>
</form>
<p id="schedule-model-locked-note" class="muted" hidden></p>
</section>

<section id="pool-plan-admin-panel" class="panel team-admin-panel" hidden>
<div class="panel-heading"><div><h2>Dienstplan – Vorlagen</h2><p class="muted">Jahresvorlage für das Poolmodell. Für jeden Kalendertag werden Früh-, Spät- und Nachtdienst als offene Dienste angelegt. Mitarbeiter können diese anschließend selbst übernehmen.</p></div></div>
<label for="pool-plan-year">Kalenderjahr</label>
<select id="pool-plan-year">
<option value="2027" selected>2027</option>
<option value="2028">2028</option>
<option value="2029">2029</option>
<option value="2030">2030</option>
<option value="2031">2031</option>
<option value="2032">2032</option>
<option value="2033">2033</option>
<option value="2034">2034</option>
<option value="2035">2035</option>
</select>
<p class="muted">Montag bis Freitag: FD 06:00–14:00, SD 14:00–22:00, ND 22:00–06:00. Samstag und Sonntag werden die entsprechenden Wochenenddienste verwendet. Ein Nachtdienst am Freitag zählt zum Freitag und erhält deshalb das Kürzel ND ohne Wochenendzusatz.</p>
<button id="generate-pool-year" class="button primary" type="button">Poolplan für das Jahr erzeugen</button>
<p id="pool-plan-message" class="form-message" role="status" aria-live="polite"></p>
</section>

<section id="team-create-panel" class="panel team-admin-panel" hidden>
 <div class="panel-heading"><div><h2>Weiteres Team einrichten</h2><p class="muted">Ein Benutzerkonto kann mehrere Teams verwalten. Jedes Team besitzt eine getrennte Mitgliedsliste und entscheidet selbst über sein Dienstplanmodell.</p></div></div>
 <form id="team-create-form" class="member-form">
  <label for="team-create-name">Teamname</label><input id="team-create-name" name="name" maxlength="120" required>
  <p class="muted">Das neue Team wird zunächst ohne Dienstplanmodell angelegt. Die Teamleitung des neuen Teams entscheidet später selbst über Rotation oder Pool.</p>
  <button class="button primary" type="submit">Team anlegen</button>
  <p id="team-create-message" class="form-message" role="status" aria-live="polite"></p>
 </form>
</section>
<dialog id="free-request-dialog" class="free-request-dialog" aria-labelledby="free-request-title">
<form id="free-request-form">
<h2 id="free-request-title">Antrag Frei</h2>
<p id="free-request-summary" class="free-request-summary"></p>
<p id="free-request-dialog-message" class="form-message" role="status" aria-live="polite">Der Dienst bleibt bis zur Entscheidung unverändert.</p>
<div class="dialog-actions"><button id="free-request-close" class="button secondary" type="button">Abbrechen</button><button id="free-request-submit" class="button primary" type="submit">Antrag absenden</button></div>
</form>
</dialog>
<footer class="page-footer"><span>Gemeinsamer Team-Dienstplan mit zentral gespeicherten Dienstzeiten.</span></footer>
</div>
</main>
</body></html>
<?php
}

renderPrototypePage();
