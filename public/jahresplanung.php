<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Config/Database.php';
require_once dirname(__DIR__) . '/src/Security/SessionManager.php';

\App\Security\SessionManager::start();
$user = $_SESSION['user'] ?? null;
if (!is_array($user) || !isset($user['id'])) {
    header('Location: /', true, 302);
    exit;
}
try {
    $db = \App\Config\Database::connect();
    $check = $db->prepare(
        "SELECT 1 FROM user_roles ur
         INNER JOIN team_memberships tm ON tm.team_id=ur.team_id AND tm.user_id=ur.user_id
         WHERE ur.user_id=:user_id AND ur.role_key='team_lead' AND tm.is_active=1 LIMIT 1"
    );
    $check->execute(['user_id'=>(int)$user['id']]);
    if ($check->fetchColumn() === false) {
        http_response_code(403);
        echo 'Diese Seite ist ausschließlich für Teamleitungen zugänglich.';
        exit;
    }
} catch (Throwable $e) {
    error_log('Jahresplanung: Zugriff konnte nicht geprüft werden: '.$e->getMessage());
    http_response_code(503);
    exit('Die Jahresplanung ist derzeit nicht verfügbar.');
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Jahresplanung – Dienstplanung</title>
<link rel="stylesheet" href="/assets/css/app.css?v=20261208-07">
<script type="module" src="/assets/js/year-planning.js?v=20261208-09"></script>
</head>
<body class="admin-page year-planning-page">
<header class="topbar"><strong>Dienstplanung</strong><div class="topbar-account"><span id="current-user"></span><a class="button secondary" href="/verwaltung.php">Zur Verwaltung</a><a class="button secondary" href="/">Zum Dienstplan</a></div></header>
<main class="page-shell">
<section class="page-heading"><div><p class="eyebrow">Teamleitung · eigenständiger Planungsbereich</p><h1>Jahresplanung</h1><p class="muted">Rotationsplätze konfigurieren, Abwesenheiten prüfen, Berechnungsvarianten vergleichen und erst nach ausdrücklicher Bestätigung übernehmen.</p></div></section>
<section class="panel">
<div class="year-plan-controls">
<div><label for="year-team">Team</label><select id="year-team"></select></div>
<div><label for="year-value">Planungsjahr</label><select id="year-value"><option>2027</option><option>2028</option><option>2029</option><option>2030</option><option>2031</option><option>2032</option><option>2033</option><option>2034</option><option>2035</option></select></div>
</div>
<p id="year-plan-message" class="form-message" role="status" aria-live="polite"></p>
</section>
<section class="panel">
<div class="panel-heading"><div><h2>1. Rotationsplätze</h2><p class="muted">Die sechs Plätze werden dem Team zugeordnet. Teamleitungen werden nicht als Rotationsmitglieder angeboten.</p></div></div>
<div id="rotation-slot-fields" class="rotation-slot-grid"></div>
<button id="save-rotation-slots" class="button secondary" type="button">Rotationsplätze speichern</button>
<p id="rotation-slot-message" class="form-message" role="status"></p>
</section>
<section class="panel">
<div class="panel-heading"><div><h2>2. Abwesenheiten im Jahresverlauf</h2><p class="muted">Tage mit mindestens zwei gleichzeitig abwesenden Mitarbeitern werden in der Vorschau hervorgehoben.</p></div></div>
<div id="absence-year-overview" class="absence-year-overview"><p class="muted">Die Übersicht wird mit der Berechnung erstellt.</p></div>
</section>
<section class="panel">
<div class="panel-heading"><div><h2>3. Berechnungsversuche</h2><p class="muted">Die Berechnung verändert noch keine Dienste. Vorläufige Abwesenheiten können wahlweise als Planungshindernis berücksichtigt werden.</p></div></div>
<label class="checkbox-label"><input id="include-provisional" type="checkbox"> Vorläufige Abwesenheiten bei der Berechnung wie feste Abwesenheiten behandeln</label>
<div class="year-plan-actions"><button id="calculate-year-plan" class="button primary" type="button">Jahresplan berechnen</button><button id="commit-year-plan" class="button primary" type="button" disabled>Vorschlag übernehmen</button></div>
<p class="muted">Optimierungsziele: möglichst mindestens zwei vollständig freie Wochenenden je Mitarbeiter und Monat sowie ein drittes teilweise freies Wochenende. Das bleibt eine weiche Präferenz, damit die 24/7-Abdeckung bei Abwesenheiten und unterschiedlichen Verträgen Vorrang behält. Die Zuweisung bevorzugt außerdem die Reihenfolge Frühdienst → Spätdienst → Nachtdienst und zusammenhängende Dienstblöcke.</p>
<div id="year-plan-summary" class="year-plan-summary" hidden></div>
<div id="year-plan-alternatives" class="year-plan-alternatives"></div>
<div id="year-plan-conflicts"></div>
<div id="year-plan-report" class="table-wrap"></div>
<p class="muted">Schichtzeiten bleiben fest: FD 06–14, SD 14–22, ND 22–06; am Wochenende FD-WE und SD-WE Samstag/Sonntag sowie ND-WE Samstag 22–Sonntag 06 und Sonntag 22–Montag 06. ND wird gemäß Verwaltungseinstellung anteilig angerechnet (Standard 1/8 = 1 Stunde). Für Ruhezeit und Überschneidungen zählt die volle Schichtdauer. Die Berechnung verwendet mindestens 14 Stunden Ruhezeit; durch die festen Schichtwechsel liegen mögliche Folgedienste in der Regel mindestens 16 Stunden auseinander. Die Sollstunden-Gutschrift bei Urlaub, Fortbildung und Elternzeit ist noch nicht abschließend rechtlich festgelegt und wird in dieser vorläufigen Verteilungsrechnung nicht zusätzlich abgezogen.</p>
</section>
<section class="panel">
<h2>4. Übernahme</h2>
<p class="muted">Planungskonflikte und vorläufige Abwesenheiten werden vollständig angezeigt, verhindern die Übernahme aber nicht. Die Teamleitung entscheidet nach Prüfung und ausdrücklicher Bestätigung, ob sie den Vorschlag trotzdem übernimmt und die offenen Punkte anschließend manuell bearbeitet. Technische Voraussetzungen bleiben: ausreichende vertragliche Gesamtstundenkapazität, hinterlegte Vertragsstunden für alle sechs Rotationsmitglieder und noch keine gespeicherten Dienste im Zieljahr. Bestehende Dienste werden niemals überschrieben.</p>
<p id="commit-result" class="form-message" role="status"></p>
</section>
<section class="panel">
<div class="panel-heading"><div><h2>5. Bestehende Dienstpläne: operative Konflikte</h2><p class="muted">Prüft bereits gespeicherte Dienste auf feste Abwesenheiten und zu kurze Ruhezeiten. Ersatzvorschläge werden nur angezeigt und nicht automatisch eingetragen.</p></div></div>
<button id="check-operational-conflicts" class="button secondary" type="button">Aktuelle Konflikte prüfen</button>
<p id="operational-conflict-message" class="form-message" role="status"></p>
<div id="operational-conflict-list"></div>
</section>
</main>
</body>
</html>
