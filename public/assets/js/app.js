import { createTeamMember, fetchTeamMembers, initializeAuth } from './auth.js';
import { calculateDayCoverage, calculateShiftDuration, compareShifts, isValidDateKey, shiftsOverlap, toDateKey } from './domain.js';

const STORAGE_KEY = 'dienstplanung-prototyp-v1';
const EMPLOYEES = [
    { id: 'demo-1', name: 'Mitarbeiter A', weeklyHours: 20 },
    { id: 'demo-2', name: 'Mitarbeiter B', weeklyHours: 20 },
    { id: 'demo-3', name: 'Mitarbeiter C', weeklyHours: 20 },
    { id: 'demo-4', name: 'Mitarbeiter D', weeklyHours: 32 },
    { id: 'demo-5', name: 'Mitarbeiter E', weeklyHours: 32 },
    { id: 'demo-6', name: 'Mitarbeiter F', weeklyHours: 32 },
    { id: 'demo-7', name: 'Mitarbeiter G', weeklyHours: 40 },
    { id: 'demo-8', name: 'Mitarbeiter H', weeklyHours: 40 }
];
let currentMonth = new Date();
currentMonth.setDate(1);
let state = loadState();

/**
 * Erstellt erfundene Beispieldienste für den ersten Aufruf.
 * @returns {{shifts:Array<object>}} Ausgangszustand mit synthetischen Testdaten.
 */
function createInitialState() {
    const now = new Date();
    const prefix = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
    return { shifts: [
        { id: 'sample-1', date: `${prefix}-01`, employeeId: 'demo-1', start: '06:00', end: '14:00', note: '' },
        { id: 'sample-2', date: `${prefix}-01`, employeeId: 'demo-2', start: '14:00', end: '22:00', note: '' },
        { id: 'sample-3', date: `${prefix}-01`, employeeId: 'demo-3', start: '22:00', end: '06:00', note: 'Nachtdienst' },
        { id: 'sample-4', date: `${prefix}-02`, employeeId: 'demo-4', start: '06:00', end: '14:00', note: '' },
        { id: 'sample-5', date: `${prefix}-02`, employeeId: 'demo-1', start: '14:00', end: '22:00', note: '' },
        { id: 'sample-6', date: `${prefix}-02`, employeeId: 'demo-2', start: '22:00', end: '06:00', note: 'Nachtdienst' }
    ] };
}

/**
 * Lädt Demodaten aus localStorage oder stellt den Ausgangszustand wieder her.
 * @returns {{shifts:Array<object>}} Geladener oder neu erstellter Zustand.
 */
function loadState() {
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (parsed && Array.isArray(parsed.shifts)) return parsed;
        }
    } catch (error) {
        console.warn('Lokale Demodaten konnten nicht gelesen werden.', error);
    }
    return createInitialState();
}

/**
 * Speichert ausschließlich synthetische Demodaten im aktuellen Browser.
 * localStorage ist ausdrücklich nicht für echte Mitarbeiterdaten vorgesehen.
 * @returns {void}
 */
function saveState() {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
}

/**
 * Ermittelt die Anzahl der Kalendertage eines Monats.
 * @param {number} year Kalenderjahr.
 * @param {number} monthIndex Monatsindex von 0 bis 11.
 * @returns {number} Anzahl der Tage.
 */
function getDaysInMonth(year, monthIndex) {
    return new Date(year, monthIndex + 1, 0).getDate();
}

/**
 * Prüft, ob ein Dienst anhand seines Startdatums zum ausgewählten Monat gehört.
 * @param {object} shift Zu prüfender Dienst.
 * @returns {boolean} True bei passendem Jahr und Monat.
 */
function isShiftInCurrentMonth(shift) {
    const year = currentMonth.getFullYear();
    const month = String(currentMonth.getMonth() + 1).padStart(2, '0');
    return shift.date.startsWith(`${year}-${month}`);
}

/**
 * Liefert die Dienste des aktuellen Monats in chronologischer Reihenfolge.
 * @returns {Array<object>} Sortierte Monatsdienste.
 */
function getCurrentMonthShifts() {
    return state.shifts.filter(isShiftInCurrentMonth).sort(compareShifts);
}

/**
 * Formatiert ein ISO-Datum für die deutsche Anzeige.
 * @param {string} value Datum im Format YYYY-MM-DD.
 * @returns {string} Formatiertes Datum.
 */
function formatDate(value) {
    const parts = value.split('-').map(Number);
    return new Intl.DateTimeFormat('de-DE').format(new Date(parts[0], parts[1] - 1, parts[2]));
}

/**
 * Formatiert eine Minutenzahl als deutsche Stundenangabe.
 * @param {number} minutes Dauer in Minuten.
 * @returns {string} Stunden mit einer Dezimalstelle.
 */
function formatHours(minutes) {
    return `${(minutes / 60).toLocaleString('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} h`;
}

/**
 * Ermittelt den Anzeigenamen eines Mitarbeiters anhand seiner Demo-ID.
 * @param {string} employeeId Technische Mitarbeiter-ID.
 * @returns {string} Anzeigename oder neutraler Ersatztext.
 */
function getEmployeeName(employeeId) {
    for (const employee of EMPLOYEES) {
        if (employee.id === employeeId) return employee.name;
    }
    return 'Unbekannt';
}

/**
 * Maskiert dynamische Inhalte, bevor sie in HTML-Text eingesetzt werden.
 * @param {string} value Ungeprüfter Text.
 * @returns {string} HTML-sicher maskierter Text.
 */
function escapeHtml(value) {
    return String(value).replaceAll('&', '&amp;').replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

/**
 * Rendert den Monatskalender der geplanten Demodienste.
 * Jeder Dienst wird am Startdatum in seiner Tageszelle angezeigt; Nachtdienste
 * erhalten einen Hinweis auf das Ende am Folgetag. Löschaktionen bleiben direkt
 * am jeweiligen Kalendereintrag erreichbar.
 * @returns {void}
 */
function renderShiftCalendar() {
    const shifts = getCurrentMonthShifts();
    const year = currentMonth.getFullYear();
    const month = currentMonth.getMonth();
    const firstDayOffset = (new Date(year, month, 1).getDay() + 6) % 7;
    const dayCount = getDaysInMonth(year, month);
    const cellCount = Math.ceil((firstDayOffset + dayCount) / 7) * 7;
    const weekdays = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    const cells = weekdays.map((day) => `<div class="calendar-weekday">${day}</div>`);

    for (let index = 0; index < cellCount; index += 1) {
        const dayNumber = index - firstDayOffset + 1;
        if (dayNumber < 1 || dayNumber > dayCount) {
            cells.push('<div class="calendar-day outside-month" aria-hidden="true"></div>');
            continue;
        }

        const date = toDateKey(new Date(year, month, dayNumber));
        const dayShifts = shifts.filter((shift) => shift.date === date);
        const shiftMarkup = dayShifts.map((shift) => {
            const overnight = shift.end <= shift.start;
            const note = shift.note ? `<span class="calendar-note">${escapeHtml(shift.note)}</span>` : '';
            return `<article class="calendar-shift">
                <strong>${escapeHtml(shift.start)}–${escapeHtml(shift.end)}${overnight ? ' (+1 Tag)' : ''}</strong>
                <span>${escapeHtml(getEmployeeName(shift.employeeId))}</span>${note}
                <button class="delete-button" type="button" data-delete-id="${escapeHtml(shift.id)}">Entfernen</button>
            </article>`;
        }).join('');
        cells.push(`<div class="calendar-day"><div class="calendar-date">${dayNumber}</div><div class="calendar-day-shifts">${shiftMarkup || '<span class="calendar-empty">Keine Dienste</span>'}</div></div>`);
    }

    document.querySelector('#shift-calendar').innerHTML = cells.join('');
    document.querySelector('#empty-state').hidden = shifts.length > 0;
}

/**
 * Berechnet die Besetzung für jeden Tag des angezeigten Monats.
 * Alle gespeicherten Dienste werden berücksichtigt, damit Nachtdienste vom
 * Vortag in die Folgetagsprüfung einfließen.
 * @returns {Array<object>} Tageswerte der Besetzungsprüfung.
 */
/**
 * Berechnet für jeden Kalendertag des angezeigten Monats die minutengenaue
 * Mindestbesetzung. Dienste, die am Vortag begonnen haben, werden durch die
 * zentrale Tagesberechnung ebenfalls berücksichtigt.
 * @returns {Array<object>} Besetzungsergebnis für jeden Tag des Monats.
 */
function calculateMonthCoverage() {
    const year = currentMonth.getFullYear();
    const month = currentMonth.getMonth();
    const results = [];
    for (let day = 1; day <= getDaysInMonth(year, month); day += 1) {
        const date = toDateKey(new Date(year, month, day));
        results.push({ date, ...calculateDayCoverage(date, state.shifts) });
    }
    return results;
}

/**
 * Stellt die Besetzungsprüfung als Monatskalender dar.
 * Tage mit nicht abgedeckten Minuten werden rot hervorgehoben und zeigen die
 * fehlende Zeit direkt in ihrer Tageszelle; vollständig besetzte Tage erscheinen
 * neutral als abgedeckt.
 * @param {Array<object>} results Minutengenaue Tagesergebnisse des Monats.
 * @returns {void}
 */
function renderCoverageCalendar(results) {
    const year = currentMonth.getFullYear();
    const month = currentMonth.getMonth();
    const firstDayOffset = (new Date(year, month, 1).getDay() + 6) % 7;
    const dayCount = getDaysInMonth(year, month);
    const cellCount = Math.ceil((firstDayOffset + dayCount) / 7) * 7;
    const weekdays = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    const cells = weekdays.map((day) => `<div class="calendar-weekday">${day}</div>`);
    const resultByDate = new Map(results.map((result) => [result.date, result]));

    for (let index = 0; index < cellCount; index += 1) {
        const dayNumber = index - firstDayOffset + 1;
        if (dayNumber < 1 || dayNumber > dayCount) {
            cells.push('<div class="calendar-day outside-month" aria-hidden="true"></div>');
            continue;
        }
        const date = toDateKey(new Date(year, month, dayNumber));
        const result = resultByDate.get(date);
        const hasGap = result && result.uncoveredMinutes > 0;
        const status = hasGap ? `Fehlen: ${formatHours(result.uncoveredMinutes)}` : '24 h abgedeckt';
        cells.push(`<div class="calendar-day coverage-day ${hasGap ? 'coverage-gap' : 'coverage-ok'}">
            <div class="calendar-date">${dayNumber}</div>
            <strong>${hasGap ? 'Besetzungslücke' : 'Abgedeckt'}</strong>
            <span>${status}</span>
        </div>`);
    }
    document.querySelector('#coverage-calendar').innerHTML = cells.join('');
}



/**
 * Berechnet für jeden Demomitarbeiter den monatlichen Soll-Richtwert,
 * die geplanten Dienststunden und die Differenz.
 *
 * Der Sollwert basiert auf 52 Wochen pro Jahr und 12 Monaten. Er ist ein
 * rechnerischer Richtwert für das Arbeitsmodell, keine rechtliche Abrechnung
 * oder Berücksichtigung von Feiertagen und individuellen Vertragsregeln.
 *
 * @returns {Array<object>} Stundenwerte für alle Mitarbeiter.
 */
function calculateEmployeeMonthSummary() {
    return EMPLOYEES.map((employee) => {
        let plannedMinutes = 0;
        for (const shift of getCurrentMonthShifts()) {
            if (shift.employeeId === employee.id) {
                plannedMinutes += calculateShiftDuration(shift.start, shift.end);
            }
        }

        const targetMinutes = employee.weeklyHours * 52 / 12 * 60;
        return {
            ...employee,
            targetMinutes,
            plannedMinutes,
            differenceMinutes: plannedMinutes - targetMinutes
        };
    });
}

/**
 * Formatiert eine Stundendifferenz mit explizitem Vorzeichen.
 *
 * @param {number} minutes Differenz in Minuten.
 * @returns {string} Vorzeichen und Stundenwert im deutschen Zahlenformat.
 */
function formatSignedHours(minutes) {
    const sign = minutes > 0 ? '+' : minutes < 0 ? '−' : '';
    return `${sign}${formatHours(Math.abs(minutes))}`;
}

/**
 * Rendert die Monatsstundenübersicht aller acht synthetischen Demomitarbeiter.
 *
 * @returns {void}
 */
function renderEmployeeHours() {
    const rows = calculateEmployeeMonthSummary();
    document.querySelector('#employee-hours-body').innerHTML = rows.map((employee) => {
        const differenceClass = employee.differenceMinutes < 0 ? 'gap' : 'covered';
        return `<tr>
            <td>${escapeHtml(employee.name)}</td>
            <td>${employee.weeklyHours} h/Woche</td>
            <td>${formatHours(employee.targetMinutes)}</td>
            <td>${formatHours(employee.plannedMinutes)}</td>
            <td class="${differenceClass}">${formatSignedHours(employee.differenceMinutes)}</td>
        </tr>`;
    }).join('');
}

/**
 * Aktualisiert die Besetzungsübersicht und die zugehörigen Monatskennzahlen.
 * @returns {void}
 */
function renderCoverage() {
    const results = calculateMonthCoverage();
    let gapDays = 0;
    let gapMinutes = 0;
    for (const result of results) {
        if (result.uncoveredMinutes > 0) {
            gapDays += 1;
            gapMinutes += result.uncoveredMinutes;
        }
    }
    document.querySelector('#summary-gaps').textContent = String(gapDays);
    document.querySelector('#summary-gap-hours').textContent = formatHours(gapMinutes);
    renderCoverageCalendar(results);
}

/**
 * Aktualisiert Monatsüberschrift, Anzahl der Dienste und geplante Gesamtstunden.
 * @returns {void}
 */
function renderSummary() {
    const shifts = getCurrentMonthShifts();
    let minutes = 0;
    for (const shift of shifts) minutes += calculateShiftDuration(shift.start, shift.end);
    document.querySelector('#summary-shifts').textContent = String(shifts.length);
    document.querySelector('#summary-hours').textContent = formatHours(minutes);
    document.querySelector('#month-heading').textContent = new Intl.DateTimeFormat('de-DE', {
        month: 'long', year: 'numeric'
    }).format(currentMonth);
}

/**
 * Rendert alle sichtbaren Bereiche neu.
 * @returns {void}
 */
function renderApp() {
    renderSummary();
    renderShiftCalendar();
    renderCoverage();
    renderEmployeeHours();
}

/**
 * Gibt eine Erfolgsmeldung oder einen Fehler unter dem Eingabeformular aus.
 * @param {string} message Anzuzeigender Text.
 * @param {boolean} isError True für eine Fehlermeldung.
 * @returns {void}
 */
function showFormMessage(message, isError = false) {
    const element = document.querySelector('#form-message');
    element.textContent = message;
    element.classList.toggle('error', isError);
}

/**
 * Prüft Formulareingaben und fügt einen neuen Dienst zu den Demodaten hinzu.
 * @param {SubmitEvent} event Absendeereignis des Formulars.
 * @returns {void}
 */
function handleShiftSubmit(event) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const shift = {
        id: `demo-${crypto.randomUUID()}`,
        date: String(data.get('date')),
        employeeId: String(data.get('employeeId')),
        start: String(data.get('start')),
        end: String(data.get('end')),
        note: String(data.get('note')).trim()
    };

    if (!isValidDateKey(shift.date)
        || !EMPLOYEES.some((employee) => employee.id === shift.employeeId)) {
        showFormMessage('Bitte ein gültiges Datum und einen Mitarbeiter auswählen.', true);
        return;
    }
    try {
        calculateShiftDuration(shift.start, shift.end);
    } catch (error) {
        showFormMessage(error.message, true);
        return;
    }

    // Ein Mitarbeiter darf nicht gleichzeitig in zwei Diensten eingetragen sein.
    const hasOverlap = state.shifts.some((existingShift) =>
        existingShift.employeeId === shift.employeeId && shiftsOverlap(existingShift, shift)
    );
    if (hasOverlap) {
        showFormMessage('Dieser Mitarbeiter ist zu dieser Zeit bereits eingeteilt.', true);
        return;
    }

    state.shifts.push(shift);
    saveState();
    currentMonth = new Date(`${shift.date}T00:00:00`);
    currentMonth.setDate(1);
    renderApp();
    showFormMessage('Der Demodienst wurde lokal eingetragen.');
    document.querySelector('#shift-note').value = '';
}

/**
 * Entfernt den angeklickten Dienst aus den lokalen Demodaten.
 * @param {MouseEvent} event Klickereignis aus der Dienstetabelle.
 * @returns {void}
 */
function handleDeleteShift(event) {
    const button = event.target.closest('[data-delete-id]');
    if (!button) return;
    const shiftId = button.dataset.deleteId;
    state.shifts = state.shifts.filter(keepOtherShifts);
    saveState();
    renderApp();

    /**
     * Behält alle Dienste außer dem ausgewählten Löschdatensatz.
     * @param {object} shift Zu prüfender Dienst.
     * @returns {boolean} True, wenn der Dienst erhalten bleibt.
     */
    function keepOtherShifts(shift) {
        return shift.id !== shiftId;
    }
}

/**
 * Wechselt den angezeigten Monat um die angegebene Anzahl Monate.
 * @param {number} offset Monatsverschiebung, beispielsweise -1 oder +1.
 * @returns {void}
 */
function changeMonth(offset) {
    currentMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + offset, 1);
    renderApp();
}

/**
 * Setzt den lokalen Browser-Datensatz auf die erfundenen Beispieldienste zurück.
 * @returns {void}
 */
function resetDemoData() {
    state = createInitialState();
    saveState();
    renderApp();
    showFormMessage('Die ursprünglichen Demodaten wurden wiederhergestellt.');
}

/**
 * Zeigt den vorherigen Monat an.
 * @returns {void}
 */
function showPreviousMonth() {
    changeMonth(-1);
}

/**
 * Zeigt den nächsten Monat an.
 * @returns {void}
 */
function showNextMonth() {
    changeMonth(1);
}



/**
 * Rendert die Mitgliederliste des angemeldeten Teams.
 *
 * @param {Array<object>} members Vom Backend gelieferte Mitglieder.
 * @returns {void}
 */
function renderTeamMembers(members) {
    document.querySelector('#team-members-body').innerHTML = members.map((member) => {
        const roles = member.roles.map((role) => role === 'team_lead' ? 'Teamleitung' : 'Mitarbeiter').join(', ');
        return `<tr>
            <td>${escapeHtml(member.display_name)}</td>
            <td>${escapeHtml(member.email)}</td>
            <td>${escapeHtml(roles)}</td>
            <td>${member.is_active ? 'Aktiv' : 'Deaktiviert'}</td>
        </tr>`;
    }).join('');
}

/**
 * Lädt die Teammitglieder vom Backend und zeigt Fehler in der Verwaltungsansicht.
 *
 * @param {number} teamId ID des Teams.
 * @returns {Promise<void>} Wird nach dem Rendern der Mitgliederliste abgeschlossen.
 */
async function loadTeamMembers(teamId) {
    const message = document.querySelector('#team-member-message');
    try {
        const members = await fetchTeamMembers(teamId);
        renderTeamMembers(members);
        message.textContent = `${members.length} Teammitglied(er) geladen.`;
        message.classList.remove('error');
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    }
}

/**
 * Legt über das Teamleiterformular ein neues Benutzerkonto an.
 *
 * @param {SubmitEvent} event Absendeereignis des Formulars.
 * @param {number} teamId ID des Teams, in dem das Konto angelegt wird.
 * @returns {Promise<void>} Wird nach Rückmeldung und Aktualisierung der Liste abgeschlossen.
 */
async function handleTeamMemberSubmit(event, teamId) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const submitButton = form.querySelector('button[type="submit"]');
    submitButton.disabled = true;

    try {
        await createTeamMember(teamId, {
            display_name: String(data.get('display_name')).trim(),
            email: String(data.get('email')).trim(),
            initial_password: String(data.get('initial_password')),
            also_team_lead: data.get('also_team_lead') === 'on'
        });
        form.reset();
        document.querySelector('#team-member-message').textContent =
            'Konto angelegt. Das Initialpasswort muss dem Mitarbeiter über einen getrennten sicheren Kanal mitgeteilt werden.';
        document.querySelector('#team-member-message').classList.remove('error');
        await loadTeamMembers(teamId);
    } catch (error) {
        const message = document.querySelector('#team-member-message');
        message.textContent = error.message;
        message.classList.add('error');
    } finally {
        submitButton.disabled = false;
    }
}

/**
 * Registriert alle Ereignisbehandler und rendert den initialen Zustand.
 * @returns {void}
 */
function initializeApplication(user) {
    document.querySelector('#shift-form').addEventListener('submit', handleShiftSubmit);
    document.querySelector('#shift-calendar').addEventListener('click', handleDeleteShift);
    document.querySelector('#previous-month').addEventListener('click', showPreviousMonth);
    document.querySelector('#next-month').addEventListener('click', showNextMonth);
    document.querySelector('#reset-demo').addEventListener('click', resetDemoData);
    document.querySelector('#shift-date').value = toDateKey(new Date());

    // Die Kontenverwaltung wird nur für Benutzer mit Teamleiterrolle eingeblendet.
    const leadTeam = user?.teams?.find((team) => team.roles.includes('team_lead'));
    if (leadTeam) {
        document.querySelector('#team-admin-panel').hidden = false;
        document.querySelector('#team-member-form').addEventListener('submit', (event) => {
            handleTeamMemberSubmit(event, leadTeam.id);
        });
        loadTeamMembers(leadTeam.id);
    }

    renderApp();
}

initializeAuth(initializeApplication);
