<?php
declare(strict_types=1);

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
<title>Dienstplanung – Arbeitsmodell</title>
<link rel="stylesheet" href="/assets/css/app.css?v=20261215-04">
<script type="module" src="/assets/js/app.js?v=20261214-03"></script>
</head>
<body class="dashboard-page">
<header class="topbar"><strong class="topbar-brand"><svg class="topbar-brand-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="17" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M16 2v4M8 2v4M3 9h18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M8 13h.01M12 13h.01M16 13h.01M8 17h.01M12 17h.01" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg><span>Dienstplanung</span></strong><div class="topbar-account"><select id="team-selector" class="team-selector" aria-label="Aktives Team" hidden></select><span id="current-user"></span><a id="management-link" class="button secondary" href="/verwaltung.php" hidden><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915"/><circle cx="12" cy="12" r="3"/></svg>Verwaltung</a><a id="monitoring-link" class="button secondary" href="/monitoring.php" hidden><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16v5M16 14.639V21M20 10.656V21m2-18-8.646 8.646a.5.5 0 0 1-.708 0L9.354 8.354a.5.5 0 0 0-.707 0L2 15M4 18.463V21M8 14.656V21"/></svg>Monitoring</a><a id="own-schedule-link" class="button secondary" href="/?view=own" hidden><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M16 2v3M8 2v3M3 9h18M17 13h-6M13 17H7M7 13h.01M17 17h.01"/></svg>Eigener Dienstplan</a><button id="password-toggle" class="button secondary" type="button" hidden><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/></svg>Kontoeinstellungen</button><a id="team-lead-view-link" class="button secondary" href="/" hidden>Zur Teamleitungsansicht</a><button id="logout-button" class="button secondary" type="button" hidden><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m16 17 5-5-5-5M21 12H9M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/></svg>Abmelden</button></div></header>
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







<section id="free-requests-panel" class="panel free-requests-panel" hidden>
<div class="panel-heading"><div><h2>Offene Anträge auf Frei</h2><p class="muted">Anträge aus allen Monaten. Genehmigung entfernt den betroffenen Dienst und öffnet einen zuvor fertigen Monat wieder zur Bearbeitung; bei Ablehnung bleibt der Dienst bestehen.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Mitarbeiter</th><th>Monat</th><th>Betroffener Dienst</th><th>Uhrzeit</th><th>Dienstart</th><th>Status</th><th>Aktionen</th></tr></thead><tbody id="free-requests-body"><tr><td colspan="7">Anträge werden geladen …</td></tr></tbody></table></div>
<p id="free-requests-message" class="form-message" role="status" aria-live="polite"></p>
</section>

<section id="personal-schedule-changes-panel" class="panel schedule-changes-panel" hidden>
<div class="panel-heading"><div><h2>Deine Dienstplanänderungen</h2><p class="muted">Hier siehst du ausschließlich Änderungen an Diensten, die dich betreffen – auch wenn ein Dienst später wieder geändert oder gelöscht wurde.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Änderung</th><th>Dienst</th><th>Geändert von</th><th>Zeitpunkt</th></tr></thead><tbody id="personal-schedule-changes-body"><tr><td colspan="4">Änderungen werden geladen …</td></tr></tbody></table></div>
<p id="personal-schedule-changes-message" class="form-message" role="status" aria-live="polite"></p>
</section>
<section id="rejected-free-requests-panel" class="panel rejected-free-requests-panel" hidden>
<div class="panel-heading"><div><h2>Deine abgelehnten Frei-Anträge</h2><p class="muted">Abgelehnte Anträge bleiben hier nachvollziehbar. Der betreffende Dienst bleibt im Kalender; du kannst erneut einen Antrag stellen.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Diensttag</th><th>Uhrzeit</th><th>Dienstart</th><th>Entscheidung</th><th>Entschieden am</th></tr></thead><tbody id="rejected-free-requests-body"></tbody></table></div>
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

<section id="pool-shift-entry-panel" class="panel shift-entry-panel" hidden>
 <div class="panel-heading"><div><h2>Dienste für den Pool bereitstellen</h2><p class="muted">Die offenen Dienste werden von den Mitarbeitern selbst übernommen. Die Dienstzeiten sind verbindlich hinterlegt.</p></div></div>
 <form id="pool-shift-form" class="member-form">
  <label for="pool-shift-date">Diensttag</label><input id="pool-shift-date" name="date" type="date" required>
  <label for="pool-shift-type">Offenen Dienst</label>
  <select id="pool-shift-type" name="typeCode" required>
   <option value="">Dienstart auswählen</option><option value="FD">Frühdienst (Mo–Fr)</option><option value="SD">Spätdienst (Mo–Fr)</option><option value="ND">Nachtdienst (Mo–Fr, auch Fr auf Sa)</option><option value="FD-WE">Frühdienst Wochenende (Sa/So)</option><option value="SD-WE">Spätdienst Wochenende (Sa/So)</option><option value="ND-WE">Nachtdienst Wochenende (Sa/So)</option>
  </select>
  <button class="button primary" type="submit">Offenen Dienst bereitstellen</button>
  <p id="pool-shift-message" class="form-message" role="status" aria-live="polite"></p>
 </form>
</section>

<section class="panel calendar-panel">
<div id="employee-color-filter-panel" class="employee-color-filter-panel" hidden>
    <div class="employee-color-filter-heading"><strong>Mitarbeiter farblich hervorheben</strong><span class="muted">Nicht ausgewählte Dienste werden hellgrau angezeigt.</span></div>
    <div id="employee-color-filter" class="employee-color-filter" aria-label="Mitarbeiter zur farblichen Hervorhebung auswählen"></div>
</div>
<section id="page-heading" class="page-heading calendar-overview-heading"><div><p class="eyebrow">Dienstplanübersicht</p><h1 id="month-heading">Dienstplan</h1><p id="management-heading-note" class="muted">Mindestbesetzung: mindestens eine Person zu jeder Zeit</p></div><div class="month-controls"><button class="button secondary" id="previous-month" type="button">Zurück</button><button class="button secondary" id="next-month" type="button">Weiter</button></div></section>
<section id="summary-grid" class="summary-grid" aria-label="Monatsübersicht">
<article class="summary-card"><span>Geplante Dienste</span><strong id="summary-shifts">0</strong></article>
<article class="summary-card"><span>Geplante Stunden</span><strong id="summary-hours">0,0 h</strong></article>
<article class="summary-card"><span>Tage mit Besetzungslücken</span><strong id="summary-gaps">0</strong></article>
<article class="summary-card"><span>Fehlende Besetzungszeit</span><strong id="summary-gap-hours">0,0 h</strong></article>
</section>
<div class="panel-heading calendar-panel-heading"><div><h2>Geplante Dienste</h2><p id="calendar-description" class="muted">Monatsübersicht des gemeinsamen Team-Dienstplans.</p></div><div class="plan-status-area"><span id="draft-status" class="status-pill" data-status="entwurf">Entwurf</span><div id="plan-status-admin" class="plan-status-admin" hidden><label for="plan-status-select">Status ändern</label><select id="plan-status-select"><option value="entwurf">Entwurf</option><option value="bearbeitung">Bearbeitung</option><option value="fertig">Fertig</option></select><button id="plan-status-save" class="button primary small" type="button">Status übernehmen</button><p id="plan-status-message" class="form-message" role="status" aria-live="polite"></p></div></div><div class="calendar-actions"><button class="button secondary small calendar-print-button" type="button" data-print-calendar="shift-calendar">Drucken</button><button id="ical-export-button" class="button secondary small calendar-ical-button" type="button">iCal exportieren</button></div></div>
<div id="shift-calendar" class="calendar-grid" aria-label="Kalender der geplanten Dienste"></div>
</section>

<section id="coverage-panel" class="panel coverage-panel">
<div class="panel-heading calendar-panel-heading"><div><h2>Besetzungsprüfung</h2><p class="muted">Jeder Kalendertag wird minutengenau gegen mindestens eine Person Besetzung geprüft. Rot markierte Tage zeigen die fehlenden Zeiten.</p></div><button class="button secondary small calendar-print-button" type="button" data-print-calendar="coverage-calendar">Drucken</button></div>
<div id="coverage-calendar" class="calendar-grid coverage-calendar" aria-label="Kalender der Besetzungsprüfung"></div>
</section>











<section id="employee-hours-panel" class="panel employee-hours-panel">
<div class="panel-heading"><div><h2>Monatsstunden je Mitarbeiter</h2><p class="muted">Monatssumme plus höchste Wochenarbeitszeit in den Kalenderwochen des ausgewählten Monats. Überschreitungen des Wochen-Solls werden markiert.</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Mitarbeiter</th><th>Vertragliches Soll</th><th>Monatliches Soll</th><th>Geplant</th><th>Differenz</th><th>Höchste Wochenzeit / Prüfung</th></tr></thead><tbody id="employee-hours-body"></tbody></table></div>
</section>

<section id="employee-hours-admin-panel" class="panel team-admin-panel" hidden>
<div class="panel-heading"><div><h2>Monatliche Sollstunden festlegen</h2><p class="muted">Eine Änderung gilt ab dem ausgewählten Monat dauerhaft, bis eine weitere Änderung eingetragen wird. Frühere Monate bleiben unverändert.</p></div></div>
<form id="monthly-hours-form" class="member-form">
<label for="hours-employee">Mitarbeiter</label>
<select id="hours-employee" name="employeeId" required><option value="">Mitarbeiter auswählen</option></select>
<label for="hours-effective-month">Gültig ab Monat</label><input id="hours-effective-month" name="effectiveMonth" type="month" required>
<label for="hours-unit">Vertragsgrundlage</label>
<select id="hours-unit" name="hoursUnit"><option value="weekly">Wochenstunden (vertraglich)</option><option value="monthly">Abweichendes Monatssoll</option></select>
<label id="hours-value-label" for="hours-value">Vertragliche Wochenstunden</label>
<input id="hours-value" name="hoursValue" type="number" min="0.01" max="100" step="0.01" placeholder="z. B. 20,00" required>
<button class="button primary" type="submit">Sollstunden speichern</button>
<p id="monthly-hours-message" class="form-message" role="status" aria-live="polite"></p>
</form>
<h3>Bisher hinterlegte Änderungen</h3>
<div class="table-wrap"><table><thead><tr><th>Mitarbeiter</th><th>Gültig ab</th><th>Monatliches Soll</th></tr></thead><tbody id="monthly-hours-history-body"></tbody></table></div>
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

<section id="rotation-admin-panel" class="panel team-admin-panel" hidden>
<div class="panel-heading"><div><h2>Rotationsplan 2027</h2><p class="muted">Sechs-Wochen-Rotation nach deiner Blockmatrix und ISO-Kalenderwochen (Montag bis Sonntag). Rotationswoche 1 beginnt am Montag, 28.12.2026; im Kalenderjahr werden davon nur der 01.–03.01.2027 erzeugt. Ab Montag, 04.01.2027, läuft der vollständige Wochenrhythmus. TeamA, TeamB, TeamC, TeamD, TeamF und teamG werden automatisch den Plätzen A–F zugeordnet; die Teamleitung bleibt außerhalb der festen Rotation.</p></div></div>

<button id="generate-rotation-2027" class="button primary" type="button">Rotationsplan 2027 erzeugen</button>
<p id="rotation-message" class="form-message" role="status" aria-live="polite"></p>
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
<dialog id="shift-swap-dialog" class="free-request-dialog" aria-labelledby="shift-swap-title">
<form id="shift-swap-form">
<h2 id="shift-swap-title">Dienst zum Tausch anbieten</h2>
<p id="shift-swap-summary" class="free-request-summary"></p>
<label for="swap-recipient-month">Monat des Gegendienstes</label><input id="swap-recipient-month" type="month" required>
<label for="swap-recipient-shift">Gegendienst des Kollegen auswählen</label>
<select id="swap-recipient-shift" required><option value="">Gegendienst auswählen</option></select>
<p id="shift-swap-message" class="form-message" role="status" aria-live="polite"></p>
<div class="dialog-actions"><button id="shift-swap-close" class="button secondary" type="button">Abbrechen</button><button id="shift-swap-submit" class="button primary" type="submit">Tauschangebot senden</button></div>
</form>
</dialog>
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
