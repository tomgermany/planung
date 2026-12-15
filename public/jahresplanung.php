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
<link rel="stylesheet" href="/assets/css/app.css?v=20261215-03">
<script type="module" src="/assets/js/year-planning.js?v=20261212-02"></script>
</head>
<body class="admin-page year-planning-page">
<header class="topbar"><strong class="topbar-brand"><svg class="topbar-brand-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="17" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M16 2v4M8 2v4M3 9h18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M8 13h.01M12 13h.01M16 13h.01M8 17h.01M12 17h.01" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg><span>Dienstplanung</span></strong><div class="topbar-account"><span id="current-user"></span><a class="button secondary" href="/verwaltung.php"><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915"/><circle cx="12" cy="12" r="3"/></svg>Zur Verwaltung</a><a class="button secondary" href="/"><svg class="topbar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M16 2v3M8 2v3M3 9h18M17 13h-6M13 17H7M7 13h.01M17 17h.01"/></svg>Zum Dienstplan</a></div></header>
<main class="page-shell">
<section class="page-heading"><div><p class="eyebrow">Teamleitung · eigenständiger Planungsbereich</p><h1>Jahresplanung</h1><p class="muted">Wähle ein Planungsmodell (Rotation, Block oder Pool). Die Berechnung berücksichtigt die aktiven Mitarbeiter, ihre Wochenstunden und Abwesenheiten und zeigt die entstehenden Konflikte. Jedes Modell lässt sich berechnen und vergleichen. Mit der ausdrücklichen Übernahme entscheidest du dich für ein Modell; es wird als Dienstplanmodell des Teams gesetzt und der Dienstplan geschrieben.</p></div></section>
<section class="panel">
<div class="year-plan-controls">
<div><label for="year-team">Team</label><select id="year-team"></select></div>
<div><label for="plan-model">Planungsmodell</label><select id="plan-model"><option value="rotation">Rotation – Sechs-Wochen-Matrix</option><option value="block" selected>Block – 2-/4-Tage-Blöcke</option><option value="pool">Pool – offene Dienste</option></select></div>
<div><label for="year-value">Planungsjahr</label><select id="year-value"><option>2027</option><option>2028</option><option>2029</option><option>2030</option><option>2031</option><option>2032</option><option>2033</option><option>2034</option><option>2035</option></select></div>
</div>
<p id="model-description" class="muted"></p>
<p id="team-model-note" class="muted"></p>
<p id="year-plan-message" class="form-message" role="status" aria-live="polite"></p>
<div class="year-plan-team-roster">
    <h2>Beteiligte Mitarbeiter</h2>
    <p id="year-plan-roster-note" class="muted"></p>
    <ul id="year-plan-team-members" class="year-plan-team-members"><li class="muted">Mitarbeiterliste wird geladen …</li></ul>
</div>
</section>
<section id="rotation-slots-panel" class="panel" hidden>
<div class="panel-heading"><div><h2>Rotationsplätze (nur Rotationsmodell)</h2><p class="muted">Die sechs Plätze der Sechs-Wochen-Matrix werden aktiven Teammitgliedern zugeordnet. Die Teamleitung kann einen Platz belegen, wenn sie als Schichtkraft mitarbeitet. Das Blockmodell und das Poolmodell verwenden diese Zuordnung nicht.</p></div></div>
<div id="rotation-slot-fields" class="rotation-slot-grid"></div>
<button id="save-rotation-slots" class="button secondary" type="button">Rotationsplätze speichern</button>
<p id="rotation-slot-message" class="form-message" role="status"></p>
</section>
<section class="panel">
<div class="panel-heading"><div><h2>1. Abwesenheiten im Jahresverlauf</h2><p class="muted">Tage mit mindestens zwei gleichzeitig abwesenden Mitarbeitern werden in der Vorschau hervorgehoben.</p></div></div>
<div id="absence-year-overview" class="absence-year-overview"><p class="muted">Die Übersicht wird mit der Berechnung erstellt.</p></div>
</section>
<section class="panel">
<div class="panel-heading"><div><h2>2. Plan berechnen und Konflikte prüfen</h2><p id="calculate-description" class="muted"></p></div></div>
<label class="checkbox-label"><input id="include-provisional" type="checkbox"> Vorläufige Abwesenheiten bei der Berechnung wie feste Abwesenheiten behandeln</label>
<div class="year-plan-actions"><button id="calculate-year-plan" class="button primary" type="button">Plan berechnen</button><button id="calculate-all-models" class="button secondary" type="button">Alle Modelle berechnen und vergleichen</button><button id="commit-year-plan" class="button primary" type="button" disabled>Plan übernehmen</button></div>
<p id="commit-hint" class="muted"></p>
<div id="model-comparison" class="year-plan-comparison"></div>
<div id="year-plan-comparison" class="year-plan-comparison"></div>
<div id="year-plan-variant-choice" class="year-plan-variant-choice" hidden>
<label for="year-plan-variant">Für die Detailansicht und spätere Übernahme auswählen</label>
<select id="year-plan-variant">
<option value="current">Variante 1 – bisherige Vorgaben</option>
<option value="hours_24_48">Variante 2 – mindestens 24 Stunden nach Früh/Spät und 48 Stunden nach Nacht frei</option>
</select>
</div>
<div class="planning-evaluation-rules">
<h3 id="model-rules-title">Regeln des Modells</h3>
<ul id="model-rules"></ul>
</div>
<div id="year-plan-summary" class="year-plan-summary" hidden></div>
<div id="year-plan-alternatives" class="year-plan-alternatives"></div>
<div id="year-plan-conflicts"></div>
<div id="year-plan-report" class="table-wrap"></div>
<p class="muted">Schichtzeiten: Frühdienst 06–14 Uhr, Spätdienst 14–22 Uhr und Nachtdienst 22–06 Uhr. Jede Schicht deckt volle acht Stunden ab; im Rotations- und Poolmodell tragen die Wochenenddienste die Kürzel FD-WE, SD-WE und ND-WE. Die Nachtdienstgutschrift wirkt sich ausschließlich auf das Stundenkonto aus. Die Sollstunden-Gutschrift bei Urlaub, Fortbildung und Elternzeit ist noch nicht abschließend rechtlich festgelegt und wird in dieser vorläufigen Verteilungsrechnung nicht zusätzlich abgezogen.</p>
</section>
<section class="panel">
<h2>4. Übernahme</h2>
<p class="muted">Berechnen ist für jedes Modell möglich und verändert keine Dienste. Mit der Übernahme legst du das Modell fest: Das Dienstplanmodell des Teams wird auf das gewählte Modell gesetzt (Rotation und Block: Rotation/Block, Pool: Pool) und der Plan geschrieben. Das ist nur möglich, solange das Team noch keine Dienste hat oder bereits dieses Modell nutzt, und im Zieljahr keine Dienste gespeichert sind. Bei Rotation und Block müssen außerdem eine ausreichende vertragliche Gesamtkapazität und Wochenstunden für alle beteiligten Schichtkräfte hinterlegt sein. Planungskonflikte blockieren die Übernahme nicht, müssen aber vorher geprüft werden. Bestehende Dienste werden niemals überschrieben.</p>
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
