/**
 * Eigenständige Oberfläche für die Jahresplanung.
 * Die Teamleitung wählt ein Planungsmodell (Rotation, Block, Pool); alle Berechnungen laufen über die
 * geschützte PHP-API und bleiben schreibfrei, bis die Vorschau ausdrücklich übernommen wird.
 */
let csrfToken = '';
let currentUser = null;
let activeTeamId = null;
/** Berechnete Vorschauen je Modell und Ruhezeitvariante: previewResults['block:current']. */
let previewResults = {};
let selectedRestVariant = 'current';
let teamMembers = [];
let savedSlots = [];
let teamScheduleModel = 'pending';
let teamShiftCount = 0;
/** Ids der für die Berechnung ausgewählten Mitarbeiter. */
let participantSelection = new Set();

const MODELS = {
    rotation: {
        label: 'Rotation (Sechs-Wochen-Matrix)',
        short: 'Rotation',
        description: 'Feste Sechs-Wochen-Matrix mit sechs Rotationsplätzen: FD, SD und ND laufen Montag bis Donnerstag, FD-WE, SD-WE und ND-WE Freitag bis Sonntag. Geprüft werden sechs Matrix-Startphasen; Abwesenheiten, Wochenenden und Vertragsanteile werden durch den Tausch ganzer Blöcke optimiert.',
        calculate: 'Die Rotation wird mit den gespeicherten Rotationsplätzen, den Wochenstunden und Abwesenheiten berechnet. Beide Ruhezeitvarianten werden nacheinander berechnet; das kann einen Moment dauern.',
        rules: [
            'Jede Kalenderwoche erhält sechs vollständige Blöcke, je einen pro Rotationsplatz; die Sechs-Wochen-Matrix bestimmt die Grundverteilung.',
            'Belastung: Gezählt werden die Diensttage proportional zu den hinterlegten Wochenstunden. Früh-, Spät- und Nachtdienst zählen gleich.',
            'Ruhezeiten: Variante 1 verlangt einen vollständig freien Kalendertag nach Früh-/Spätdienst und zwei nach Nachtdienst. Variante 2 prüft mindestens 24 Stunden nach Früh-/Spätdienst und 48 Stunden nach Nachtdienst.',
            'Urlaub: Höchstens eine Person gleichzeitig; Überschneidungen werden angezeigt. Feste Abwesenheiten werden durch Umverteilen ganzer Blöcke möglichst vermieden.',
            'Wochenenden (Freitag bis Sonntag) werden nicht geteilt; je Mitarbeiter und Sechs-Wochen-Zyklus bleiben mindestens zwei Wochenenden vollständig frei.',
            'Best-Effort: Nicht lösbare Konflikte bleiben im Vorschlag sichtbar und werden als Planungskonflikte angezeigt.'
        ]
    },
    block: {
        label: 'Block (2-/4-Tage-Blöcke)',
        short: 'Block',
        description: 'Tagesgenauer Generator für genau sechs aktive Schichtkräfte einschließlich Teamleitung. Jeden Tag werden je ein Früh-, Spät- und Nachtdienst in zusammenhängenden Zwei- oder Viererblöcken besetzt.',
        calculate: 'Der Generator verteilt Früh-, Spät- und Nachtdienste in zusammenhängenden Zwei- oder Viererblöcken auf alle sechs Mitarbeiter. Vertragsstunden und feste Abwesenheiten werden berücksichtigt.',
        rules: [
            'Jeden Kalendertag besetzt der Generator genau einen Frühdienst (06–14 Uhr), einen Spätdienst (14–22 Uhr) und einen Nachtdienst (22–06 Uhr).',
            'Jede Person arbeitet in zusammenhängenden Blöcken von zwei oder vier Tagen derselben Schichtfamilie. Die Teamleitung zählt als reguläre Schichtkraft.',
            'Nach Früh- und Spätblöcken folgt mindestens ein vollständig dienstfreier Kalendertag. Nach einem Nachtblock folgen drei vollständig freie Kalendertage; der Morgen nach der letzten Nachtschicht zählt dabei nicht als voller freier Tag.',
            'Die Reihenfolge Früh → Spät → Nacht → Früh wird bevorzugt. Rückwärtswechsel wie Spät → Früh oder Nacht → Spät werden stark vermieden.',
            'Die Zahl der Dienste wird proportional zu den vertraglichen Wochenstunden verteilt.',
            'Wochenenddienste werden möglichst auf ein kleines Team konzentriert, damit mehr Mitarbeiter ein vollständig freies Wochenende erhalten. Feste Abwesenheiten sind harte Sperren; vorläufige Abwesenheiten können optional wie feste behandelt werden.'
        ]
    },
    pool: {
        label: 'Pool (offene Dienste)',
        short: 'Pool',
        description: 'Es werden keine Personen fest zugeordnet. Für jeden Tag entstehen offene Früh-, Spät- und Nachtdienste, die Mitarbeiter selbst übernehmen. Die Berechnung zeigt, ob die aktiven Mitarbeiter mit ihren Wochenstunden und Abwesenheiten die Besetzung abdecken können.',
        calculate: 'Der Pool wird auf Basis der aktiven Mitarbeiter, ihrer Wochenstunden und Abwesenheiten geprüft. Es entstehen keine Personenzuordnungen, sondern Besetzungs- und Kapazitätskonflikte.',
        rules: [
            'Jeden Kalendertag entstehen drei offene Dienste (Früh, Spät, Nacht); an Wochenenden mit den Kürzeln FD-WE, SD-WE und ND-WE.',
            'Besetzungskonflikt: An Tagen mit weniger als drei verfügbaren Mitarbeitern können nicht alle Dienste übernommen werden. Zusammenhängende Tage werden zu einem Zeitraum zusammengefasst.',
            'Kapazitätskonflikt: Je Monat werden die vertraglichen Wochenstunden aller Mitarbeiter abzüglich ihrer Abwesenheitstage mit dem Dienstbedarf von 24 Stunden je Tag verglichen.',
            'Der faire Dienstanteil je Mitarbeiter richtet sich nach Wochenstunden und Verfügbarkeit.',
            'Ruhezeiten und Abwesenheiten prüft das System erst, wenn ein Mitarbeiter einen offenen Dienst übernimmt.'
        ]
    }
};
const TEAM_MODEL_LABELS = { pending: 'noch nicht festgelegt', rotation: 'Rotation/Block', pool: 'Pool' };

const byId = (id) => document.getElementById(id);
const selectedModel = () => byId('plan-model').value;
const participantIds = () => teamMembers.map((member) => Number(member.id)).filter((id) => participantSelection.has(id));
const targetTeamModel = (model) => (model === 'pool' ? 'pool' : 'rotation');
/** Kann das Modell mit der Übernahme als Teammodell gesetzt werden (kein Dienst im Team oder schon passend)? */
const modelSwitchAllowed = (model) => teamScheduleModel === targetTeamModel(model) || teamShiftCount === 0;
const resultKey = (model, variant) => model + ':' + (model === 'pool' ? 'current' : variant);
const currentResult = () => previewResults[resultKey(selectedModel(), selectedRestVariant)] ?? null;

/** Ruft einen API-Endpunkt auf und vereinheitlicht Fehlerbehandlung und CSRF-Schutz. */
async function api(path, options = {}) {
    const method = options.method ?? 'GET';
    const headers = { Accept: 'application/json', ...(options.body ? { 'Content-Type': 'application/json' } : {}) };
    if (method !== 'GET' && csrfToken) headers['X-CSRF-Token'] = csrfToken;
    const response = await fetch('/api/v1/' + path, {
        method, headers, credentials: 'same-origin',
        body: options.body ? JSON.stringify(options.body) : undefined
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.success !== true) throw new Error(data.error?.message ?? 'Die Anfrage ist fehlgeschlagen.');
    return data;
}

/** Zeigt eine Meldung an der angegebenen Stelle. */
function message(id, text, isError = false) {
    const node = byId(id);
    node.textContent = text;
    node.classList.toggle('error', isError);
}

/** Formatiert Stundenwerte ohne unnötige Nachkommastellen. */
function hours(value) {
    return Number(value).toLocaleString('de-DE', { maximumFractionDigits: 1 }) + ' h';
}

/** Lädt Teams und Mitarbeiterdaten der aktuellen Teamleitung. */
async function initialize() {
    try {
        const csrf = await api('auth/csrf');
        csrfToken = csrf.csrf_token;
        const auth = await api('auth/me');
        currentUser = auth.user;
        byId('current-user').textContent = currentUser.display_name ?? '';
        const teams = Array.isArray(currentUser.teams) ? currentUser.teams : [];
        // Alle Modelle sind für jedes Team berechenbar; nur die Übernahme ist an das Teammodell gebunden.
        const available = teams.filter((team) => {
            const roles = Array.isArray(team.roles) ? team.roles : [];
            return roles.includes('team_lead') || team.role === 'team_lead' || team.is_team_lead === true;
        });
        if (!available.length) throw new Error('Für dieses Konto ist kein Team mit Teamleitungsrechten hinterlegt.');
        byId('year-team').replaceChildren(...available.map((team) => {
            const option = document.createElement('option');
            option.value = String(team.id);
            option.textContent = team.name + ' – ' + (TEAM_MODEL_LABELS[team.schedule_model] ?? team.schedule_model);
            return option;
        }));
        const requestedTeamId = new URLSearchParams(window.location.search).get('team_id');
        const preferredTeam = available.find((team) => String(team.id) === requestedTeamId);
        const initialTeam = preferredTeam ?? available[0];
        byId('year-team').value = String(initialTeam.id);
        activeTeamId = Number(initialTeam.id);
        const requestedModel = new URLSearchParams(window.location.search).get('model');
        if (requestedModel && MODELS[requestedModel]) byId('plan-model').value = requestedModel;
        else if (initialTeam.schedule_model === 'pool') byId('plan-model').value = 'pool';
        await loadTeamConfiguration();
    } catch (error) {
        message('year-plan-message', error.message, true);
    }
}

/** Lädt aktive Mitarbeiter, bestehende Rotationsplätze und das gespeicherte Teammodell. */
async function loadTeamConfiguration() {
    activeTeamId = Number(byId('year-team').value);
    invalidatePreview(false);
    const data = await api('team/year-planning/members?team_id=' + activeTeamId);
    teamMembers = Array.isArray(data.members) ? data.members : [];
    savedSlots = Array.isArray(data.slots) ? data.slots : [];
    teamScheduleModel = data.schedule_model ?? 'pending';
    teamShiftCount = Number(data.team_shift_count ?? 0);
    participantSelection = new Set(teamMembers.map((member) => Number(member.id)));
    renderRotationSlots();
    renderTeamRoster();
    updateModelView();
}

/** Prüft die Voraussetzungen des gewählten Modells und liefert Hinweise für die Teamleitung. */
function modelProblems(model) {
    const problems = [];
    const selected = participantIds();
    if (model === 'block') {
        if (selected.length !== 6) problems.push('genau sechs Mitarbeiter müssen ausgewählt sein (ausgewählt: ' + selected.length + ')');
    } else if (model === 'rotation') {
        if (!rotationSlotsSaved()) {
            problems.push('alle sechs Rotationsplätze müssen zugeordnet und gespeichert sein');
        } else if (savedSlots.some((slot) => !participantSelection.has(Number(slot.employee_user_id)))) {
            problems.push('ein Rotationsplatz ist mit einer nicht ausgewählten Person belegt');
        }
    } else if (selected.length < 1) {
        problems.push('mindestens ein Mitarbeiter muss ausgewählt sein');
    }
    return problems;
}

/** Sind sechs Rotationsplätze gespeichert und stimmen sie mit der Auswahl überein? */
function rotationSlotsSaved() {
    const savedIds = savedSlots.slice().sort((a, b) => Number(a.slot_no) - Number(b.slot_no))
        .map((entry) => Number(entry.employee_user_id));
    if (savedIds.length !== 6 || savedIds.some((id) => !id)) return false;
    const selectedIds = Array.from({ length: 6 }, (_, index) => Number(byId('rotation-slot-' + (index + 1))?.value ?? 0));
    return selectedIds.every((id, index) => id === savedIds[index]);
}

/** Passt Beschreibung, Regeln, Schaltflächen und Voraussetzungshinweise an das gewählte Modell an. */
function updateModelView() {
    const model = selectedModel();
    const info = MODELS[model];
    byId('model-description').textContent = info.description;
    byId('calculate-description').textContent = info.calculate + ' Die Vorschau verändert noch keine Dienste.';
    byId('model-rules-title').textContent = 'Regeln des Modells „' + info.short + '“';
    byId('model-rules').replaceChildren(...info.rules.map((rule) => {
        const item = document.createElement('li');
        item.textContent = rule;
        return item;
    }));
    byId('rotation-slots-panel').hidden = model !== 'rotation';
    byId('calculate-year-plan').textContent = info.short + ' berechnen';
    byId('commit-year-plan').textContent = info.short + '-Plan übernehmen';
    byId('year-plan-roster-note').textContent = model === 'pool'
        ? 'Wähle die Mitarbeiter, die offene Dienste übernehmen können (mindestens eine Person, mit Mitarbeiterrolle).'
        : model === 'block'
            ? 'Wähle genau sechs Mitarbeiter für das Blockmodell. Die Teamleitung nimmt teil, wenn sie ausgewählt ist.'
            : 'Wähle die beteiligten Mitarbeiter; die sechs Rotationsplätze unten müssen mit ausgewählten Personen belegt sein. Die Teamleitung kann einen Platz belegen.';
    byId('team-model-note').textContent = 'Aktuelles Dienstplanmodell des Teams: ' + (TEAM_MODEL_LABELS[teamScheduleModel] ?? teamScheduleModel)
        + '. Du kannst alle Modelle berechnen und vergleichen; mit der Übernahme legst du das Modell des Teams fest'
        + (teamShiftCount > 0 ? ' (nur möglich, solange das Team noch keine Dienste hat – aktuell ' + teamShiftCount + ' vorhanden).' : '.');

    const problems = modelProblems(model);
    byId('calculate-year-plan').disabled = problems.length > 0;
    byId('calculate-all-models').disabled = false;
    if (problems.length) {
        message('year-plan-message', 'Planung mit dem Modell „' + info.short + '“ noch nicht möglich: ' + problems.join('; ') + '.', true);
    } else {
        message('year-plan-message', 'Bereit: Modell „' + info.short + '“ kann berechnet werden.');
    }
    showStoredResult();
}

/** Zeigt die zum gewählten Modell bereits berechnete Vorschau oder leert die Detailansicht. */
function showStoredResult() {
    const model = selectedModel();
    byId('year-plan-variant-choice').hidden = model !== 'rotation'
        || !previewResults[resultKey('rotation', 'hours_24_48')];
    const result = currentResult();
    if (result) {
        renderPreview(result);
    } else {
        clearDetails();
        byId('commit-year-plan').disabled = true;
        byId('commit-hint').textContent = '';
    }
}

/** Leert die Detailansicht der Vorschau. */
function clearDetails() {
    byId('year-plan-summary').hidden = true;
    byId('year-plan-alternatives').replaceChildren();
    byId('year-plan-conflicts').replaceChildren();
    byId('year-plan-report').replaceChildren();
    byId('year-plan-comparison').replaceChildren();
}

/**
 * Zeigt transparent, welche aktiven Teammitglieder berücksichtigt werden.
 * Die Teamleitung wird anhand ihrer teambezogenen Rolle gekennzeichnet, aber nicht gesondert behandelt.
 */
function renderTeamRoster() {
    const host = byId('year-plan-team-members');
    if (!host) return;
    host.replaceChildren();
    teamMembers.forEach((member) => {
        const id = Number(member.id);
        const item = document.createElement('li');
        const label = document.createElement('label');
        const box = document.createElement('input');
        box.type = 'checkbox';
        box.checked = participantSelection.has(id);
        box.addEventListener('change', () => {
            if (box.checked) participantSelection.add(id); else participantSelection.delete(id);
            renderTeamRoster();
            invalidatePreview(true);
        });
        const name = document.createElement('span');
        name.textContent = ' ' + member.display_name;
        label.append(box, name);
        item.append(label);
        if (Number(member.is_team_lead) === 1) {
            const role = document.createElement('strong');
            role.className = 'year-plan-team-lead-label';
            role.textContent = 'Teamleitung';
            item.append(role);
        }
        host.append(item);
    });
    const count = document.createElement('li');
    count.className = 'year-plan-team-count';
    count.textContent = participantSelection.size + ' von ' + teamMembers.length + ' Mitarbeitern für die Berechnung ausgewählt';
    host.append(count);
}

/** Zeichnet die sechs Rotationsplatz-Auswahllisten. */
function renderRotationSlots() {
    const host = byId('rotation-slot-fields');
    host.replaceChildren();
    for (let slot = 1; slot <= 6; slot += 1) {
        const wrapper = document.createElement('div');
        const label = document.createElement('label');
        label.textContent = 'Rotationsplatz ' + slot;
        label.htmlFor = 'rotation-slot-' + slot;
        const select = document.createElement('select');
        select.id = label.htmlFor;
        const empty = document.createElement('option');
        empty.value = '';
        empty.textContent = 'Mitarbeiter auswählen';
        select.append(empty);
        teamMembers.forEach((member) => {
            const option = document.createElement('option');
            option.value = String(member.id);
            option.textContent = member.display_name;
            select.append(option);
        });
        select.addEventListener('change', () => invalidatePreview(true));
        const saved = savedSlots.find((entry) => Number(entry.slot_no) === slot);
        if (saved?.employee_user_id) select.value = String(saved.employee_user_id);
        wrapper.append(label, select);
        host.append(wrapper);
    }
}

/** Speichert die Zuordnung aller sechs Rotationsplätze. */
async function saveSlots() {
    const employeeIds = [];
    for (let slot = 1; slot <= 6; slot += 1) {
        employeeIds.push(Number(byId('rotation-slot-' + slot).value));
    }
    try {
        await api('team/year-planning/slots', {
            method: 'POST', body: { team_id: activeTeamId, employee_ids: employeeIds }
        });
        savedSlots = employeeIds.map((id, index) => ({
            slot_no: index + 1,
            employee_user_id: id,
            display_name: teamMembers.find((member) => Number(member.id) === id)?.display_name ?? ''
        }));
        invalidatePreview(false);
        updateModelView();
        message('rotation-slot-message', 'Rotationsplätze wurden gespeichert.');
    } catch (error) {
        message('rotation-slot-message', error.message, true);
    }
}

/** Fügt eine Kennzahlkarte zur Zusammenfassung hinzu. */
function appendStat(summary, label, value) {
    const card = document.createElement('div');
    card.className = 'year-plan-stat';
    const title = document.createElement('span');
    title.textContent = label;
    const strong = document.createElement('strong');
    strong.textContent = value;
    card.append(title, strong);
    summary.append(card);
}

/** Rendert die Jahresvorschau samt Abwesenheitsübersicht und Mitarbeiterbericht. */
function renderPreview(result) {
    const model = result.model ?? selectedModel();
    const summary = byId('year-plan-summary');
    summary.hidden = false;
    summary.replaceChildren();
    const items = [
        ['Planungsmodell', MODELS[model].label],
        ['Kalenderjahr', String(result.year)],
        [model === 'pool' ? 'Offene Dienste' : 'Geplante Schichten', String(result.shift_count)],
        ['Planungskonflikte', String(result.conflicts.length)]
    ];
    if (model === 'rotation') {
        items.push(['Ruhezeitvariante', result.rest_rule_description]);
        items.push(['Optimierter Start', 'Matrixwoche ' + result.selected_start_week]);
        items.push(['Schichten abweichend von der Rotationsmatrix', String(result.replacement_count)]);
    } else if (model === 'block') {
        items.push(['Ruhezeitregel', result.rest_rule_description]);
        items.push(['ND-Anrechnung', Number(result.night_credit_percent).toLocaleString('de-DE') + ' %']);
        items.push(['Optimierung', 'Vertragsanteilige Belastungsverteilung']);
    } else {
        items.push(['Mitarbeiter im Pool', String(result.employee_report.length)]);
    }
    items.push(
        ['Gesamtkapazität Team', hours(result.capacity_summary.contract_capacity_hours)],
        ['Dienstbedarf (reale Stunden)', hours(result.capacity_summary.required_service_hours)],
        ['Stundenpuffer', hours(result.capacity_summary.reserve_hours)],
        ['Bereits vorhandene Dienste', String(result.existing_shift_count)]
    );
    if (model !== 'pool') items.push(['Vorläufige Konflikte', String(result.provisional_warnings.length)]);
    items.forEach(([label, value]) => appendStat(summary, label, value));

    const alternativesHost = byId('year-plan-alternatives');
    alternativesHost.replaceChildren();
    if (model !== 'pool' && result.alternatives.length) {
        const alternativesHeading = document.createElement('h3');
        const alternativesNote = document.createElement('p');
        alternativesNote.className = 'muted';
        const alternativesList = document.createElement('ul');
        if (model === 'rotation') {
            alternativesHeading.textContent = 'Vergleich der sechs Matrix-Startphasen';
            alternativesNote.textContent = 'Ein niedrigerer Bewertungswert steht für die günstigere Gesamtverteilung. Die ausgewählte Variante ist hervorgehoben.';
            result.alternatives.forEach((alternative) => {
                const item = document.createElement('li');
                item.textContent = 'Startwoche ' + alternative.start_week + ' · Bewertungswert '
                    + Number(alternative.score).toLocaleString('de-DE', { maximumFractionDigits: 2 })
                    + ' · Konflikte: ' + alternative.conflicts
                    + (alternative.start_week === result.selected_start_week ? ' · ausgewählt' : '');
                if (alternative.start_week === result.selected_start_week) item.className = 'selected-alternative';
                alternativesList.append(item);
            });
        } else {
            alternativesHeading.textContent = 'Suchbewertung';
            alternativesNote.textContent = 'Der Bewertungswert fasst Belastungsverteilung, Wochenenden und Schichtfamilien zusammen. Wenn keine regelkonforme Fortsetzung möglich ist, erstellt die Suche eine bestmögliche Notbesetzung; die betroffenen Tage werden unten ausdrücklich als Konflikte markiert.';
            result.alternatives.forEach((alternative) => {
                const item = document.createElement('li');
                item.textContent = 'Bewertungswert '
                    + Number(alternative.score).toLocaleString('de-DE', { maximumFractionDigits: 2 })
                    + ' · Konflikte: ' + alternative.conflicts;
                alternativesList.append(item);
            });
        }
        alternativesHost.append(alternativesHeading, alternativesNote, alternativesList);
    }

    const absenceHost = byId('absence-year-overview');
    absenceHost.replaceChildren();
    if (!result.multiple_absences.length) {
        const p = document.createElement('p');
        p.className = 'muted';
        p.textContent = 'Keine Tage mit mehreren gleichzeitig abwesenden Mitarbeitern gefunden.';
        absenceHost.append(p);
    } else {
        const list = document.createElement('ul');
        list.className = 'year-plan-warning-list';
        result.multiple_absences.forEach((entry) => {
            const item = document.createElement('li');
            item.textContent = new Date(entry.date + 'T12:00:00').toLocaleDateString('de-DE')
                + ': ' + entry.absent_count + ' Mitarbeiter gleichzeitig abwesend (' + entry.employee_names.join(', ') + ')';
            list.append(item);
        });
        absenceHost.append(list);
    }
    if (result.multiple_vacations?.length) {
        const heading = document.createElement('h3');
        heading.textContent = 'Urlaubsüberschneidungen – maximal eine Person gleichzeitig';
        const list = document.createElement('ul');
        list.className = 'year-plan-warning-list';
        result.multiple_vacations.forEach((entry) => {
            const item = document.createElement('li');
            item.textContent = new Date(entry.date + 'T12:00:00').toLocaleDateString('de-DE')
                + ': ' + entry.vacationer_count + ' Personen gleichzeitig im Urlaub (' + entry.employee_names.join(', ') + ')';
            list.append(item);
        });
        absenceHost.append(heading, list);
    }
    if (result.provisional_absence_dates.length) {
        const heading = document.createElement('h3');
        heading.textContent = 'Vorläufige Abwesenheiten als mögliche Einschränkung';
        const list = document.createElement('ul');
        list.className = 'year-plan-warning-list';
        result.provisional_absence_dates.forEach((entry) => {
            const item = document.createElement('li');
            item.textContent = new Date(entry.date + 'T12:00:00').toLocaleDateString('de-DE')
                + ': ' + entry.absent_count + ' vorläufig abwesende Mitarbeiter (' + entry.employee_names.join(', ') + ')';
            list.append(item);
        });
        absenceHost.append(heading, list);
    }

    const conflictHost = byId('year-plan-conflicts');
    conflictHost.replaceChildren();
    if (result.conflicts.length) {
        const heading = document.createElement('h3');
        heading.textContent = 'Planungskonflikte';
        const list = document.createElement('ul');
        list.className = 'year-plan-warning-list';
        result.conflicts.forEach((entry) => {
            const item = document.createElement('li');
            item.textContent = entry.date + ' · ' + entry.code + ' · ' + entry.message
                + (entry.suggested_substitute ? ' Möglicher Ersatz: ' + entry.suggested_substitute : '');
            list.append(item);
        });
        conflictHost.append(heading, list);
    } else {
        const p = document.createElement('p');
        p.className = 'covered';
        p.textContent = model === 'pool'
            ? 'Keine Besetzungs- oder Kapazitätskonflikte: Alle offenen Dienste können von den aktiven Mitarbeitern abgedeckt werden.'
            : 'Alle vorgesehenen Schichten sind besetzt.';
        conflictHost.append(p);
    }

    if (!result.capacity_summary.sufficient) {
        const warning = document.createElement('p');
        warning.className = 'error';
        warning.textContent = 'Die vertragliche Gesamtstundenkapazität reicht nicht aus, um alle geplanten Dienststunden abzudecken.';
        conflictHost.append(warning);
    }

    if (result.provisional_warnings.length) {
        const heading = document.createElement('h3');
        heading.textContent = 'Vorläufige Abwesenheiten – bitte prüfen';
        const list = document.createElement('ul');
        list.className = 'year-plan-warning-list';
        result.provisional_warnings.forEach((entry) => {
            const item = document.createElement('li');
            item.textContent = entry.date + ' · ' + entry.code + ' · ' + entry.employee_name + ' – ' + entry.message;
            list.append(item);
        });
        conflictHost.append(heading, list);
    }

    renderReportTable(result, model);
    if (model === 'rotation') renderComparison();
    else byId('year-plan-comparison').replaceChildren();
    updateCommitState(result);
}

/** Zeichnet die Mitarbeitertabelle; im Poolmodell mit anderen Kennzahlen als bei festen Zuordnungen. */
function renderReportTable(result, model) {
    const reportHost = byId('year-plan-report');
    reportHost.replaceChildren();
    const table = document.createElement('table');
    const head = document.createElement('thead');
    const header = document.createElement('tr');
    const columns = model === 'pool'
        ? ['Mitarbeiter', 'Wochenstunden ab Januar', 'Sollstunden Jahr', 'Dienste Soll (Vertragsanteil)', 'Abwesenheitstage', 'Dienste Soll (nach Abwesenheit)', 'Vertragsdaten']
        : ['Mitarbeiter', 'Wochenstunden ab Januar', 'Sollstunden Jahr', 'Angerechnet', 'Abweichung Stunden', 'Belastungstage Ist', 'Belastungstage Soll', 'Abweichung Belastung', 'Nachtdiensttage', 'Wochenblöcke', 'Max. Folgetage', 'Freie Wochenenden', 'Min. Ruhe nach ND', 'Wochenend-Ausnahmen', 'Vertragsdaten'];
    columns.forEach((value) => {
        const th = document.createElement('th'); th.textContent = value; header.append(th);
    });
    head.append(header);
    const body = document.createElement('tbody');
    const decimal = (value) => Number(value).toLocaleString('de-DE', { maximumFractionDigits: 1 });
    result.employee_report.forEach((entry) => {
        const row = document.createElement('tr');
        const values = model === 'pool'
            ? [entry.employee_name, hours(entry.weekly_hours), hours(entry.target_hours),
                decimal(entry.target_workload_units), String(entry.absence_days), decimal(entry.fair_share_duties),
                entry.contract_missing ? 'Fehlen' : 'Vorhanden']
            : [entry.employee_name, hours(entry.weekly_hours), hours(entry.target_hours),
                hours(entry.credited_hours), hours(entry.difference_hours),
                String(entry.assignments), decimal(entry.target_workload_units),
                decimal(entry.workload_difference),
                String(entry.night_assignments), String(entry.duty_blocks),
                String(entry.max_consecutive_days), String(entry.free_weekends),
                entry.min_rest_after_night_hours === null ? '–' : hours(entry.min_rest_after_night_hours),
                entry.weekend_exceptions.length
                    ? entry.weekend_exceptions.map((exception) => exception.period + ': ' + exception.free_weekends + ' frei (' + exception.note + ')').join('; ')
                    : 'Keine',
                entry.contract_missing ? 'Fehlen' : 'Vorhanden'];
        values.forEach((value) => {
            const td = document.createElement('td'); td.textContent = value; row.append(td);
        });
        body.append(row);
    });
    table.append(head, body);
    reportHost.append(table);
}

/**
 * Legt fest, ob die Übernahme möglich ist, und erklärt der Teamleitung andernfalls den Grund.
 * Konflikte werden angezeigt, blockieren die Übernahme aber nicht.
 */
function updateCommitState(result) {
    const model = result.model ?? selectedModel();
    const reasons = [];
    const notes = [];
    if (teamScheduleModel !== targetTeamModel(model)) {
        if (teamShiftCount > 0) {
            reasons.push('Das Team ist auf „' + (TEAM_MODEL_LABELS[teamScheduleModel] ?? teamScheduleModel)
                + '“ festgelegt und enthält bereits ' + teamShiftCount + ' Dienste; ein Modellwechsel ist gesperrt. Die Berechnung bleibt als Vorschau nutzbar.');
        } else {
            notes.push('Mit der Übernahme wird das Dienstplanmodell des Teams auf „' + (targetTeamModel(model) === 'pool' ? 'Pool' : 'Rotation/Block') + '“ gesetzt.');
        }
    }
    if (result.existing_shift_count > 0) {
        reasons.push('Im Zieljahr sind bereits ' + result.existing_shift_count + ' Dienste gespeichert; es wird nichts überschrieben.');
    }
    if (model !== 'pool') {
        if (!result.capacity_summary.sufficient) reasons.push('Die vertragliche Gesamtkapazität reicht nicht aus.');
        if (result.employee_report.some((entry) => entry.contract_missing)) {
            reasons.push('Für alle beteiligten Schichtkräfte müssen Wochenstunden ab Januar hinterlegt sein.');
        }
    }
    byId('commit-year-plan').disabled = reasons.length > 0;
    byId('commit-hint').textContent = reasons.concat(notes).join(' ');
}

/** Stellt die berechneten Modelle nebeneinander: Konflikte, Kapazität und Übernahmefähigkeit. */
function renderModelComparison(errors = {}) {
    const host = byId('model-comparison');
    host.replaceChildren();
    const rows = Object.keys(MODELS).map((model) => ({
        model,
        result: previewResults[resultKey(model, 'current')] ?? null,
        error: errors[model] ?? null
    })).filter((row) => row.result || row.error);
    if (rows.length < 2) return;
    const heading = document.createElement('h3');
    heading.textContent = 'Modellvergleich';
    const table = document.createElement('table');
    const head = document.createElement('thead');
    const header = document.createElement('tr');
    ['Modell', 'Dienste', 'Planungskonflikte', 'Vorläufige Warnungen', 'Urlaubsüberschneidungen (Tage)', 'Kapazität', 'Übernahme möglich'].forEach((value) => {
        const th = document.createElement('th'); th.textContent = value; header.append(th);
    });
    head.append(header);
    const body = document.createElement('tbody');
    rows.forEach(({ model, result, error }) => {
        const row = document.createElement('tr');
        let values;
        if (error) {
            values = [MODELS[model].label, 'nicht berechenbar: ' + error, '', '', '', '', ''];
        } else {
            const compatible = modelSwitchAllowed(model) && result.existing_shift_count === 0;
            values = [MODELS[model].label, String(result.shift_count), String(result.conflicts.length),
                String(result.provisional_warnings.length), String(result.multiple_vacations.length),
                result.capacity_summary.sufficient ? 'ausreichend' : 'nicht ausreichend',
                compatible ? 'Ja' : 'Nein'];
        }
        values.forEach((value, index) => {
            const td = document.createElement('td');
            td.textContent = value;
            if (error && index === 1) td.colSpan = 6;
            if (error && index > 1) return;
            row.append(td);
        });
        body.append(row);
    });
    table.append(head, body);
    const wrap = document.createElement('div');
    wrap.className = 'table-wrap';
    wrap.append(table);
    host.append(heading, wrap);
}

/** Gemeinsame Parameter aller Berechnungen. */
function commonParameters() {
    return {
        team_id: activeTeamId,
        year: Number(byId('year-value').value),
        include_provisional: byId('include-provisional').checked,
        employee_ids: participantIds()
    };
}

/** Berechnet ein Modell (bei der Rotation beide Ruhezeitvarianten) und speichert die Vorschauen. */
async function computeModel(model, variants, progress) {
    Object.keys(previewResults).filter((key) => key.startsWith(model + ':')).forEach((key) => delete previewResults[key]);
    for (const [index, variant] of variants.entries()) {
        progress(variants.length > 1
            ? 'Berechne ' + MODELS[model].short + ' – Variante ' + (index + 1) + ' von ' + variants.length + ' …'
            : 'Berechne ' + MODELS[model].short + ' …');
        // Die PHP-Berechnungen laufen nacheinander, um das einfache Hosting nicht parallel zu belasten.
        const data = await api('team/year-planning/preview', {
            method: 'POST',
            body: { ...commonParameters(), rest_variant: variant, model }
        });
        previewResults[resultKey(model, variant)] = data.preview;
    }
}

/** Berechnet das gewählte Modell; die Vorschau bleibt schreibfrei. */
async function calculate() {
    const model = selectedModel();
    try {
        byId('commit-year-plan').disabled = true;
        selectedRestVariant = 'current';
        byId('year-plan-variant').value = 'current';
        await computeModel(model, model === 'rotation' ? ['current', 'hours_24_48'] : ['current'],
            (text) => message('year-plan-message', text));
        showStoredResult();
        renderModelComparison();
        message('year-plan-message', MODELS[model].short + ' berechnet. Es wurden noch keine Dienste gespeichert.');
    } catch (error) {
        Object.keys(previewResults).filter((key) => key.startsWith(model + ':')).forEach((key) => delete previewResults[key]);
        showStoredResult();
        message('year-plan-message', error.message, true);
    }
}

/** Berechnet alle Modelle nacheinander und stellt Konflikte und Kapazität gegenüber. */
async function calculateAll() {
    const errors = {};
    byId('commit-year-plan').disabled = true;
    selectedRestVariant = 'current';
    byId('year-plan-variant').value = 'current';
    for (const model of Object.keys(MODELS)) {
        const problems = modelProblems(model);
        if (problems.length) {
            errors[model] = problems.join('; ');
            continue;
        }
        try {
            await computeModel(model, ['current'], (text) => message('year-plan-message', text));
        } catch (error) {
            errors[model] = error.message;
        }
    }
    showStoredResult();
    renderModelComparison(errors);
    message('year-plan-message', 'Alle Modelle wurden geprüft. Es wurden noch keine Dienste gespeichert.');
}

/** Stellt die Kennzahlen beider Ruhezeitvarianten der Rotation gegenüber. */
function renderComparison() {
    const host = byId('year-plan-comparison');
    host.replaceChildren();
    const first = previewResults[resultKey('rotation', 'current')];
    const second = previewResults[resultKey('rotation', 'hours_24_48')];
    if (!first || !second) return;
    const results = [
        ['Bisherige Vorgaben', first],
        ['24/48-Stunden-Regel', second]
    ];
    const table = document.createElement('table');
    const head = document.createElement('thead');
    const header = document.createElement('tr');
    ['Kennzahl', 'Bisherige Vorgaben', '24/48-Stunden-Regel'].forEach((value) => {
        const th = document.createElement('th'); th.textContent = value; header.append(th);
    });
    head.append(header);
    const body = document.createElement('tbody');
    const sum = (result, key) => result.employee_report.reduce((total, entry) => total + Number(entry[key] ?? 0), 0);
    const max = (result, key) => Math.max(...result.employee_report.map((entry) => Number(entry[key] ?? 0)));
    const min = (result, key) => Math.min(...result.employee_report.map((entry) => Number(entry[key] ?? 0)));
    const rows = [
        ['Geplante Dienste', (r) => r.shift_count],
        ['Planungskonflikte', (r) => r.conflicts.length],
        ['Nachtdienste gesamt', (r) => sum(r, 'night_assignments')],
        ['Spanne Dienste je Person', (r) => max(r, 'assignments') - min(r, 'assignments')],
        ['Spanne Nachtdienste je Person', (r) => max(r, 'night_assignments') - min(r, 'night_assignments')],
        ['Vollständig freie Wochenenden (Summe)', (r) => sum(r, 'free_weekends')],
        ['Maximale Folgetage', (r) => max(r, 'max_consecutive_days')],
        ['Urlaubsüberschneidungen (Tage)', (r) => r.multiple_vacations.length]
    ];
    rows.forEach(([label, getter]) => {
        const row = document.createElement('tr');
        [label, String(getter(results[0][1])), String(getter(results[1][1]))].forEach((value) => {
            const td = document.createElement('td'); td.textContent = value; row.append(td);
        });
        body.append(row);
    });
    table.append(head, body);
    host.append(table);
}

/** Übernimmt die zuletzt berechnete Vorschau nach ausdrücklicher Entscheidung der Teamleitung. */
async function commitPlan() {
    const previewResult = currentResult();
    if (!previewResult) return;
    const model = previewResult.model ?? selectedModel();
    const warningParts = [];
    if (previewResult.conflicts.length > 0) {
        warningParts.push(previewResult.conflicts.length + ' Planungskonflikt(e)');
    }
    if (previewResult.provisional_warnings.length > 0) {
        warningParts.push(previewResult.provisional_warnings.length + ' Dienst(e) in vorläufigen Abwesenheiten');
    }
    const warning = warningParts.length > 0
        ? '\n\nAchtung: ' + warningParts.join(' und ')
            + '. Diese werden nicht automatisch gelöst. Bitte vor der Übernahme prüfen; die Teamleitung übernimmt die Verantwortung für die anschließende Korrektur.'
        : '';
    const what = model === 'pool'
        ? 'Die offenen Dienste des Jahres jetzt verbindlich im Dienstplan anlegen?'
        : 'Den berechneten Jahresplan (' + MODELS[model].short + ') jetzt verbindlich in den Dienstplan übernehmen?';
    const switchNote = teamScheduleModel !== targetTeamModel(model)
        ? '\n\nDas Dienstplanmodell des Teams wird dabei auf „' + (model === 'pool' ? 'Pool' : 'Rotation/Block') + '“ gesetzt.'
        : '';
    if (!window.confirm(what + switchNote + warning + '\n\nBestehende Dienste werden nicht überschrieben.')) return;
    try {
        const data = await api('team/year-planning/commit', {
            method: 'POST',
            body: {
                team_id: activeTeamId,
                year: previewResult.year,
                preview_hash: previewResult.preview_hash,
                include_provisional: byId('include-provisional').checked,
                employee_ids: participantIds(),
                rest_variant: model === 'pool' ? 'current' : selectedRestVariant,
                model
            }
        });
        teamScheduleModel = targetTeamModel(model);
        teamShiftCount += Number(data.created);
        message('commit-result', data.created + (model === 'pool' ? ' offene Dienste' : ' Dienste')
            + ' für ' + data.year + ' wurden übernommen (' + MODELS[model].short + ').');
        byId('commit-year-plan').disabled = true;
    } catch (error) {
        message('commit-result', error.message, true);
    }
}

/** Prüft vorhandene Dienste auf Abwesenheits- und Ruhezeitkonflikte und zeigt Ersatzvorschläge. */
async function checkOperationalConflicts() {
    const host = byId('operational-conflict-list');
    host.replaceChildren();
    try {
        message('operational-conflict-message', 'Bestehende Dienste werden geprüft …');
        const year = Number(byId('year-value').value);
        const data = await api('team/year-planning/operational-conflicts?team_id='
            + encodeURIComponent(activeTeamId) + '&year=' + encodeURIComponent(year)
            + '&rest_variant=' + encodeURIComponent(selectedModel() === 'pool' ? 'current' : selectedRestVariant)
            + '&model=' + encodeURIComponent(selectedModel()));
        const result = data.result;
        if (!result.checked_shifts) {
            message('operational-conflict-message', 'Für ' + year + ' sind noch keine gespeicherten Dienste vorhanden.');
            return;
        }
        if (!result.conflicts.length && !result.provisional_warnings.length) {
            message('operational-conflict-message', result.checked_shifts + ' Dienste geprüft. Keine Konflikte gefunden.');
            return;
        }
        message('operational-conflict-message', result.checked_shifts + ' Dienste geprüft; '
            + result.conflicts.length + ' Konflikte und ' + result.provisional_warnings.length + ' vorläufige Warnungen gefunden.');

        if (result.conflicts.length) {
            const heading = document.createElement('h3');
            heading.textContent = 'Konflikte mit Handlungsbedarf';
            const list = document.createElement('ul');
            list.className = 'year-plan-warning-list';
            result.conflicts.forEach((entry) => {
                const item = document.createElement('li');
                const reasons = entry.reasons.join(' ');
                const substitute = entry.suggested_substitute
                    ? ' Ersatzvorschlag: ' + entry.suggested_substitute.name
                        + ' (' + entry.suggested_substitute.existing_assignments + ' vorhandene Dienste im Prüfzeitraum).'
                    : ' Kein konfliktfreier Ersatz im Team gefunden.';
                item.textContent = entry.date + ' · ' + entry.code + ' · ' + entry.employee_name
                    + ' – ' + reasons + substitute;
                list.append(item);
            });
            host.append(heading, list);
        }
        if (result.provisional_warnings.length) {
            const heading = document.createElement('h3');
            heading.textContent = 'Vorläufige Abwesenheiten';
            const list = document.createElement('ul');
            result.provisional_warnings.forEach((entry) => {
                const item = document.createElement('li');
                item.textContent = entry.date + ' · ' + entry.code + ' · ' + entry.employee_name
                    + ' – ' + entry.message;
                list.append(item);
            });
            host.append(heading, list);
        }
    } catch (error) {
        message('operational-conflict-message', error.message, true);
    }
}


/** Verwirft alle Vorschauen, sobald sich eine ihrer Eingaben ändert. */
function invalidatePreview(notify = true) {
    previewResults = {};
    selectedRestVariant = 'current';
    byId('year-plan-variant').value = 'current';
    byId('year-plan-variant-choice').hidden = true;
    byId('commit-year-plan').disabled = true;
    byId('commit-hint').textContent = '';
    byId('model-comparison').replaceChildren();
    clearDetails();
    byId('absence-year-overview').replaceChildren();
    if (notify) {
        updateModelView();
        if (!modelProblems(selectedModel()).length) {
            message('year-plan-message', 'Planungsgrundlagen geändert. Bitte den Jahresplan erneut berechnen.');
        }
    }
}

byId('year-team').addEventListener('change', () => loadTeamConfiguration().catch((error) => message('year-plan-message', error.message, true)));
byId('plan-model').addEventListener('change', () => {
    selectedRestVariant = 'current';
    byId('year-plan-variant').value = 'current';
    updateModelView();
});
byId('save-rotation-slots').addEventListener('click', saveSlots);
byId('calculate-year-plan').addEventListener('click', calculate);
byId('calculate-all-models').addEventListener('click', () => calculateAll().catch((error) => message('year-plan-message', error.message, true)));
byId('commit-year-plan').addEventListener('click', commitPlan);
byId('check-operational-conflicts').addEventListener('click', checkOperationalConflicts);
byId('year-value').addEventListener('change', () => invalidatePreview(true));
byId('include-provisional').addEventListener('change', () => invalidatePreview(true));
byId('year-plan-variant').addEventListener('change', () => {
    selectedRestVariant = byId('year-plan-variant').value;
    const selected = currentResult();
    if (selected) renderPreview(selected);
});
initialize();
