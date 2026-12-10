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
<link rel="stylesheet" href="/assets/css/app.css?v=20261209-04">
<script type="module" src="/assets/js/year-planning.js?v=20261209-04"></script>
</head>
<body class="admin-page year-planning-page">
<header class="topbar"><strong>Dienstplanung</strong><div class="topbar-account"><span id="current-user"></span><a class="button secondary" href="/verwaltung.php">Zur Verwaltung</a><a class="button secondary" href="/">Zum Dienstplan</a></div></header>
<main class="page-shell">
<section class="page-heading"><div><p class="eyebrow">Teamleitung · eigenständiger Planungsbereich</p><h1>Jahresplanung</h1><p class="muted">Das 2-/4-Tage-Blockmodell berücksichtigt sechs aktive Mitarbeiter, Vertragsstunden und Abwesenheiten. Die Vorschau wird erst nach ausdrücklicher Bestätigung übernommen.</p></div></section>
<section class="panel">
<div class="year-plan-controls">
<div><label for="year-team">Team</label><select id="year-team"></select></div>
<div><label for="year-value">Planungsjahr</label><select id="year-value"><option>2027</option><option>2028</option><option>2029</option><option>2030</option><option>2031</option><option>2032</option><option>2033</option><option>2034</option><option>2035</option></select></div>
</div>
<p id="year-plan-message" class="form-message" role="status" aria-live="polite"></p>
</section>
<section class="panel" hidden>
<div class="panel-heading"><div><h2>Alte Rotationsplätze</h2><p class="muted">Die feste Matrixzuordnung wird vom neuen Blockmodell nicht mehr verwendet. Alle sechs aktiven Teammitglieder einschließlich Teamleitung werden automatisch berücksichtigt.</p></div></div>
<div id="rotation-slot-fields" class="rotation-slot-grid"></div>
<button id="save-rotation-slots" class="button secondary" type="button">Rotationsplätze speichern</button>
<p id="rotation-slot-message" class="form-message" role="status"></p>
</section>
<section class="panel">
<div class="panel-heading"><div><h2>1. Abwesenheiten im Jahresverlauf</h2><p class="muted">Tage mit mindestens zwei gleichzeitig abwesenden Mitarbeitern werden in der Vorschau hervorgehoben.</p></div></div>
<div id="absence-year-overview" class="absence-year-overview"><p class="muted">Die Übersicht wird mit der Berechnung erstellt.</p></div>
</section>
<section class="panel">
<div class="panel-heading"><div><h2>2. Blockplanung berechnen</h2><p class="muted">Der Generator verteilt Früh-, Spät- und Nachtdienste in zusammenhängenden Zwei- oder Viererblöcken auf alle sechs Mitarbeiter. Vertragsstunden und feste Abwesenheiten werden berücksichtigt. Die Vorschau verändert noch keine Dienste.</p></div></div>
<label class="checkbox-label"><input id="include-provisional" type="checkbox"> Vorläufige Abwesenheiten bei der Berechnung wie feste Abwesenheiten behandeln</label>
<div class="year-plan-actions"><button id="calculate-year-plan" class="button primary" type="button">Blockplan berechnen</button><button id="commit-year-plan" class="button primary" type="button" disabled>Blockplan übernehmen</button></div>
<div id="year-plan-comparison" class="year-plan-comparison"></div>
<div class="year-plan-variant-choice" hidden>
<label for="year-plan-variant">Planungsmodell</label>
<select id="year-plan-variant">
<option value="current">Blockmodell – 2/4 Tage, mindestens 1 freier Tag</option>

</select>
</div>
<div class="planning-evaluation-rules">
<h3>Regeln des Blockmodells</h3>
<ul>
<li>Jeden Kalendertag besetzt der Generator genau einen Frühdienst (06–14 Uhr), einen Spätdienst (14–22 Uhr) und einen Nachtdienst (22–06 Uhr).</li>
<li>Jede Person arbeitet in zusammenhängenden Blöcken von zwei oder vier Tagen derselben Schichtfamilie. Die Teamleitung zählt als reguläre Schichtkraft.</li>
<li>Nach Früh- und Spätblöcken folgt mindestens ein vollständig dienstfreier Kalendertag. Nach einem Nachtblock folgen drei vollständig freie Kalendertage; der Morgen nach der letzten Nachtschicht zählt dabei nicht als voller freier Tag.</li>
<li>Die Reihenfolge Früh → Spät → Nacht → Früh wird bevorzugt. Rückwärtswechsel wie Spät → Früh oder Nacht → Spät werden stark vermieden.</li>
<li>Die Zahl der Dienste wird proportional zu den vertraglichen Wochenstunden verteilt. Früh-, Spät- und Nachtdienst zählen dabei jeweils als eine volle Belastungseinheit; die reduzierte Nachtanrechnung wirkt sich nur auf die gutgeschriebenen Stunden aus.</li>
<li>Wochenenddienste werden möglichst auf ein kleines Team konzentriert, damit mehr Mitarbeiter ein vollständig freies Wochenende erhalten; über das Jahr wird die Wochenendbelastung vertragsanteilig ausgeglichen. Früh-, Spät- und Nachtanteile werden ebenfalls möglichst ausgewogen verteilt. Abwesenheiten werden als feste Sperren berücksichtigt; vorläufige Abwesenheiten können optional wie feste Sperren behandelt werden.</li>
</ul>
</div>
<div id="year-plan-summary" class="year-plan-summary" hidden></div>
<div id="year-plan-alternatives" class="year-plan-alternatives"></div>
<div id="year-plan-conflicts"></div>
<div id="year-plan-report" class="table-wrap"></div>
<p class="muted">Schichtzeiten: FD 06–14, SD 14–22 und ND 22–06 von Montag bis Donnerstag; FD-WE 06–14, SD-WE 14–22 und ND-WE 22–06 von Freitag bis Sonntag. Die letzte Wochenend-Nacht endet am Montag um 06:00 Uhr. Es wird keine Mittagspause abgezogen; jede Schicht deckt volle acht Stunden ab. Für Ruhezeit und Überschneidungen zählt die volle Schichtdauer. Die Nachtgutschrift wirkt sich ausschließlich auf das Stundenkonto aus. Die Sollstunden-Gutschrift bei Urlaub, Fortbildung und Elternzeit ist noch nicht abschließend rechtlich festgelegt und wird in dieser vorläufigen Verteilungsrechnung nicht zusätzlich abgezogen.</p>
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
