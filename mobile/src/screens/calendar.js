import { Capacitor } from '@capacitor/core';
import { apiRequest } from '../services/api.js';
import { buildIcalContent, buildShiftPdfContent } from '../services/share-formats.js';

const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
const MONTHS = [
  'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
  'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember',
];

/**
 * Rendert den mobilen Kalender mit echten Diensten aus der PHP-API.
 * Die API bleibt die fachliche Quelle; die App filtert nur die Darstellung.
 */
export function renderCalendar(root, { user = null, onLogout = null, onSessionExpired = null } = {}) {
  const teams = Array.isArray(user?.teams) ? user.teams : [];
  const employeeTeams = teams.filter((team) => Array.isArray(team.roles)
    && (team.roles.includes('employee') || team.roles.includes('team_lead')));
  let selectedTeamId = employeeTeams[0]?.id ?? teams[0]?.id ?? null;
  let visibleMonth = new Date();
  visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1);
  let viewMode = 'own';
  let selectedDay = null;
  let shifts = [];
  let requestedShiftIds = new Set();
  let rejectedRequests = [];
  let freeRequestsLoaded = false;
  let requestMessage = '';
  let requestBusyShiftId = null;
  // Tauschauswahl: zuerst eigener Dienst, danach Zieldienst direkt im Teamkalender.
  let swapMode = false;
  let offeredShiftId = null;
  let offeredShiftData = null;
  let swapBusy = false;
  let loading = false;
  let loadError = '';
  let loadSequence = 0;
  let planStatus = null;
  let shareBusy = false;
  let activeTab = 'calendar';
  let transactionData = { freeRequests: [], swaps: [], absences: [], myChanges: [], teamChanges: [] };
  let changeView = 'mine';
  let transactionLoading = false;
  let transactionLoaded = false;
  let transactionError = '';
  let transactionLoadWarning = '';
  let transactionSequence = 0;
  let transactionActionBusy = null;

  /** Rollen werden je Team ausgewertet; ein Teamleiterrecht gilt nicht automatisch teamübergreifend. */
  function isTeamLead() {
    const team = employeeTeams.find((item) => Number(item.id) === Number(selectedTeamId));
    return Array.isArray(team?.roles) && team.roles.includes('team_lead');
  }

  function getVisibleShifts() {
    if (viewMode === 'team') return shifts;
    return shifts.filter((shift) => String(shift.employeeId) === String(user?.id));
  }

  function getShiftEndDate(shift) {
    if (String(shift.end) <= String(shift.start)) {
      const next = new Date(`${shift.date}T12:00:00`);
      next.setDate(next.getDate() + 1);
      return localDateKey(next);
    }
    return shift.date;
  }

  function shiftsForDate(dateKey) {
    const visible = getVisibleShifts();
    return visible.filter((shift) => shift.date === dateKey || getShiftEndDate(shift) === dateKey);
  }

  /** Rendert Vorgänge/Mehr und hält die Navigation in allen Bereichen sichtbar. */
  function renderSecondaryPage(tab) {
    const title = tab === 'transactions' ? 'Vorgänge' : 'Mehr';
    const teamName = employeeTeams.find((team) => Number(team.id) === Number(selectedTeamId))?.name ?? 'Kein Team';
    const nav = `
      <nav class="bottom-nav" aria-label="Hauptnavigation">
        <button class="bottom-nav-item" type="button" data-tab="calendar"><span>▦</span>Kalender</button>
        <button class="bottom-nav-item ${tab === 'transactions' ? 'is-current' : ''}" type="button" data-tab="transactions" ${tab === 'transactions' ? 'aria-current="page"' : ''}><span>▤</span>Vorgänge</button>
        <button class="bottom-nav-item ${tab === 'more' ? 'is-current' : ''}" type="button" data-tab="more" ${tab === 'more' ? 'aria-current="page"' : ''}><span>☰</span>Mehr</button>
      </nav>`;
    let body = '';
    if (tab === 'transactions') {
      if (transactionLoading) {
        body = '<section class="transaction-card"><p class="legend-placeholder">Vorgänge werden geladen …</p></section>';
      } else {
        const freeRows = transactionData.freeRequests.map((item) => `
          <article class="transaction-item">
            <div class="transaction-item-heading"><strong>Frei · ${escapeHtml(item.typeName || item.typeCode || 'Dienst')}</strong>${statusBadge(item.status)}</div>
            <p>${formatDateRange(item.date, item.date)} · ${escapeHtml(item.start)}–${escapeHtml(item.end)} Uhr</p>
            <small>Beantragt: ${formatDateTime(item.requestedAt)}</small>
          </article>`).join('') || '<p class="legend-placeholder">Keine Frei-Anträge vorhanden.</p>';
        const swapRows = transactionData.swaps.map((item) => {
          const outgoing = item.offered || {};
          const target = item.requested || {};
          const actions = item.incoming && item.status === 'offen'
            ? `<div class="transaction-actions"><button class="transaction-button transaction-button--accept" type="button" data-swap-response="${escapeHtml(item.id)}" data-decision="angenommen" ${transactionActionBusy === item.id ? 'disabled' : ''}>Annehmen</button><button class="transaction-button transaction-button--reject" type="button" data-swap-response="${escapeHtml(item.id)}" data-decision="abgelehnt" ${transactionActionBusy === item.id ? 'disabled' : ''}>Ablehnen</button></div>`
            : '';
          return `<article class="transaction-item">
            <div class="transaction-item-heading"><strong>Tausch · ${item.incoming ? 'Eingehend' : 'Ausgehend'}</strong>${statusBadge(item.status)}</div>
            <p>${escapeHtml(item.senderName)}: ${escapeHtml(outgoing.typeCode || 'Dienst')} am ${formatDateRange(outgoing.date, outgoing.date)} (${escapeHtml(outgoing.start || '')}–${escapeHtml(outgoing.end || '')})</p>
            <p>Gegendienst: ${escapeHtml(target.typeCode || 'Dienst')} am ${formatDateRange(target.date, target.date)} (${escapeHtml(target.start || '')}–${escapeHtml(target.end || '')}) · ${escapeHtml(item.recipientName || '')}</p>
            <small>Erstellt: ${formatDateTime(item.createdAt)}</small>${actions}
          </article>`;
        }).join('') || '<p class="legend-placeholder">Keine Tauschangebote vorhanden.</p>';
        const absenceRows = transactionData.absences.map((item) => `
          <article class="transaction-item">
            <div class="transaction-item-heading"><strong>${absenceCategoryLabel(item.absenceCategory)}</strong><span class="transaction-status ${item.absenceStatus === 'fest' ? 'is-approved' : 'is-pending'}">${item.absenceStatus === 'fest' ? 'Fest' : 'Vorläufig'}</span></div>
            <p>${formatDateRange(item.startDate, item.endDate)}</p>
          </article>`).join('') || '<p class="legend-placeholder">Keine fest eingetragenen Abwesenheiten vorhanden.</p>';
        const visibleChanges = changeView === 'team' ? transactionData.teamChanges : transactionData.myChanges;
        const changeRows = visibleChanges.map((item) => {
          const oldShift = item.old || {};
          const newShift = item.new || {};
          const shown = item.changeType === 'deleted' ? oldShift : newShift;
          const typeLabels = { created: 'Neuer Dienst', deleted: 'Dienst gelöscht', assignment_changed: 'Dienstzuordnung geändert' };
          const shiftLine = (value) => {
            if (!value || !value.date) return '—';
            return `${formatDateRange(value.date, value.date)} · ${escapeHtml(value.typeCode || value.typeName || 'Dienst')} · ${escapeHtml(value.start || '')}–${escapeHtml(value.end || '')} Uhr`;
          };
          const comparison = item.changeType === 'assignment_changed'
            ? `<p>Vorher: ${shiftLine(oldShift)}</p><p>Nachher: ${shiftLine(newShift)}</p>`
            : `<p>${shiftLine(shown)}</p>`;
          return `<article class="transaction-item">
            <div class="transaction-item-heading"><strong>${typeLabels[item.changeType] || 'Dienstplanänderung'}</strong><span class="muted-label">${escapeHtml(item.month || '')}</span></div>
            ${comparison}
            <small>Geändert von ${escapeHtml(item.changedBy || 'Unbekannt')} · ${formatDateTime(item.changedAt)}</small>
          </article>`;
        }).join('') || '<p class="legend-placeholder">Keine Dienstplanänderungen vorhanden.</p>';
        const changeViewControls = isTeamLead()
          ? `<div class="transaction-view-switch" role="group" aria-label="Änderungsansicht">
              <button type="button" class="transaction-view-button ${changeView === 'mine' ? 'is-active' : ''}" data-change-view="mine">Meine Änderungen</button>
              <button type="button" class="transaction-view-button ${changeView === 'team' ? 'is-active' : ''}" data-change-view="team">Teamänderungen</button>
            </div>`
          : '';
        body = `
          ${transactionLoadWarning ? `<section class="transaction-card"><p class="transaction-error" role="alert">${escapeHtml(transactionLoadWarning)}</p><button class="export-button" type="button" data-action="reload-transactions">Erneut versuchen</button></section>` : ''}
          ${transactionError ? `<section class="transaction-card"><p class="transaction-error" role="alert">${escapeHtml(transactionError)}</p></section>` : ''}
          <section class="transaction-card"><div class="section-heading"><h3>Frei-Anträge</h3><span class="muted-label">${transactionData.freeRequests.length}</span></div>${freeRows}</section>
          <section class="transaction-card"><div class="section-heading"><h3>Tauschangebote</h3><span class="muted-label">${transactionData.swaps.length}</span></div>${swapRows}</section>
          <section class="transaction-card"><div class="section-heading"><h3>Abwesenheiten</h3><span class="muted-label">${transactionData.absences.length}</span></div>${absenceRows}<p class="transaction-footnote">Angezeigt werden ausschließlich deine eigenen Einträge. „Sonstiges“ enthält keine nähere Begründung.</p></section>
          <section class="transaction-card"><div class="section-heading"><h3>Dienstplanänderungen</h3><span class="muted-label">${visibleChanges.length}</span></div>${changeViewControls}${changeRows}</section>`;
      }
      body = `<div class="transaction-toolbar"><span class="eyebrow">${escapeHtml(teamName)}</span><button class="text-button" type="button" data-action="reload-transactions" ${transactionLoading ? 'disabled' : ''}>Aktualisieren</button></div>${body}`;
    } else {
      const displayName = user?.display_name || user?.name || user?.email || 'Angemeldetes Konto';
      body = `
        <section class="transaction-card">
          <div class="section-heading"><h3>Konto</h3></div>
          <p class="more-user-name">${escapeHtml(displayName)}</p>
          <p>${escapeHtml(user?.email || '')}</p>
          <p class="transaction-footnote">Aktives Team: ${escapeHtml(teamName)}</p>
        </section>
        <section class="transaction-card">
          <div class="section-heading"><h3>Kontoeinstellungen</h3></div>
          <p>Passwortänderung und Geräteverwaltung stehen derzeit weiterhin in der PHP-Webanwendung unter den Kontoeinstellungen zur Verfügung.</p>
        </section>
        <section class="transaction-card">
          <button class="export-button export-button--secondary" type="button" data-action="logout">Abmelden</button>
        </section>`;
    }
    root.innerHTML = `
      <div class="app-shell">
        <header class="app-header"><div class="brand-mark" aria-hidden="true">D</div><div class="brand-copy"><span class="eyebrow">Mitarbeiter-App</span><h1>Dienstplanung</h1></div></header>
        <main class="main-content"><div class="secondary-page-heading"><h2>${title}</h2></div>${body}</main>
        ${nav}
      </div>`;
    root.querySelectorAll('[data-tab]').forEach((button) => button.addEventListener('click', () => {
      activeTab = button.dataset.tab;
      if (activeTab === 'transactions') loadTransactions();
      else render();
    }));
    const logoutButton = root.querySelector('[data-action="logout"]');
    if (logoutButton) logoutButton.addEventListener('click', async () => { if (onLogout) await onLogout(); });
    const reloadButton = root.querySelector('[data-action="reload-transactions"]');
    if (reloadButton) reloadButton.addEventListener('click', loadTransactions);
    root.querySelectorAll('[data-change-view]').forEach((button) => button.addEventListener('click', () => {
      changeView = button.dataset.changeView === 'team' && isTeamLead() ? 'team' : 'mine';
      renderSecondaryPage('transactions');
    }));
    root.querySelectorAll('[data-swap-response]').forEach((button) => button.addEventListener('click', async () => {
      const offerId = String(button.dataset.swapResponse || '');
      const decision = button.dataset.decision;
      if (!offerId || !['angenommen', 'abgelehnt'].includes(decision) || transactionActionBusy) return;
      transactionActionBusy = offerId;
      renderSecondaryPage('transactions');
      try {
        await apiRequest('/api/v1/team/shift-swaps/respond', {
          method: 'POST',
          body: { team_id: Number(selectedTeamId), offer_id: Number(offerId), decision },
        });
        await loadTransactions();
      } catch (error) {
        transactionActionBusy = null;
        transactionError = error.message || 'Die Tauschentscheidung konnte nicht gespeichert werden.';
        renderSecondaryPage('transactions');
      }
    }));
  }

  /** Lädt ausschließlich persönliche Vorgänge über die dafür vorgesehenen API-Antworten. */
  async function loadTransactions() {
    if (!selectedTeamId) {
      transactionError = 'Deinem Konto ist derzeit kein Team zugeordnet.';
      transactionLoading = false;
      renderSecondaryPage('transactions');
      return;
    }
    const sequence = ++transactionSequence;
    transactionLoading = true;
    transactionError = '';
    transactionLoadWarning = '';
    renderSecondaryPage('transactions');
    const team = encodeURIComponent(selectedTeamId);
    // Frei, Tausch und Dienstplanänderungen folgen dem im Kalender gewählten Monat.
    // Abwesenheiten bleiben bewusst eine persönliche Jahresübersicht.
    const selectedMonth = `${visibleMonth.getFullYear()}-${String(visibleMonth.getMonth() + 1).padStart(2, '0')}`;
    const monthParam = `&month=${encodeURIComponent(selectedMonth)}`;
    const endpointLabels = [
      `Frei-Anträge (${selectedMonth})`,
      `Tauschangebote (${selectedMonth})`,
      'Abwesenheiten (gesamtes Jahr)',
      `Meine Dienstplanänderungen (${selectedMonth})`,
      `Teamänderungen (${selectedMonth})`,
    ];
    const results = await Promise.allSettled([
      apiRequest(`/api/v1/team/free-requests?team_id=${team}${monthParam}`),
      apiRequest(`/api/v1/team/shift-swaps?team_id=${team}${monthParam}`),
      apiRequest(`/api/v1/team/absences/mine?team_id=${team}`),
      apiRequest(`/api/v1/team/schedule-changes?team_id=${team}&view=mine${monthParam}`),
      isTeamLead()
        ? apiRequest(`/api/v1/team/schedule-changes?team_id=${team}&view=team${monthParam}`)
        : Promise.resolve({ changes: [] }),
    ]);
    if (sequence !== transactionSequence) return;
    const authFailure = results.find((result) => result.status === 'rejected'
      && (['AUTH_REQUIRED', 'INVALID_REFRESH_TOKEN', 'REFRESH_TOKEN_EXPIRED', 'DEVICE_REVOKED'].includes(result.reason?.code)
        || result.reason?.message === 'LOGIN_REQUIRED'));
    if (authFailure) {
      if (onSessionExpired) await onSessionExpired();
      return;
    }
    const valueAt = (index) => results[index].status === 'fulfilled' ? results[index].value : {};
    transactionData = {
      freeRequests: Array.isArray(valueAt(0).my_requests) ? valueAt(0).my_requests : [],
      swaps: Array.isArray(valueAt(1).offers) ? valueAt(1).offers : [],
      absences: Array.isArray(valueAt(2).absences) ? valueAt(2).absences : [],
      myChanges: Array.isArray(valueAt(3).changes) ? valueAt(3).changes : [],
      teamChanges: Array.isArray(valueAt(4).changes) ? valueAt(4).changes : [],
    };
    const failures = results.map((result, index) => ({ result, index }))
      .filter(({ result }) => result.status === 'rejected');
    if (failures.length) {
      transactionLoadWarning = failures.map(({ result, index }) => {
        const error = result.reason;
        const status = Number.isInteger(error?.status) ? `HTTP ${error.status}` : 'Netzwerkfehler';
        const detail = error?.message || 'Unbekannter Fehler';
        return `${endpointLabels[index]}: ${status} – ${detail}`;
      }).join(' | ');
    }
    transactionLoaded = true;
    transactionLoading = false;
    transactionActionBusy = null;
    renderSecondaryPage('transactions');
  }

  function statusBadge(status) {
    const labels = { offen: ['Offen', 'is-pending'], genehmigt: ['Genehmigt', 'is-approved'],
      angenommen: ['Angenommen', 'is-pending'], abgelehnt: ['Abgelehnt', 'is-rejected'],
      umgesetzt: ['Umgesetzt', 'is-approved'], abgeschlossen: ['Abgeschlossen', 'is-approved'] };
    const [label, css] = labels[status] || [status || 'Unbekannt', 'is-neutral'];
    return `<span class="transaction-status ${css}">${escapeHtml(label)}</span>`;
  }

  function absenceCategoryLabel(category) {
    return ({ urlaub: 'Urlaub', fortbildung: 'Fortbildung', freizeit: 'Freizeit', sonstiges: 'Sonstiges' })[category] || 'Abwesenheit';
  }

  function formatDateRange(start, end) {
    const format = (value) => {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value || ''))) return 'Datum unbekannt';
      return new Date(`${value}T12:00:00`).toLocaleDateString('de-DE');
    };
    return start === end ? format(start) : `${format(start)}–${format(end)}`;
  }

  function formatDateTime(value) {
    if (!value) return '—';
    const date = new Date(String(value).replace(' ', 'T'));
    return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString('de-DE');
  }

  function render() {
    if (activeTab !== 'calendar') { renderSecondaryPage(activeTab); return; }
    const year = visibleMonth.getFullYear();
    const month = visibleMonth.getMonth();
    const monthKey = `${year}-${String(month + 1).padStart(2, '0')}`;
    const firstDayOffset = (new Date(year, month, 1).getDay() + 6) % 7;
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const visibleShifts = getVisibleShifts();
    const cells = [];

    for (let i = 0; i < firstDayOffset; i += 1) {
      cells.push('<div class="day-cell day-cell--empty" aria-hidden="true"></div>');
    }

    for (let day = 1; day <= daysInMonth; day += 1) {
      const date = new Date(year, month, day);
      const dateKey = localDateKey(date);
      const isToday = isSameDate(date, new Date());
      const isWeekend = date.getDay() === 0 || date.getDay() === 6;
      const dayShifts = shiftsForDate(dateKey);
      const chips = dayShifts.slice(0, 2).map((shift) => {
        const color = safeColor(shift.employeeColor);
        const carryover = shift.date !== dateKey;
        const label = carryover ? '↳' : escapeHtml(shift.typeCode || shift.typeName || 'Dienst');
        const title = `${shift.employeeName || 'Offener Dienst'} · ${shift.start}–${shift.end}`;
        return `<span class="shift-marker" style="--employee-color:${color}" title="${escapeHtml(title)}">${label}</span>`;
      }).join('');
      const overflow = dayShifts.length > 2
        ? `<span class="shift-overflow">+${dayShifts.length - 2}</span>`
        : '';

      const hasSwapTarget = swapMode && dayShifts.some((shift) => String(shift.employeeId) !== String(user?.id) && !shift.isPoolOpen && shift.date === dateKey);
      cells.push(`
        <button class="day-cell ${isToday ? 'day-cell--today' : ''} ${isWeekend ? 'day-cell--weekend' : ''} ${selectedDay === day ? 'day-cell--selected' : ''} ${hasSwapTarget ? 'day-cell--swap-target' : ''}"
          type="button" aria-label="${day}. ${MONTHS[month]} ${year}, ${dayShifts.length} Dienste" data-day="${day}">
          <span class="day-number">${day}</span>
          <span class="day-markers">${chips}${overflow}</span>
        </button>
      `);
    }

    const remaining = (7 - (cells.length % 7)) % 7;
    for (let i = 0; i < remaining; i += 1) {
      cells.push('<div class="day-cell day-cell--empty" aria-hidden="true"></div>');
    }

    const teamOptions = employeeTeams.map((team) => (
      `<option value="${Number(team.id)}" ${Number(team.id) === Number(selectedTeamId) ? 'selected' : ''}>${escapeHtml(team.name)}</option>`
    )).join('');
    const teamSelector = employeeTeams.length > 1
      ? `<label class="team-select-label" for="team-select">Team</label><select id="team-select" class="team-select">${teamOptions}</select>`
      : '';
    const teamName = employeeTeams.find((team) => Number(team.id) === Number(selectedTeamId))?.name ?? '';
    const selectedDateKey = selectedDay ? `${monthKey}-${String(selectedDay).padStart(2, '0')}` : null;
    const selectedShifts = selectedDateKey ? shiftsForDate(selectedDateKey) : [];
    const detailRows = selectedShifts.length
      ? selectedShifts.map((shift) => {
        const color = safeColor(shift.employeeColor);
        const carryover = shift.date !== selectedDateKey;
        const isOwnShift = String(shift.employeeId) === String(user?.id) && !shift.isPoolOpen;
        const shiftId = String(shift.id);
        const isRequested = requestedShiftIds.has(shiftId);
        const rejectedRequest = rejectedRequests.find((request) => String(request.shiftId) === shiftId);
        const canRequestFree = freeRequestsLoaded && isOwnShift && !carryover && !isRequested && !swapMode;
        const canStartSwap = isOwnShift && !carryover && !swapMode;
        const canChooseSwapTarget = swapMode && !isOwnShift && !carryover && !shift.isPoolOpen && Boolean(shift.employeeId);
        const isOfferedShift = swapMode && shiftId === String(offeredShiftId);
        const actionLabel = 'Frei';
        const statusMarkup = isRequested
          ? '<span class="free-request-status is-pending">Frei beantragt</span>'
          : rejectedRequest
            ? '<span class="free-request-status is-rejected">Frei abgelehnt</span>'
            : '';
        const freeActionMarkup = canRequestFree
          ? `<button class="shift-action-button free-request-button" type="button" data-free-shift="${escapeHtml(shiftId)}" ${requestBusyShiftId === shiftId ? 'disabled' : ''}>${requestBusyShiftId === shiftId ? 'Wird gesendet …' : actionLabel}</button>`
          : '';
        const swapActionMarkup = canStartSwap
          ? `<button class="shift-action-button swap-action-button" type="button" data-swap-source="${escapeHtml(shiftId)}">Tausch</button>`
          : canChooseSwapTarget
            ? `<button class="shift-action-button swap-action-button swap-action-button--target" type="button" data-swap-target="${escapeHtml(shiftId)}" aria-label="Diesen Dienst als Tauschziel auswählen" title="Diesen Dienst als Tauschziel auswählen" ${swapBusy ? 'disabled' : ''}>Tausch</button>`
            : isOfferedShift ? '<span class="swap-selection-status">Ausgewählter eigener Dienst</span>' : '';
        const shareActionMarkup = !swapMode
          ? `<button class="shift-action-button share-shift-button" type="button" data-share-shift="${escapeHtml(shiftId)}" ${shareBusy ? 'disabled' : ''}>Teilen</button>`
          : '';
        // Drei feste Aktionsspalten halten Frei, Tausch und Teilen auf einer gemeinsamen Zeile.
        const actionMarkup = `<div class="shift-action-row">
          <div class="shift-action-slot shift-action-slot--left">${freeActionMarkup}</div>
          <div class="shift-action-slot shift-action-slot--center">${swapActionMarkup}</div>
          <div class="shift-action-slot shift-action-slot--right">${shareActionMarkup}</div>
        </div>`;
        return `
          <div class="shift-detail shift-detail--with-action">
            <span class="employee-swatch" style="--employee-color:${color}"></span>
            <div class="shift-detail-copy">
              <strong>${escapeHtml(shift.typeName || shift.typeCode || 'Dienst')}${carryover ? ' · Fortsetzung' : ''}</strong>
              <span>${escapeHtml(shift.employeeName || (shift.isPoolOpen ? 'Offener Dienst' : 'Nicht zugeordnet'))} · ${escapeHtml(shift.start)}–${escapeHtml(shift.end)}</span>
              ${statusMarkup}
              ${actionMarkup}
            </div>
          </div>`;
      }).join('')
      : '<p class="legend-placeholder">Für diesen Tag sind keine Dienste eingetragen.</p>';

    const employeeLegend = viewMode === 'team' ? buildEmployeeLegend(visibleShifts) : '';
    root.innerHTML = `
      <div class="app-shell">
        <header class="app-header">
          <div class="brand-mark" aria-hidden="true">D</div>
          <div class="brand-copy">
            <span class="eyebrow">Mitarbeiter-App</span>
            <h1>Dienstplanung</h1>
          </div>
        </header>

        <main class="main-content">
          <section class="calendar-section" aria-label="Dienstplankalender">
            <div class="calendar-toolbar">
              <div>
                <span class="eyebrow">${escapeHtml(teamName || 'Dienstplan')}</span>
                <h2>${MONTHS[month]} ${year}</h2>
                ${renderPlanStatusBadge(planStatus)}
              </div>
              <div class="month-controls">
                <button class="icon-button" type="button" data-action="previous" aria-label="Vorheriger Monat">‹</button>
                <button class="icon-button" type="button" data-action="next" aria-label="Nächster Monat">›</button>
              </div>
            </div>

            ${teamSelector}
            <div class="view-switch" role="group" aria-label="Kalenderansicht">
              <button type="button" data-view="own" class="${viewMode === 'own' ? 'is-active' : ''}" aria-pressed="${viewMode === 'own'}" ${swapMode ? 'disabled' : ''}>Meine Dienste</button>
              <button type="button" data-view="team" class="${viewMode === 'team' ? 'is-active' : ''}" aria-pressed="${viewMode === 'team'}">Team</button>
            </div>

            <div class="calendar-grid" role="grid" aria-label="${MONTHS[month]} ${year}">
              ${WEEKDAYS.map((day) => `<div class="weekday" role="columnheader">${day}</div>`).join('')}
              ${cells.join('')}
            </div>

            <div class="calendar-footer">
              <button class="text-button calendar-footer-today" type="button" data-action="today">Heute anzeigen</button>
              <span class="view-label calendar-footer-view">${viewMode === 'own' ? 'Persönliche Ansicht' : 'Teamübersicht'}</span>
              ${viewMode === 'own'
                ? `<button class="text-button calendar-footer-export" type="button" data-export="personal-ical" ${loading ? 'disabled' : ''}>Export</button>`
                : isTeamLead()
                  ? `<button class="text-button calendar-footer-export" type="button" data-export="team-ical" ${loading ? 'disabled' : ''}>Export</button>`
                  : '<span class="calendar-footer-export-placeholder" aria-hidden="true"></span>'}
            </div>
          </section>

          <section class="selected-day-card" aria-live="polite">
            <div class="section-heading">
              <h3>${selectedDay ? `${selectedDay}. ${MONTHS[month]} ${year}` : 'Tag auswählen'}</h3>
              <span class="muted-label">Tagesdetails</span>
            </div>
            ${swapMode ? `<div class="swap-mode-panel"><strong>Tauschauswahl</strong><span>Dein angebotener Dienst: ${escapeHtml(offeredShiftData?.typeName || offeredShiftData?.typeCode || 'Dienst')} am ${offeredShiftData ? new Date(`${offeredShiftData.date}T12:00:00`).toLocaleDateString('de-DE') : ''}, ${escapeHtml(offeredShiftData?.start || '')}–${escapeHtml(offeredShiftData?.end || '')} Uhr.</span><span>Tippe im Kalender auf einen Tag eines Kollegen und wähle anschließend in den Tagesdetails genau den Dienst aus, den du übernehmen möchtest.</span><button class="text-button" type="button" data-action="cancel-swap">Abbrechen</button></div>` : ''}
            ${selectedDay ? detailRows : '<p class="legend-placeholder">Tippe auf einen Kalendertag, um die zugehörigen Dienste und Uhrzeiten zu sehen.</p>'}
            ${requestMessage ? `<p class="free-request-message" role="status">${escapeHtml(requestMessage)}</p>` : ''}
          </section>

          ${loadError ? `<p class="free-request-message" role="alert">${escapeHtml(loadError)}</p>` : ''}

          ${employeeLegend}
        </main>

        <nav class="bottom-nav" aria-label="Hauptnavigation">
          <button class="bottom-nav-item is-current" type="button" aria-current="page" data-tab="calendar"><span>▦</span>Kalender</button>
          <button class="bottom-nav-item" type="button" data-tab="transactions"><span>▤</span>Vorgänge</button>
          <button class="bottom-nav-item" type="button" data-tab="more"><span>☰</span>Mehr</button>
        </nav>
      </div>
    `;

    root.querySelectorAll('[data-tab]').forEach((button) => button.addEventListener('click', () => {
      activeTab = button.dataset.tab;
      if (activeTab === 'transactions') loadTransactions();
      else render();
    }));
    root.querySelectorAll('[data-export]').forEach((button) => {
      button.addEventListener('click', async () => {
        const kind = button.dataset.export;
        if (kind === 'team-ical' && !isTeamLead()) return;
        const exportShifts = kind === 'team-ical'
          ? shifts
          : shifts.filter((shift) => String(shift.employeeId) === String(user?.id));
        const file = downloadIcal(exportShifts, monthKey, kind === 'team-ical' ? 'Teamdienstplan' : 'Mein-Dienstplan');
        try {
          await shareFileOrDownload(file, 'Dienstplan als iCal exportieren', `${kind === 'team-ical' ? 'Teamdienstplan' : 'Persönlicher Dienstplan'} ${monthKey}`);
        } catch (error) {
          requestMessage = error?.message || 'Der iCal-Export konnte nicht bereitgestellt werden.';
          render();
          return;
        }
        requestMessage = kind === 'team-ical'
          ? 'Der iCal-Export des gesamten Team-Monatsdienstplans wurde erstellt.'
          : 'Der iCal-Export deines persönlichen Monatsdienstplans wurde erstellt.';
        render();
      });
    });
    root.querySelectorAll('[data-share-shift]').forEach((button) => {
      button.addEventListener('click', () => {
        const shift = shifts.find((item) => String(item.id) === String(button.dataset.shareShift));
        if (shift) openShiftShareMenu(shift);
      });
    });
    root.querySelector('[data-action="previous"]').addEventListener('click', () => {
      visibleMonth = new Date(year, month - 1, 1);
      selectedDay = null;
      loadMonth();
    });
    root.querySelector('[data-action="next"]').addEventListener('click', () => {
      visibleMonth = new Date(year, month + 1, 1);
      selectedDay = null;
      loadMonth();
    });
    root.querySelector('[data-action="today"]').addEventListener('click', () => {
      const now = new Date();
      visibleMonth = new Date(now.getFullYear(), now.getMonth(), 1);
      selectedDay = null;
      loadMonth();
    });
    root.querySelectorAll('[data-day]').forEach((button) => {
      button.addEventListener('click', () => {
        selectedDay = Number(button.dataset.day);
        requestMessage = '';
        render();
      });
    });
    const cancelSwapButton = root.querySelector('[data-action="cancel-swap"]');
    if (cancelSwapButton) cancelSwapButton.addEventListener('click', cancelSwapSelection);
    root.querySelectorAll('[data-swap-source]').forEach((button) => {
      button.addEventListener('click', () => {
        const shiftId = String(button.dataset.swapSource || '');
        const shift = shifts.find((item) => String(item.id) === shiftId);
        if (!shift || String(shift.employeeId) !== String(user?.id) || shift.isPoolOpen) return;
        offeredShiftId = shiftId;
        offeredShiftData = shift;
        swapMode = true;
        swapBusy = false;
        viewMode = 'team';
        requestMessage = '';
        render();
      });
    });
    root.querySelectorAll('[data-swap-target]').forEach((button) => {
      button.addEventListener('click', async () => {
        if (!swapMode || swapBusy || !offeredShiftId) return;
        const recipientShiftId = String(button.dataset.swapTarget || '');
        const ownShift = offeredShiftData;
        const targetShift = shifts.find((item) => String(item.id) === recipientShiftId);
        if (!ownShift || !targetShift || String(ownShift.employeeId) !== String(user?.id)
          || String(targetShift.employeeId) === String(user?.id) || targetShift.isPoolOpen) return;
        const ownDate = new Date(`${ownShift.date}T12:00:00`).toLocaleDateString('de-DE');
        const targetDate = new Date(`${targetShift.date}T12:00:00`).toLocaleDateString('de-DE');
        const confirmed = window.confirm(`Möchtest du deinen Dienst ${ownShift.typeName || ownShift.typeCode} am ${ownDate} (${ownShift.start}–${ownShift.end}) gegen den Dienst ${targetShift.typeName || targetShift.typeCode} von ${targetShift.employeeName || 'dem Kollegen'} am ${targetDate} (${targetShift.start}–${targetShift.end}) tauschen?`);
        if (!confirmed) return;
        swapBusy = true;
        requestMessage = '';
        render();
        try {
          await apiRequest('/api/v1/team/shift-swaps', {
            method: 'POST',
            body: { team_id: Number(selectedTeamId), offered_shift_id: Number(offeredShiftId), recipient_shift_id: Number(recipientShiftId) },
          });
          requestMessage = `Dein Tauschangebot an ${targetShift.employeeName || 'den Kollegen'} wurde übermittelt. Der Dienstplan ändert sich erst nach Zustimmung und Umsetzung durch die Teamleitung.`;
          cancelSwapSelection(false);
        } catch (error) {
          requestMessage = error.message || 'Das Tauschangebot konnte nicht übermittelt werden.';
          swapBusy = false;
        }
        render();
      });
    });
    root.querySelectorAll('[data-free-shift]').forEach((button) => {
      button.addEventListener('click', async () => {
        const shiftId = String(button.dataset.freeShift || '');
        const shift = shifts.find((item) => String(item.id) === shiftId);
        if (!shift || String(shift.employeeId) !== String(user?.id) || shift.isPoolOpen) return;
        const dateLabel = new Date(`${shift.date}T12:00:00`).toLocaleDateString('de-DE');
        const confirmed = window.confirm(`Möchtest du für deinen Dienst am ${dateLabel} (${shift.start}–${shift.end}) einen Frei-Antrag stellen?`);
        if (!confirmed) return;

        requestBusyShiftId = shiftId;
        requestMessage = '';
        render();
        try {
          await apiRequest('/api/v1/team/free-requests', {
            method: 'POST',
            body: { team_id: Number(selectedTeamId), shift_id: Number(shiftId) },
          });
          requestedShiftIds.add(shiftId);
          rejectedRequests = rejectedRequests.filter((request) => String(request.shiftId) !== shiftId);
          requestMessage = 'Dein Frei-Antrag wurde übermittelt. Der Dienst bleibt bis zur Entscheidung im Kalender eingetragen.';
        } catch (error) {
          requestMessage = error.message || 'Der Frei-Antrag konnte nicht übermittelt werden.';
        } finally {
          requestBusyShiftId = null;
          render();
        }
      });
    });
    root.querySelectorAll('[data-view]').forEach((button) => {
      button.addEventListener('click', () => {
        if (swapMode && button.dataset.view !== 'team') return;
        viewMode = button.dataset.view;
        selectedDay = null;
        render();
      });
    });
    const teamSelect = root.querySelector('#team-select');
    if (teamSelect) {
      teamSelect.addEventListener('change', () => {
        selectedTeamId = Number(teamSelect.value);
        cancelSwapSelection(false);
        selectedDay = null;
        loadMonth();
      });
    }
  }

  /** Beendet die Auswahl, ohne einen bereits gesendeten Hinweis zu überschreiben. */
  function cancelSwapSelection(clearMessage = true) {
    swapMode = false;
    offeredShiftId = null;
    offeredShiftData = null;
    swapBusy = false;
    if (clearMessage) requestMessage = '';
  }

  /** Lädt einen Monatsplan; eine ältere Antwort darf neuere Ansichten nicht überschreiben. */
  async function loadMonth() {
    const requestId = ++loadSequence;
    if (!selectedTeamId) {
      shifts = [];
      planStatus = null;
      loadError = 'Deinem Konto ist derzeit kein Team mit Dienstplan zugeordnet.';
      loading = false;
      render();
      return;
    }

    const year = visibleMonth.getFullYear();
    const month = String(visibleMonth.getMonth() + 1).padStart(2, '0');
    loading = true;
    loadError = '';
    planStatus = null;
    render();

    try {
      // Der Kalender bleibt auch dann nutzbar, wenn die separate Statusabfrage
      // für Frei-Anträge vorübergehend fehlschlägt.
      const monthKey = `${year}-${month}`;
      const [shiftResult, freeRequestResult, planStatusResult] = await Promise.allSettled([
        apiRequest(`/api/v1/team/shifts?team_id=${encodeURIComponent(selectedTeamId)}&month=${monthKey}`),
        apiRequest(`/api/v1/team/free-requests?team_id=${encodeURIComponent(selectedTeamId)}`),
        apiRequest(`/api/v1/team/plan-status?team_id=${encodeURIComponent(selectedTeamId)}&month=${monthKey}`),
      ]);
      if (requestId !== loadSequence) return;
      if (shiftResult.status === 'rejected') throw shiftResult.reason;
      const result = shiftResult.value;
      shifts = Array.isArray(result.shifts) ? result.shifts : [];
      planStatus = planStatusResult.status === 'fulfilled'
        && typeof planStatusResult.value?.plan_status?.status === 'string'
        ? planStatusResult.value.plan_status.status
        : 'nicht_verfuegbar';
      if (freeRequestResult.status === 'fulfilled') {
        const freeResult = freeRequestResult.value;
        requestedShiftIds = new Set(Array.isArray(freeResult.requested_shift_ids)
          ? freeResult.requested_shift_ids.map(String) : []);
        rejectedRequests = Array.isArray(freeResult.rejected_requests) ? freeResult.rejected_requests : [];
        freeRequestsLoaded = true;
      } else {
        requestedShiftIds = new Set();
        rejectedRequests = [];
        freeRequestsLoaded = false;
        requestMessage = 'Der Status deiner Frei-Anträge konnte gerade nicht geladen werden. Die Kalenderansicht bleibt verfügbar.';
      }
      loading = false;
      render();
    } catch (error) {
      if (requestId !== loadSequence) return;
      const authFailure = ['AUTH_REQUIRED', 'INVALID_REFRESH_TOKEN', 'REFRESH_TOKEN_EXPIRED', 'DEVICE_REVOKED']
        .includes(error.code) || error.message === 'LOGIN_REQUIRED';
      if (authFailure && onSessionExpired) {
        loading = false;
        await onSessionExpired();
        return;
      }
      loading = false;
      loadError = error.message || 'Der Dienstplan konnte nicht geladen werden.';
      shifts = [];
      planStatus = null;
      render();
    }
  }

  render();
  loadMonth();
}

/** Formatiert den vom PHP-Backend gelieferten Monatsstatus als kleines Badge. */

/** Erstellt eine iCalendar-Datei aus den bereits autorisiert geladenen Diensten. */
function downloadIcal(shifts, monthKey, calendarName) {
  const content = buildIcalContent(shifts, monthKey, calendarName);
  return new File([content], `${calendarName}-${monthKey}.ics`, { type: 'text/calendar;charset=utf-8' });
}

/** Öffnet das native Teilen-Menü, sofern die Plattform Dateifreigabe unterstützt. */
async function shareFileOrDownload(file, title, text) {
  // Native Capacitor-Apps verwenden das Betriebssystem-Teilen-Menü. Dateien
  // werden zuvor im Cache abgelegt, damit Android/iOS sie als Datei übergeben können.
  if (Capacitor.isNativePlatform()) {
    const [{ Share }, { Filesystem, Directory }] = await Promise.all([
      import('@capacitor/share'),
      import('@capacitor/filesystem'),
    ]);
    const options = { title, text, dialogTitle: title };
    let temporaryPath = null;
    try {
      if (file) {
        const base64 = await fileToBase64(file);
        const safeName = file.name.replace(/[^a-zA-Z0-9._-]/g, '_');
        temporaryPath = `planung-share/${Date.now()}-${safeName}`;
        const saved = await Filesystem.writeFile({
          path: temporaryPath,
          data: base64,
          directory: Directory.Cache,
          recursive: true,
        });
        options.files = [saved.uri];
      }
      await Share.share(options);
    } finally {
      // Erst nach Rückkehr des nativen Teilen-Menüs löschen: Android/iOS
      // benötigen die Cache-Datei während der Übergabe an die Ziel-App.
      if (temporaryPath) {
        await Filesystem.deleteFile({
          path: temporaryPath,
          directory: Directory.Cache,
        }).catch(() => {
          // Ein fehlgeschlagenes Aufräumen darf den Teilen-Vorgang nicht überlagern.
        });
      }
    }
    return;
  }

  // Browser/PWA: Web Share API verwenden, andernfalls Datei herunterladen
  // bzw. reinen Text in die Zwischenablage kopieren.
  if (typeof navigator.share === 'function') {
    try {
      if (!file || typeof navigator.canShare !== 'function' || navigator.canShare({ files: [file] })) {
        await navigator.share({ title, text, files: file ? [file] : undefined });
        return;
      }
    } catch (error) {
      if (error?.name === 'AbortError') return;
      throw error;
    }
  }
  if (file) downloadBlob(file, file.name);
  else if (typeof navigator.clipboard?.writeText === 'function') await navigator.clipboard.writeText(text);
  else throw new Error('Das Teilen-Menü ist auf diesem Gerät nicht verfügbar.');
}

/** Konvertiert eine Datei in Base64, ohne die Argumentgrenze von btoa zu überschreiten. */
async function fileToBase64(file) {
  const bytes = new Uint8Array(await file.arrayBuffer());
  let binary = '';
  const chunkSize = 0x8000;
  for (let offset = 0; offset < bytes.length; offset += chunkSize) {
    binary += String.fromCharCode(...bytes.subarray(offset, offset + chunkSize));
  }
  return btoa(binary);
}

/** Bietet die drei Teilformate als direkt antippbare Auswahl an. */
async function openShiftShareMenu(shift) {
  const dateLabel = new Date(`${shift.date}T12:00:00`).toLocaleDateString('de-DE', {
    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
  });
  const description = [
    'Dienst',
    dateLabel,
    shift.typeName || shift.typeCode || 'Dienst',
    `${shift.start}–${shift.end} Uhr`,
    shift.employeeName || '',
  ].filter(Boolean).join('\\n');

  // Eigenes Auswahlfenster statt window.prompt: Android zeigt damit echte Schaltflächen.
  const overlay = document.createElement('div');
  overlay.className = 'share-choice-overlay';
  overlay.innerHTML = `
    <section class="share-choice-dialog" role="dialog" aria-modal="true" aria-labelledby="share-choice-title">
      <h3 id="share-choice-title">Dienst teilen</h3>
      <p>In welchem Format möchtest du den Dienst teilen?</p>
      <button type="button" class="share-choice-option" data-share-format="text">Text teilen</button>
      <button type="button" class="share-choice-option" data-share-format="image">Als Bild teilen</button>
      <button type="button" class="share-choice-option" data-share-format="pdf">Als PDF teilen</button>
      <button type="button" class="share-choice-cancel" data-share-cancel>Abbrechen</button>
    </section>`;
  document.body.append(overlay);

  const close = () => overlay.remove();
  overlay.addEventListener('click', async (event) => {
    if (event.target === overlay || event.target.closest('[data-share-cancel]')) {
      close();
      return;
    }
    const option = event.target.closest('[data-share-format]');
    if (!option) return;
    const format = option.dataset.shareFormat;
    close();
    try {
      let file = null;
      if (format === 'image') file = await createShiftImage(shift, dateLabel);
      if (format === 'pdf') file = createShiftPdf(shift, dateLabel);
      await shareFileOrDownload(file, 'Dienst teilen', description);
    } catch (error) {
      window.alert(error?.message || 'Der Dienst konnte nicht geteilt werden.');
    }
  });
}

/** Erzeugt eine kompakte PNG-Dienstkarte ohne Screenshot der übrigen App. */
async function createShiftImage(shift, dateLabel) {
  const canvas = document.createElement('canvas');
  canvas.width = 1200;
  canvas.height = 630;
  const context = canvas.getContext('2d');
  if (!context) throw new Error('Die Bildkarte konnte nicht erstellt werden.');
  context.fillStyle = '#f3f6fa'; context.fillRect(0, 0, canvas.width, canvas.height);
  context.fillStyle = '#ffffff'; context.beginPath(); context.roundRect(55, 55, 1090, 520, 34); context.fill();
  context.fillStyle = '#315d86'; context.font = 'bold 34px Arial'; context.fillText('DIENSTPLANUNG', 105, 145);
  context.fillStyle = '#1f2937'; context.font = 'bold 56px Arial'; context.fillText(shift.typeName || shift.typeCode || 'Dienst', 105, 260);
  context.fillStyle = '#425166'; context.font = '36px Arial'; context.fillText(dateLabel, 105, 345);
  context.font = 'bold 48px Arial'; context.fillText(`${shift.start}–${shift.end} Uhr`, 105, 430);
  context.font = '30px Arial'; context.fillText(shift.employeeName || '', 105, 500);
  const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
  if (!blob) throw new Error('Die PNG-Datei konnte nicht erzeugt werden.');
  return new File([blob], `Dienst-${shift.date}.png`, { type: 'image/png' });
}

/** Erzeugt eine einseitige PDF-Dienstkarte mit korrekten Byte-Offsets. */
function createShiftPdf(shift, dateLabel) {
  const pdf = buildShiftPdfContent(shift, dateLabel);
  return new File([new Blob([pdf], { type: 'application/pdf' })], `Dienst-${shift.date}.pdf`, { type: 'application/pdf' });
}

/** Lädt eine erzeugte Exportdatei herunter, wenn kein natives Teilen verfügbar ist. */
function downloadBlob(blob, filename) {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url; link.download = filename; link.style.display = 'none';
  document.body.append(link); link.click(); link.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 30_000);
}

function renderPlanStatusBadge(status) {
  const labels = {
    entwurf: ['Entwurf', 'is-draft'],
    bearbeitung: ['Bearbeitung', 'is-editing'],
    fertig: ['Fertig', 'is-finished'],
    nicht_verfuegbar: ['Status nicht verfügbar', 'is-unavailable'],
  };
  const [label, className] = labels[status] || ['Status wird geladen …', 'is-unavailable'];
  return `<span class="plan-status-badge ${className}" aria-label="Dienstplanstatus: ${label}">${label}</span>`;
}

/** Erstellt die Mitarbeiterlegende aus denselben Farbdaten wie die Dienstchips. */
function buildEmployeeLegend(shifts) {
  const employees = new Map();
  for (const shift of shifts) {
    if (!shift.employeeName) continue;
    const key = String(shift.employeeId);
    if (!employees.has(key)) {
      employees.set(key, {
        name: shift.employeeName,
        color: safeColor(shift.employeeColor),
      });
    }
  }

  if (employees.size === 0) return '';
  const items = [...employees.values()]
    .sort((left, right) => left.name.localeCompare(right.name, 'de'))
    .map((employee) => `
      <div class="employee-legend-item">
        <span class="employee-swatch" style="--employee-color:${employee.color}"></span>
        <span>${escapeHtml(employee.name)}</span>
      </div>
    `).join('');

  return `
    <section class="legend-card">
      <div class="section-heading">
        <h3>Mitarbeiterfarben</h3>
        <span class="muted-label">Teamübersicht</span>
      </div>
      <div class="employee-legend">${items}</div>
    </section>
  `;
}

function safeColor(value) {
  return typeof value === 'string' && /^#[0-9A-Fa-f]{6}$/.test(value) ? value : '#3971B9';
}

function escapeHtml(value) {
  return String(value).replace(/[&<>"']/g, (character) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
  })[character]);
}

function localDateKey(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function isSameDate(left, right) {
  return left.getFullYear() === right.getFullYear()
    && left.getMonth() === right.getMonth()
    && left.getDate() === right.getDate();
}
