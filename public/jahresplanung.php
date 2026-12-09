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
<div class="panel-heading"><div><h2>3. Variantenvergleich</h2><p class="muted">Beide Ruhezeitvarianten werden mit denselben Rotationsplätzen, Vertragsstunden und Abwesenheiten berechnet. Die Berechnung verändert noch keine Dienste. Vorläufige Abwesenheiten können wahlweise wie feste Abwesenheiten berücksichtigt werden.</p></div></div>
<label class="checkbox-label"><input id="include-provisional" type="checkbox"> Vorläufige Abwesenheiten bei der Berechnung wie feste Abwesenheiten behandeln</label>
<div class="year-plan-actions"><button id="calculate-year-plan" class="button primary" type="button">Beide Varianten berechnen</button><button id="commit-year-plan" class="button primary" type="button" disabled>Ausgewählte Variante übernehmen</button></div>
<div id="year-plan-comparison" class="year-plan-comparison"></div>
<div class="year-plan-variant-choice">
<label for="year-plan-variant">Für die Detailansicht und spätere Übernahme auswählen</label>
<select id="year-plan-variant">
<option value="current">Variante 1 – bisherige Vorgaben</option>
<option value="hours_24_48">Variante 2 – mindestens 24 Stunden nach Früh/Spät und 48 Stunden nach Nacht frei</option>
</select>
</div>
<div class="planning-evaluation-rules">
<h3>Vorgaben und Reihenfolge der Berechnung</h3>
<p>Der Generator erstellt einen möglichst ausgewogenen Vorschlag. Die Kriterien werden in dieser Reihenfolge bewertet: Ein nachrangiges Ziel darf eine Verschlechterung eines vorrangigen Ziels nicht ausgleichen.</p>
<ol>
<li><strong>Belastungsverteilung nach Vertragsumfang:</strong> Gezählt werden die tatsächlichen Diensttage. Früh-, Spät- und Nachtdienst zählen jeweils als eine gleichwertige Belastungseinheit. Die Zielverteilung wird proportional zu den hinterlegten Wochenstunden berechnet. Die reduzierte Nachtanrechnung spielt bei dieser Belastungsbewertung keine Rolle.</li>
<li><strong>Urlaub und Ruhezeiten:</strong> Es soll höchstens eine Person gleichzeitig im Urlaub sein. Überschneidungen werden in der Vorschau ausdrücklich angezeigt und müssen vor einer Übernahme geklärt werden. Variante 1 verwendet die bisherigen Regeln (ein vollständiger freier Kalendertag nach Früh-/Spätdienst, zwei nach Nachtdienst). Variante 2 prüft stattdessen mindestens 24 Stunden nach Früh-/Spätdienst und 48 Stunden nach Nachtdienst. Innerhalb eines fortlaufenden Schichtblocks bleibt die bisherige Ruhezeitprüfung bestehen.</li>
<li><strong>Freie Wochenenden:</strong> Wochenendblöcke laufen Freitag bis Sonntag und werden nicht geteilt. Ein Wochenende gilt nur dann als vollständig frei, wenn Freitag, Samstag und Sonntag kein Dienst zugeordnet ist. Mindestgrenze: mindestens zwei vollständig freie Wochenenden je Mitarbeiter und vollständigem Sechs-Wochen-Zyklus. Die automatische Suche akzeptiert keinen Blocktausch, der diese Grenze unterschreitet. Innerhalb dieser Grenze soll die Zahl der gearbeiteten Wochenenden möglichst ausgewogen sein.</li>
<li><strong>Verteilung der Dienstfamilien:</strong> Früh-, Spät- und Nachtdienste sollen über das Jahr möglichst gleichmäßig verteilt werden.</li>
<li><strong>Stundenkonto:</strong> Erst zum Schluss wird die Abweichung zwischen Sollstunden und angerechneten Stunden berücksichtigt. Nachtdienste werden hierfür mit dem in der Verwaltung eingestellten Prozentsatz (Standard 12,5&nbsp;%) gutgeschrieben. Diese Gutschrift verändert niemals die Belastungszählung.</li>
</ol>
<p><strong>Blockbildung:</strong> FD, SD und ND umfassen Montag bis Donnerstag (vier Tage). FD-WE, SD-WE und ND-WE umfassen Freitag bis Sonntag (drei Tage). Die automatische Suche tauscht zunächst vollständige Blöcke; sie teilt einen Vier-Tages-Block nicht routinemäßig auf. Eine erforderliche Sonderaufteilung kann die Teamleitung nach Prüfung manuell vornehmen.</p>
<p><strong>Best-Effort-Prinzip:</strong> Nicht jeder Konflikt lässt sich automatisch lösen. Der Generator erzeugt trotzdem einen Vorschlag, zeigt Abwesenheits- und Ruhezeitkonflikte an und überlässt die abschließende Korrektur der Teamleitung. Die Übernahme erfordert deren ausdrückliche Bestätigung.</p>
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
