/**
 * Eigenständige Oberfläche für die Jahresplanung.
 * Alle Berechnungen laufen über die geschützte PHP-API; die Vorschau bleibt schreibfrei.
 */
let csrfToken = '';
let currentUser = null;
let activeTeamId = null;
let previewResults = {};
let selectedRestVariant = 'current';
let teamMembers = [];
let savedSlots = [];

const byId = (id) => document.getElementById(id);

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
        const leadTeams = teams.filter((team) => {
            if (team.schedule_model !== 'rotation') return false;
            const roles = Array.isArray(team.roles) ? team.roles : [];
            return roles.includes('team_lead') || team.role === 'team_lead' || team.is_team_lead === true;
        });
        const available = leadTeams;
        if (!available.length) throw new Error('Für dieses Konto ist kein Team mit Teamleitungsrechten hinterlegt.');
        byId('year-team').replaceChildren(...available.map((team) => {
            const option = document.createElement('option');
            option.value = String(team.id);
            option.textContent = team.name;
            return option;
        }));
        const requestedTeamId = new URLSearchParams(window.location.search).get('team_id');
        const preferredTeam = available.find((team) => String(team.id) === requestedTeamId);
        const initialTeam = preferredTeam ?? available[0];
        byId('year-team').value = String(initialTeam.id);
        activeTeamId = Number(initialTeam.id);
        await loadTeamConfiguration();
    } catch (error) {
        message('year-plan-message', error.message, true);
    }
}

/** Lädt aktive Mitarbeiter und bestehende Rotationsplatzzuordnungen. */
async function loadTeamConfiguration() {
    activeTeamId = Number(byId('year-team').value);
    invalidatePreview();
    const data = await api('team/year-planning/members?team_id=' + activeTeamId);
    teamMembers = Array.isArray(data.members) ? data.members : [];
    savedSlots = [];
    const slotPanel = byId('rotation-slot-fields')?.closest('.panel');
    if (slotPanel) slotPanel.hidden = true;
    renderTeamRoster();
    const leadIncluded = teamMembers.some((member) => Number(member.is_team_lead) === 1);
    const countOk = teamMembers.length === 6;
    byId('calculate-year-plan').disabled = !countOk || !leadIncluded;
    if (!countOk || !leadIncluded) {
        const details = [];
        if (!countOk) details.push(teamMembers.length + ' statt 6 aktive Teammitglieder');
        if (!leadIncluded) details.push('Teamleitung fehlt in der aktiven Teammitgliedschaft');
        message('year-plan-message', 'Planung noch nicht möglich: ' + details.join('; ') + '. Bitte Teammitgliedschaft und Aktivstatus in der Verwaltung prüfen.', true);
    } else {
        message('year-plan-message', 'Sechs aktive Schichtkräfte geladen – einschließlich Teamleitung als reguläres Rotationsmitglied.');
    }
}

/**
 * Zeigt transparent, welche aktiven Teammitglieder der Generator tatsächlich verwendet.
 * Die Teamleitung wird anhand ihrer teambezogenen Rolle gekennzeichnet, aber nicht
 * gesondert behandelt: Sie ist eine reguläre Schichtkraft im Sechserteam.
 */
function renderTeamRoster() {
    const host = byId('year-plan-team-members');
    if (!host) return;
    host.replaceChildren();
    teamMembers.forEach((member) => {
        const item = document.createElement('li');
        const name = document.createElement('span');
        name.textContent = member.display_name;
        item.append(name);
        if (Number(member.is_team_lead) === 1) {
            const role = document.createElement('strong');
            role.className = 'year-plan-team-lead-label';
            role.textContent = 'Teamleitung · Schichtkraft';
            item.append(role);
        }
        host.append(item);
    });
    const count = document.createElement('li');
    count.className = 'year-plan-team-count';
    count.textContent = teamMembers.length + ' von 6 aktiven Schichtkräften';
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
        select.addEventListener('change', invalidatePreview);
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
        invalidatePreview();
        message('rotation-slot-message', 'Rotationsplätze wurden gespeichert.');
        byId('commit-year-plan').disabled = true;
    } catch (error) {
        message('rotation-slot-message', error.message, true);
    }
}

/** Rendert die Jahresvorschau samt Abwesenheitsübersicht und Mitarbeiterbericht. */
function renderPreview(result) {
    const summary = byId('year-plan-summary');
    summary.hidden = false;
    summary.replaceChildren();
    const items = [
        ['Ruhezeitregel', result.rest_rule_description],
        ['Kalenderjahr', String(result.year)],
        ['Dienstpositionen gesamt', String(result.shift_count)],
        ['Davon offen', String(result.open_shift_count ?? 0)],
        ['Planungskonflikte', String(result.conflicts.length)],
        ['ND-Anrechnung', Number(result.night_credit_percent).toLocaleString('de-DE') + ' %'],
        ['Planungsmodell', 'Tagesgenaue 2-/4-Tage-Blöcke'],
        ['Optimierung', 'Vertragsanteilige Belastungsverteilung'],
        ['Gesamtkapazität Team', hours(result.capacity_summary.contract_capacity_hours)],
        ['Dienstbedarf (reale Stunden)', hours(result.capacity_summary.required_service_hours)],
        ['Stundenpuffer', hours(result.capacity_summary.reserve_hours)],
        ['Bereits vorhandene Dienste', String(result.existing_shift_count)],
        ['Vorläufige Konflikte', String(result.provisional_warnings.length)]
    ];
    items.forEach(([label, value]) => {
        const card = document.createElement('div');
        card.className = 'year-plan-stat';
        const title = document.createElement('span');
        title.textContent = label;
        const strong = document.createElement('strong');
        strong.textContent = value;
        card.append(title, strong);
        summary.append(card);
    });

    const alternativesHost = byId('year-plan-alternatives');
    alternativesHost.replaceChildren();
    const alternativesHeading = document.createElement('h3');
    alternativesHeading.textContent = 'Suchbewertung';
    const alternativesNote = document.createElement('p');
    alternativesNote.className = 'muted';
    alternativesNote.textContent = 'Der Bewertungswert fasst Belastungsverteilung, Wochenenden und Schichtfamilien zusammen. Wenn keine regelkonforme Besetzung möglich ist, bleiben einzelne Dienste offen und werden unten als Kollisionen angezeigt. Die Teamleitung klärt diese anschließend.';
    const alternativesList = document.createElement('ul');
    result.alternatives.forEach((alternative) => {
        const item = document.createElement('li');
        item.textContent = 'Bewertungswert '
            + Number(alternative.score).toLocaleString('de-DE', { maximumFractionDigits: 2 })
            + ' · Konflikte: ' + alternative.conflicts;
        alternativesList.append(item);
    });
    alternativesHost.append(alternativesHeading, alternativesNote, alternativesList);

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
        p.textContent = 'Alle vorgesehenen Schichten sind besetzt.';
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

    const reportHost = byId('year-plan-report');
    reportHost.replaceChildren();
    const table = document.createElement('table');
    const head = document.createElement('thead');
    const header = document.createElement('tr');
    ['Mitarbeiter', 'Wochenstunden ab Januar', 'Sollstunden Jahr', 'Angerechnet', 'Abweichung Stunden', 'Belastungstage Ist', 'Belastungstage Soll', 'Abweichung Belastung', 'Nachtdiensttage', 'Wochenblöcke', 'Max. Folgetage', 'Freie Wochenenden', 'Min. Ruhe nach ND', 'Wochenend-Ausnahmen', 'Vertragsdaten'].forEach((value) => {
        const th = document.createElement('th'); th.textContent = value; header.append(th);
    });
    head.append(header);
    const body = document.createElement('tbody');
    result.employee_report.forEach((entry) => {
        const row = document.createElement('tr');
        [entry.employee_name, hours(entry.weekly_hours), hours(entry.target_hours),
            hours(entry.credited_hours), hours(entry.difference_hours),
            String(entry.assignments), Number(entry.target_workload_units).toLocaleString('de-DE', { maximumFractionDigits: 1 }),
            Number(entry.workload_difference).toLocaleString('de-DE', { maximumFractionDigits: 1 }),
            String(entry.night_assignments), String(entry.duty_blocks),
            String(entry.max_consecutive_days), String(entry.free_weekends),
            entry.min_rest_after_night_hours === null ? '–' : hours(entry.min_rest_after_night_hours),
            entry.weekend_exceptions.length
                ? entry.weekend_exceptions.map((exception) => exception.period + ': ' + exception.free_weekends + ' frei (' + exception.note + ')').join('; ')
                : 'Keine',
            entry.contract_missing ? 'Fehlen' : 'Vorhanden'].forEach((value) => {
            const td = document.createElement('td'); td.textContent = value; row.append(td);
        });
        body.append(row);
    });
    table.append(head, body);
    reportHost.append(table);
    // Konflikte werden angezeigt, blockieren die Übernahme aber nicht:
    // Die Teamleitung entscheidet nach Sichtung der Warnungen.
    byId('commit-year-plan').disabled = result.existing_shift_count > 0
        || !result.capacity_summary.sufficient
        || result.employee_report.some((entry) => entry.contract_missing);
}

/** Berechnet beide Ruhezeitvarianten nacheinander; beide Vorschauen bleiben schreibfrei. */
async function calculate() {
    try {
        previewResults = {};
        byId('commit-year-plan').disabled = true;
        byId('year-plan-comparison').replaceChildren();
        const common = {
            team_id: activeTeamId,
            year: Number(byId('year-value').value),
            include_provisional: byId('include-provisional').checked
        };
        message('year-plan-message', 'Berechne den tagesgenauen 2-/4-Tage-Blockplan …');
        const data = await api('team/year-planning/preview', {
            method: 'POST',
            body: { ...common, rest_variant: 'current' }
        });
        previewResults.current = data.preview;
        selectedRestVariant = 'current';
        renderPreview(previewResults.current);
        message('year-plan-message', 'Blockplan berechnet. Es wurden noch keine Dienste gespeichert.');
    } catch (error) {
        previewResults = {};
        byId('commit-year-plan').disabled = true;
        message('year-plan-message', error.message, true);
    }
}

/** Stellt die Kennzahlen beider Varianten gegenüber. */
function renderComparison() {
    const host = byId('year-plan-comparison');
    host.replaceChildren();
    const results = [
        ['Bisherige Vorgaben', previewResults.current],
        ['24/48-Stunden-Regel', previewResults.hours_24_48]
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
    const previewResult = previewResults[selectedRestVariant];
    if (!previewResult) return;
    const warningParts = [];
    if (previewResult.conflicts.length > 0) {
        warningParts.push(previewResult.conflicts.length + ' Planungskonflikt(e)');
    }
    if (previewResult.provisional_warnings.length > 0) {
        warningParts.push(previewResult.provisional_warnings.length + ' Dienst(e) in vorläufigen Abwesenheiten');
    }
    const warning = warningParts.length > 0
        ? '\n\nAchtung: ' + warningParts.join(' und ')
            + '. Bitte vor der Übernahme prüfen.'
        : '';
    if (!window.confirm('Den berechneten Jahresplan jetzt verbindlich in den Dienstplan übernehmen?'
        + warning
        + '\n\nBestehende Dienste werden nicht überschrieben.')) return;
    try {
        const data = await api('team/year-planning/commit', {
            method: 'POST',
            body: {
                team_id: activeTeamId,
                year: previewResult.year,
                preview_hash: previewResult.preview_hash,
                include_provisional: byId('include-provisional').checked,
                rest_variant: selectedRestVariant
            }
        });
        message('commit-result', data.created + ' Dienstpositionen für ' + data.year
            + ' wurden übernommen (2-/4-Tage-Blockmodell).'
            + (Number(data.open || 0) > 0 ? ' Davon bleiben ' + data.open + ' zunächst offen und müssen durch die Teamleitung besetzt werden.' : ' Alle Dienste sind besetzt.'));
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
            + '&rest_variant=' + encodeURIComponent(selectedRestVariant));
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

/** Verwirft die bisherige Vorschau, sobald sich eine ihrer Eingaben ändert. */
function invalidatePreview() {
    previewResults = {};
    selectedRestVariant = 'current';
    byId('year-plan-variant').value = 'current';
    byId('commit-year-plan').disabled = true;
    byId('year-plan-summary').hidden = true;
    byId('year-plan-comparison').replaceChildren();
    byId('year-plan-alternatives').replaceChildren();
    byId('year-plan-conflicts').replaceChildren();
    byId('year-plan-report').replaceChildren();
    byId('absence-year-overview').replaceChildren();
    message('year-plan-message', 'Planungsgrundlagen geändert. Bitte den Jahresplan erneut berechnen.');
}

byId('year-team').addEventListener('change', () => loadTeamConfiguration().catch((error) => message('year-plan-message', error.message, true)));
byId('save-rotation-slots').addEventListener('click', saveSlots);
byId('calculate-year-plan').addEventListener('click', calculate);
byId('commit-year-plan').addEventListener('click', commitPlan);
byId('check-operational-conflicts').addEventListener('click', checkOperationalConflicts);
byId('year-value').addEventListener('change', invalidatePreview);
byId('include-provisional').addEventListener('change', invalidatePreview);
byId('year-plan-variant').addEventListener('change', () => {
    selectedRestVariant = byId('year-plan-variant').value;
    const selected = previewResults[selectedRestVariant];
    if (selected) renderPreview(selected);
});
initialize();
