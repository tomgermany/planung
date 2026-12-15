import { createTeamMember, fetchTeamMembers, fetchTeamShifts, createTeamShift, deleteTeamShift, manageTeamMember, generateTeamPoolYear, fetchMonthPlanStatus, updateMonthPlanStatus, fetchFreeRequests, createFreeRequest, decideFreeRequest, fetchShiftSwaps, createShiftSwap, respondShiftSwap, applyShiftSwap, initializeAuth, fetchTeamSettings, saveTeamSettings, createTeam, fetchTeamScheduleModelStatus, saveTeamScheduleModel, createPoolShift, claimPoolShift, assignPoolShift, releasePoolShift, fetchTeamContractHours, saveTeamContractHours, fetchTeamAbsences, fetchManagedTeamAbsences, createTeamAbsence, updateTeamAbsence, deleteTeamAbsence, fetchNtfyNotifications, retryNtfyNotification, fetchTeamMobileDevices, manageTeamMobileDevice, fetchScheduleChanges, fetchPlanBackups, createPlanBackups, restorePlanBackups } from './auth.js?v=20261215-01';
import { calculateDayCoverage, calculateShiftDuration, compareShifts, isValidDateKey, shiftsOverlap, toDateKey, createShiftInterval } from './domain.js?v=20261205-8';

const STORAGE_KEY = 'dienstplanung-prototyp-v1';
const SHIFT_TYPES_KEY = 'dienstplanung-schichtarten-v1';
const HOURS_HISTORY_KEY = 'dienstplanung-sollstunden-historie-v1';
const CALENDAR_COLORS = [
    { value: '#3971B9', label: 'Blau' },
    { value: '#26856B', label: 'Grün' },
    { value: '#9A6B18', label: 'Ocker' },
    { value: '#8055A3', label: 'Violett' },
    { value: '#B65C32', label: 'Terrakotta' },
    { value: '#547A34', label: 'Oliv' },
    { value: '#A04468', label: 'Bordeaux' },
    { value: '#4D697D', label: 'Schiefer' }
];
const DEFAULT_SHIFT_TYPES = [
    { code: 'FD', name: 'Frühdienst', start: '06:00', end: '14:00' },
    { code: 'SD', name: 'Spätdienst', start: '14:00', end: '22:00' },
    { code: 'FD-WE', name: 'Frühdienst Wochenende', start: '06:00', end: '14:00' },
    { code: 'SD-WE', name: 'Spätdienst Wochenende', start: '14:00', end: '22:00' },
    { code: 'ND', name: 'Nachtdienst', start: '22:00', end: '06:00' },
    { code: 'ND-WE', name: 'Nachtdienst Wochenende', start: '22:00', end: '06:00' }
];
let shiftTypes = loadShiftTypes();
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
const WEEKDAY_LABELS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
// Der ausgewählte Monat wird auch über Seitenwechsel hinweg in der URL geführt.
// So öffnet die Verwaltung exakt denselben Monat wie die Dienstplanübersicht.
const requestedParameters = new URLSearchParams(window.location.search);
const requestedMonth = requestedParameters.get('month');
const requestedYear = requestedParameters.get('year');
const requestedMonthMatch = typeof requestedMonth === 'string'
    ? requestedMonth.match(/^(\d{4})-(0[1-9]|1[0-2])$/)
    : null;
const requestedYearMatch = typeof requestedYear === 'string' ? requestedYear.match(/^\d{4}$/) : null;
let currentMonth = requestedMonthMatch
    ? new Date(Number(requestedMonthMatch[1]), Number(requestedMonthMatch[2]) - 1, 1)
    : requestedYearMatch
        ? new Date(Number(requestedYearMatch[0]), 0, 1)
        : new Date();
currentMonth.setDate(1);
let state = { shifts: [] };
let activeTeamId = null;
let activeScheduleModel = null;
let canManageShifts = false;
let canRequestShiftSwap = false;
let isOwnScheduleView = false;
let currentUserId = null;
let teamMembers = [];
// In der Teamleitungsansicht werden nur ausdrücklich ausgewählte Mitarbeiter farbig dargestellt.
// Die Auswahl bleibt beim Monatswechsel und beim erneuten Rendern der Seite erhalten.
let highlightedEmployeeIds = new Set();
let teamAbsences = [];
let managedTeamAbsences = [];
let monthlyHoursHistory = [];
let monthPlanStatus = 'entwurf';
// Anteil der Nachtdienst-Bereitschaft, der laut Teamregel als Arbeitszeit angerechnet wird.
let nightShiftCreditPercent = 12.5;
let openFreeRequests = [];
let requestedFreeShiftIds = new Set();
let rejectedFreeRequests = [];
let employeeSwapOffers = [];
let teamSwapOffers = [];
let ntfyNotifications = [];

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
 * @returns {void}
 */
function saveState() {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
}

/**
 * Lädt die konfigurierten Dienstarten aus dem Browser oder verwendet die Vorgaben.
 * @returns {Array<{code:string,name:string,start:string,end:string}>} Dienstarten.
 */
function loadShiftTypes() {
    try {
        const raw = localStorage.getItem(SHIFT_TYPES_KEY);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (Array.isArray(parsed) && parsed.length) {
                // Die sechs vereinbarten Rotationsarten ersetzen gleichnamige alte Browserwerte.
                const custom = parsed.filter((item) => !DEFAULT_SHIFT_TYPES.some((base) => base.code === item.code)
                    && !['FW', 'SW', 'FE', 'SE', 'N1', 'N2', 'WD'].includes(item.code));
                return [...DEFAULT_SHIFT_TYPES.map((base) => ({ ...base })), ...custom];
            }
        }
    } catch (error) {
        console.warn('Dienstarten konnten nicht geladen werden.', error);
    }
    return DEFAULT_SHIFT_TYPES.map((type) => ({ ...type }));
}

/**
 * Speichert die Dienstarten lokal im Browser.
 * @returns {void}
 */
function saveShiftTypes() {
    localStorage.setItem(SHIFT_TYPES_KEY, JSON.stringify(shiftTypes));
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
function getEmployeeName(employeeId, shift = null) {
    const member = teamMembers.find((item) => String(item.id) === String(employeeId));
    if (member) return member.display_name;
    if (shift?.employeeName) return shift.employeeName;
    return EMPLOYEES.find((employee) => employee.id === employeeId)?.name ?? 'Unbekannt';
}

/**
 * Lädt die zeitlich gestaffelten monatlichen Sollstunden aus dem aktuellen Browser.
 * @returns {Array<{employeeId:string,effectiveMonth:string,monthlyHours:number}>} Historieneinträge.
 */
function loadMonthlyHoursHistory() {
    try {
        const raw = localStorage.getItem(HOURS_HISTORY_KEY);
        const parsed = raw ? JSON.parse(raw) : [];
        if (Array.isArray(parsed)) return parsed;
    } catch (error) {
        console.warn('Sollstunden-Historie konnte nicht geladen werden.', error);
    }
    return [];
}

/**
 * Liefert die für einen Mitarbeiter und Monat gültigen Vertragssollstunden.
 * Wochenstunden bleiben als Hundertstelstunden exakt und werden intern nicht gerundet.
 */
function getMonthlyContractHours(employee, monthKey) {
    const entries = monthlyHoursHistory
        .filter((entry) => String(entry.employeeId) === String(employee.id) && entry.effectiveMonth <= monthKey)
        .sort((a, b) => a.effectiveMonth.localeCompare(b.effectiveMonth));
    if (entries.length) {
        const entry = entries[entries.length - 1];
        if (entry.weeklyHundredths !== null && entry.weeklyHundredths !== undefined) {
            return Number(entry.weeklyHundredths) / 100 * 52 / 12;
        }
        if (entry.monthlyHundredths !== null && entry.monthlyHundredths !== undefined) {
            return Number(entry.monthlyHundredths) / 100;
        }
        if (entry.monthlyHours !== undefined) return Number(entry.monthlyHours);
    }
    return Number(employee.weeklyHours || 0) * 52 / 12;
}

/**
 * Lädt die teamweite Sollstundenhistorie aus MySQL.
 * Leere Datenbanken übernehmen passende alte Browserwerte einmalig; Demo-IDs werden ignoriert.
 */
async function loadTeamContractHours(teamId, allowLegacyImport = false) {
    let entries = await fetchTeamContractHours(teamId);
    if (allowLegacyImport) {
        const legacy = loadMonthlyHoursHistory();
        // Browserwerte aus der früheren Ein-Team-Version gehören ausschließlich zum bisherigen Hauptteam.
        const existingKeys = new Set(entries.map((entry) => `${entry.employeeId}:${entry.effectiveMonth}`));
        const teamEmployeeIds = new Set(teamMembers
            .filter((member) => member.roles.includes('employee'))
            .map((member) => String(member.id)));
        const validLegacy = legacy.filter((entry) =>
            /^\d+$/.test(String(entry.employeeId))
            && teamEmployeeIds.has(String(entry.employeeId))
            && /^\d{4}-(0[1-9]|1[0-2])$/.test(String(entry.effectiveMonth))
            && Number.isFinite(Number(entry.monthlyHours))
            && Number(entry.monthlyHours) > 0
            && Number(entry.monthlyHours) <= 300
            && !existingKeys.has(`${entry.employeeId}:${entry.effectiveMonth}`)
        );
        for (const entry of validLegacy) {
            await saveTeamContractHours(teamId, {
                employee_id: Number(entry.employeeId),
                effective_month: entry.effectiveMonth,
                weekly_hundredths: null,
                monthly_hundredths: Math.round(Number(entry.monthlyHours) * 100)
            });
        }
        if (validLegacy.length) entries = await fetchTeamContractHours(teamId);
        // Nur Einträge der Mitglieder dieses Hauptteams aus dem alten Browsercache entfernen.
        const remainingLegacy = legacy.filter((entry) => !teamEmployeeIds.has(String(entry.employeeId)));
        if (remainingLegacy.length) localStorage.setItem(HOURS_HISTORY_KEY, JSON.stringify(remainingLegacy));
        else localStorage.removeItem(HOURS_HISTORY_KEY);
    }
    monthlyHoursHistory = entries.map((entry) => ({
        employeeId: String(entry.employeeId),
        effectiveMonth: entry.effectiveMonth,
        weeklyHundredths: entry.weeklyHundredths === null ? null : Number(entry.weeklyHundredths),
        monthlyHundredths: entry.monthlyHundredths === null ? null : Number(entry.monthlyHundredths)
    }));
    renderMonthlyHoursHistory();
}

/** Formatiert Stunden ausschließlich für die Anzeige auf zwei Nachkommastellen. */
function formatContractHours(hours) {
    return Number(hours).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/**
 * Gibt den Monat der aktuell angezeigten Dienstplanansicht als YYYY-MM zurück.
 * @returns {string} Ausgewählter Monat.
 */
function getCurrentMonthKey() {
    return `${currentMonth.getFullYear()}-${String(currentMonth.getMonth() + 1).padStart(2, '0')}`;
}

/**
 * Hält die Navigationslinks auf den aktuell ausgewählten Monat synchron.
 * Dadurch bleibt die Monatsauswahl beim Wechsel zwischen Dienstplan und Verwaltung erhalten.
 * @returns {void}
 */
function updateMonthNavigationLinks() {
    const monthParameter = encodeURIComponent(getCurrentMonthKey());
    const teamParameter = activeTeamId ? `&team_id=${encodeURIComponent(activeTeamId)}` : '';
    const managementLink = document.querySelector('#management-link');
    if (managementLink) managementLink.href = `/verwaltung.php?month=${monthParameter}${teamParameter}`;

    const dashboardLink = document.querySelector('#dashboard-link');
    if (dashboardLink) {
        dashboardLink.href = document.body.classList.contains('monitoring-page')
            ? `/verwaltung.php?month=${monthParameter}${teamParameter}`
            : `/?month=${monthParameter}${teamParameter}`;
    }

    const monitoringLink = document.querySelector('#monitoring-link');
    if (monitoringLink) monitoringLink.href = `/monitoring.php?year=${currentMonth.getFullYear()}${teamParameter}`;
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
 * Liefert alle Dienste des aktuell gewählten Monats chronologisch sortiert.
 * @returns {Array<object>} Monatsdienste.
 */
function getCurrentMonthShifts() {
    const year = currentMonth.getFullYear();
    const month = String(currentMonth.getMonth() + 1).padStart(2, '0');
    return state.shifts.filter((shift) => shift.date.startsWith(`${year}-${month}`)).sort(compareShifts);
}

/**
 * Erzeugt die Kalendertage einschließlich der leeren Felder vor dem Monatsersten.
 * Die Woche beginnt entsprechend der deutschen Kalenderdarstellung am Montag.
 * @returns {Array<{date:string,day:number,inMonth:boolean}>} Zellen für das Monatsraster.
 */
function buildCalendarDays() {
    const year = currentMonth.getFullYear();
    const month = currentMonth.getMonth();
    const firstWeekday = (new Date(year, month, 1).getDay() + 6) % 7;
    const dayCount = getDaysInMonth(year, month);
    const cells = [];
    for (let index = 0; index < firstWeekday; index += 1) {
        cells.push({ date: '', day: 0, inMonth: false });
    }
    for (let day = 1; day <= dayCount; day += 1) {
        const date = toDateKey(new Date(year, month, day));
        cells.push({ date, day, inMonth: true });
    }
    while (cells.length % 7 !== 0) cells.push({ date: '', day: 0, inMonth: false });
    return cells;
}

/**
 * Rendert die Auswahl der Dienstarten anhand der Teamvorgaben.
 * @returns {void}
 */
function renderShiftTypeOptions() {
    const select = document.querySelector('#shift-type');
    const selected = select.value;
    select.innerHTML = '<option value="">Individuelle Uhrzeit</option>' + shiftTypes.map((type) =>
        `<option value="${escapeHtml(type.code)}">${escapeHtml(type.code)} – ${escapeHtml(type.name)} (${type.start}–${type.end})</option>`
    ).join('');
    if (shiftTypes.some((type) => type.code === selected)) select.value = selected;
}

/**
 * Zeigt eine gewählte Dienstart an und übernimmt deren Standardzeiten in das Formular.
 * Die Uhrzeiten bleiben anschließend manuell anpassbar.
 * @returns {void}
 */
function applySelectedShiftType() {
    const type = shiftTypes.find((item) => item.code === document.querySelector('#shift-type').value);
    if (!type) return;
    document.querySelector('#shift-start').value = type.start;
    document.querySelector('#shift-end').value = type.end;
}

/**
 * Rendert die separat pflegbare Liste der Dienstarten für die Teamleitung.
 * @returns {void}
 */
function renderShiftTypeAdmin() {
    document.querySelector('#shift-types-body').innerHTML = shiftTypes.map((type) => `<tr>
        <td><strong>${escapeHtml(type.code)}</strong></td>
        <td>${escapeHtml(type.name)}</td>
        <td>${type.start}–${type.end}</td>
        <td><button class="text-button" type="button" data-edit-type="${escapeHtml(type.code)}">Bearbeiten</button>
            <button class="text-button danger-text" type="button" data-delete-type="${escapeHtml(type.code)}">Löschen</button></td>
    </tr>`).join('');
}

/**
 * Speichert eine neue oder geänderte Dienstart und aktualisiert beide Auswahlbereiche.
 * @param {SubmitEvent} event Absendeereignis des Dienstartenformulars.
 * @returns {void}
 */
function handleShiftTypeSubmit(event) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const code = String(data.get('code')).trim().toUpperCase();
    const type = {
        code,
        name: String(data.get('name')).trim(),
        start: String(data.get('start')),
        end: String(data.get('end'))
    };
    if (!/^[A-Z0-9-]{2,5}$/.test(code) || !type.name || type.name.length > 60) {
        showTypeMessage('Bitte ein Kürzel aus 2–5 Buchstaben/Ziffern und eine Bezeichnung eingeben.', true);
        return;
    }
    try {
        calculateShiftDuration(type.start, type.end);
    } catch (error) {
        showTypeMessage(error.message, true);
        return;
    }
    const originalCode = String(data.get('originalCode'));
    if (shiftTypes.some((item) => item.code === code && item.code !== originalCode)) {
        showTypeMessage('Dieses Kürzel ist bereits vergeben.', true);
        return;
    }
    shiftTypes = shiftTypes.filter((item) => item.code !== originalCode);
    shiftTypes.push(type);
    shiftTypes.sort((a, b) => a.code.localeCompare(b.code));
    saveShiftTypes();
    renderShiftTypeOptions();
    renderShiftTypeAdmin();
    event.currentTarget.reset();
    document.querySelector('#shift-type-original').value = '';
    document.querySelector('#shift-type-code').readOnly = false;
    showTypeMessage('Dienstart wurde gespeichert.');
}

/**
 * Gibt eine Rückmeldung unter dem Dienstartenformular aus.
 * @param {string} message Anzuzeigender Text.
 * @param {boolean} isError True bei einer Fehlermeldung.
 * @returns {void}
 */
function showTypeMessage(message, isError = false) {
    const element = document.querySelector('#shift-type-message');
    element.textContent = message;
    element.classList.toggle('error', isError);
}

/**
 * Reagiert auf Bearbeiten- und Löschen-Aktionen in der Dienstartenliste.
 * Bestehende Dienste behalten ihre gespeicherten Uhrzeiten.
 * @param {MouseEvent} event Klick in der Dienstartenliste.
 * @returns {void}
 */
function handleShiftTypeAdminClick(event) {
    const editButton = event.target.closest('[data-edit-type]');
    const deleteButton = event.target.closest('[data-delete-type]');
    if (editButton) {
        const type = shiftTypes.find((item) => item.code === editButton.dataset.editType);
        if (!type) return;
        document.querySelector('#shift-type-original').value = type.code;
        document.querySelector('#shift-type-code').value = type.code;
        document.querySelector('#shift-type-name').value = type.name;
        document.querySelector('#shift-type-start').value = type.start;
        document.querySelector('#shift-type-end').value = type.end;
        document.querySelector('#shift-type-code').readOnly = true;
    } else if (deleteButton) {
        const code = deleteButton.dataset.deleteType;
        if (shiftTypes.length <= 1) {
            showTypeMessage('Mindestens eine Dienstart muss erhalten bleiben.', true);
            return;
        }
        shiftTypes = shiftTypes.filter((item) => item.code !== code);
        saveShiftTypes();
        renderShiftTypeOptions();
        renderShiftTypeAdmin();
        showTypeMessage('Dienstart wurde gelöscht. Bereits eingetragene Dienste bleiben unverändert.');
    }
}

/**
 * Maskiert Text nach den iCalendar-Regeln für Textwerte.
 * @param {string} value Ungeprüfter Text.
 * @returns {string} Sicherer iCalendar-Text.
 */
function escapeIcalText(value) {
    return String(value ?? '')
        .replaceAll('\\', '\\\\')
        .replaceAll(';', '\\;')
        .replaceAll(',', '\\,')
        .replaceAll(/\r?\n/g, '\\n');
}

/**
 * Bricht iCalendar-Zeilen auf maximal 75 UTF-8-Oktette um.
 * Fortsetzungszeilen beginnen normgerecht mit einem Leerzeichen.
 * @param {string} line Ungefaltete iCalendar-Zeile.
 * @returns {string} Gefaltete Zeile.
 */
function foldIcalLine(line) {
    const encoder = new TextEncoder();
    const parts = [];
    let current = '';
    let bytes = 0;
    for (const character of line) {
        const length = encoder.encode(character).length;
        if (bytes + length > 75 && current) {
            parts.push(current);
            current = ' ' + character;
            bytes = 1 + length;
        } else {
            current += character;
            bytes += length;
        }
    }
    parts.push(current);
    return parts.join('\r\n');
}

/**
 * Liefert ein Datum als YYYYMMDD für iCalendar.
 * @param {Date} date Datum.
 * @returns {string} Kompaktes Kalenderdatum.
 */
function toIcalDate(date) {
    return date.getFullYear().toString().padStart(4, '0')
        + String(date.getMonth() + 1).padStart(2, '0')
        + String(date.getDate()).padStart(2, '0');
}

/**
 * Erstellt aus den Diensten des angezeigten Monats eine iCalendar-Datei.
 * Teamleitungen exportieren alle Dienste; Beschäftigte exportieren nur eigene Dienste.
 * Nachtdienste werden als ein Termin mit Ende am Folgetag ausgegeben.
 * @returns {void}
 */
function exportCurrentMonthIcal() {
    if (!activeTeamId) return;

    const year = currentMonth.getFullYear();
    const monthIndex = currentMonth.getMonth();
    const monthStart = new Date(year, monthIndex, 1, 0, 0, 0);
    const monthEnd = new Date(year, monthIndex + 1, 1, 0, 0, 0);
    const personalOnly = !canManageShifts || isOwnScheduleView;

    // Ein Nachtdienst vom Vormonat wird berücksichtigt, wenn er in den angezeigten Monat hineinragt.
    const shifts = state.shifts.filter((shift) => {
        if (personalOnly && String(shift.employeeId) !== String(currentUserId)) return false;
        const interval = createShiftInterval(shift);
        return interval.start < monthEnd && interval.end > monthStart;
    }).sort(compareShifts);

    if (!shifts.length) {
        window.alert('Für den angezeigten Monat gibt es keine passenden Dienste zum Exportieren.');
        return;
    }

    const now = new Date();
    const stamp = now.toISOString().replaceAll('-', '').replaceAll(':', '').replace(/\.\d{3}Z$/, 'Z');
    const events = shifts.map((shift) => {
        const start = new Date(`${shift.date}T${shift.start}:00`);
        const end = new Date(start);
        const [endHour, endMinute] = shift.end.split(':').map(Number);
        end.setHours(endHour, endMinute, 0, 0);
        if (end <= start) end.setDate(end.getDate() + 1);

        const employeeName = shift.isPoolOpen ? 'Offener Dienst' : getEmployeeName(shift.employeeId, shift);
        const typeLabel = ['ND', 'ND-WE', 'N1', 'N2'].includes(shift.typeCode)
            ? (['ND', 'N1'].includes(shift.typeCode) ? 'ND – Nachtdienst' : 'ND-WE – Nachtdienst Wochenende')
            : [shift.typeCode, shift.typeName].filter(Boolean).join(' – ');
        const summary = [typeLabel || 'Dienst', employeeName].filter(Boolean).join(' · ');
        const description = [
            `Mitarbeiter: ${employeeName}`,
            typeLabel ? `Dienstart: ${typeLabel}` : '',
            `Uhrzeit: ${shift.start}–${shift.end}`,
            shift.note ? `Hinweis: ${shift.note}` : ''
        ].filter(Boolean).join('\n');

        return [
            'BEGIN:VEVENT',
            `UID:shift-${escapeIcalText(shift.id)}-team-${activeTeamId}@dienstplanung`,
            `DTSTAMP:${stamp}`,
            `DTSTART;TZID=Europe/Berlin:${toIcalDate(start)}T${shift.start.replace(':', '')}00`,
            `DTEND;TZID=Europe/Berlin:${toIcalDate(end)}T${String(end.getHours()).padStart(2, '0')}${String(end.getMinutes()).padStart(2, '0')}00`,
            `SUMMARY:${escapeIcalText(summary)}`,
            `DESCRIPTION:${escapeIcalText(description)}`,
            'END:VEVENT'
        ].join('\r\n');
    });

    // Die Zeitzonenregeln sorgen dafür, dass Termine auch bei Sommer-/Winterzeitwechsel korrekt bleiben.
    const calendar = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Dienstplanung//Teamkalender//DE',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'BEGIN:VTIMEZONE',
        'TZID:Europe/Berlin',
        'X-LIC-LOCATION:Europe/Berlin',
        'BEGIN:DAYLIGHT',
        'TZOFFSETFROM:+0100',
        'TZOFFSETTO:+0200',
        'TZNAME:CEST',
        'DTSTART:19700329T020000',
        'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU',
        'END:DAYLIGHT',
        'BEGIN:STANDARD',
        'TZOFFSETFROM:+0200',
        'TZOFFSETTO:+0100',
        'TZNAME:CET',
        'DTSTART:19701025T030000',
        'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU',
        'END:STANDARD',
        'END:VTIMEZONE',
        ...events,
        'END:VCALENDAR'
    ].map(foldIcalLine).join('\r\n') + '\r\n';

    const blob = new Blob([calendar], { type: 'text/calendar;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `dienstplan-${personalOnly ? 'persoenlich-' : 'team-'}${getCurrentMonthKey()}`.concat('.ics');
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/**
 * Rendert die Wochentagsköpfe und Tageszellen eines Monatskalenders.
 * @param {string} contentClass Zusätzliche Klasse für den Inhalt der Tageszellen.
 * @param {Function} renderCell Callback zur Darstellung eines Kalendertages.
 * @returns {string} Vollständiges Kalender-Markup.
 */
function renderCalendar(renderCell) {
    const weekdayHeader = WEEKDAY_LABELS.map((label) => `<div class="calendar-weekday">${label}</div>`).join('');
    const days = buildCalendarDays().map((cell) => {
        if (!cell.inMonth) return '<div class="calendar-day calendar-day-empty" aria-hidden="true"></div>';
        return renderCell(cell);
    }).join('');
    return `${weekdayHeader}${days}`;
}

/**
 * Rendert den sichtbaren Anteil eines Dienstes innerhalb eines Kalendertages.
 * Ein Nachtdienst bleibt ein Datensatz, wird aber an Mitternacht optisch geteilt.
 * @param {object} shift Ursprünglicher Dienstdatensatz.
 * @param {string} date Angezeigter Kalendertag.
 * @returns {string} HTML-Element für den Tagesanteil.
 */
function renderCalendarShift(shift, date) {
    const interval = createShiftInterval(shift);
    const dayStart = new Date(`${date}T00:00:00`);
    const dayEnd = new Date(dayStart);
    dayEnd.setDate(dayEnd.getDate() + 1);
    const visibleStart = new Date(Math.max(interval.start.getTime(), dayStart.getTime()));
    const visibleEnd = new Date(Math.min(interval.end.getTime(), dayEnd.getTime()));
    const timeLabel = (value) => `${String(value.getHours()).padStart(2, '0')}:${String(value.getMinutes()).padStart(2, '0')}`;
    const duration = Math.round((visibleEnd - visibleStart) / 60000);
    const continues = interval.start < dayStart;
    const note = shift.note && !continues && !['ND', 'ND-WE', 'N1', 'N2'].includes(shift.typeCode)
        ? `<span class="calendar-shift-note">${escapeHtml(shift.note)}</span>` : '';
    const isOwnShift = currentUserId !== null && String(shift.employeeId) === String(currentUserId);
    const employeeName = getEmployeeName(shift.employeeId, shift);
    // Teamleitungen sehen die Mitarbeiterfarben; Beschäftigte sehen fremde Dienste neutral grau.
    // Die Zuordnung erfolgt ausschließlich über CSS-Klassen, da die Content-Security-Policy
    // Inline-Style-Attribute absichtlich blockiert.
    const assignedMember = teamMembers.find((member) => String(member.id) === String(shift.employeeId));
    const rawEmployeeColor = assignedMember?.calendar_color || shift.employeeColor || '#3971B9';
    const colorIndex = CALENDAR_COLORS.findIndex((color) => color.value === rawEmployeeColor.toUpperCase());
    const colorClass = ` calendar-shift-color-${colorIndex >= 0 ? colorIndex + 1 : 1}`;
    // In der gemeinsamen Teamleitungsansicht steuert die Filterauswahl die Hervorhebung.
    // Nicht ausgewählte Mitarbeiter und auch die eigenen Dienste bleiben dort neutral grau.
    const isHighlighted = highlightedEmployeeIds.has(String(shift.employeeId));
    const shiftClass = shift.isPoolOpen
        ? ' calendar-shift-pool-open'
        : (canManageShifts && !isOwnScheduleView
            ? (isHighlighted ? ` calendar-shift-colored${colorClass}` : ' calendar-shift-neutral')
            : (isOwnShift ? ' calendar-shift-own' : ' calendar-shift-neutral'));
    const poolAssignAction = shift.isPoolOpen && canManageShifts && !isOwnScheduleView
        ? '<div class="pool-assign-controls"><select data-pool-assign-member="' + escapeHtml(shift.id) + '" aria-label="Mitarbeiter für offenen Dienst auswählen">'
            + '<option value="">Mitarbeiter auswählen</option>'
            + teamMembers.filter((member) => member.roles.includes('employee')).map((member) =>
                '<option value="' + escapeHtml(member.id) + '">' + escapeHtml(member.display_name) + '</option>'
            ).join('')
            + '</select><button class="pool-assign-button" type="button" data-pool-assign-id="' + escapeHtml(shift.id) + '">Zuweisen</button></div>'
        : '';
    const poolClaimAction = shift.isPoolOpen && !canManageShifts
        ? '<button class="pool-claim-button" type="button" data-claim-pool-id="' + escapeHtml(shift.id) + '">Dienst übernehmen</button>'
        : '';
    // Teamleitungen können eine Mitarbeiterübernahme jederzeit rückgängig machen.
    // Der Dienst bleibt dabei bestehen und wird wieder als offen markiert.
    const poolReleaseAction = activeScheduleModel === 'pool' && canManageShifts && !isOwnScheduleView
        && !shift.isPoolOpen && shift.employeeId !== 'pool'
        ? '<button class="pool-assign-button" type="button" data-pool-release-id="' + escapeHtml(shift.id) + '">Zuordnung aufheben</button>'
        : '';
    const alreadyRequested = requestedFreeShiftIds.has(String(shift.id));
    const lastRejection = rejectedFreeRequests.find((request) => String(request.shiftId) === String(shift.id));
    const freeAction = isOwnShift && (!canManageShifts || isOwnScheduleView)
        ? (alreadyRequested
            ? '<span class="free-request-submitted">Frei beantragt</span>'
            : `${lastRejection ? '<span class="free-request-rejected">Frei abgelehnt</span>' : ''}
                <button class="free-request-button" type="button" data-free-request-id="${escapeHtml(shift.id)}">Frei</button>`)
        : '';
    // Beschäftigte können zusätzlich jeden eigenen Dienst einem konkreten Dienst
    // eines Kollegen zum Tausch anbieten.
    const swapAction = isOwnShift && canRequestShiftSwap
        ? '<button class="shift-swap-button" type="button" data-swap-offer-id="' + escapeHtml(shift.id) + '">Tausch</button>'
        : '';
    // Offene Frei-Anträge werden direkt am betroffenen Dienst im Teamleitungskalender markiert.
    const hasOpenFreeRequest = canManageShifts && !isOwnScheduleView && shift.date === date && openFreeRequests.some(
        (request) => String(request.shiftId) === String(shift.id)
    );
    const requestMarker = hasOpenFreeRequest
        ? '<span class="calendar-open-request">Antrag</span>'
        : '';
    return `<div class="calendar-shift${shiftClass}"${isOwnShift ? ' aria-label="Dein Dienst"' : ''}>
        <div class="calendar-shift-time">${timeLabel(visibleStart)}–${timeLabel(visibleEnd)}${continues ? ' <span class="shift-next-day">Fortsetzung</span>' : ''}</div>
        <div class="calendar-shift-name">${shift.typeCode ? `<strong>${escapeHtml(shift.typeCode)}</strong> · ` : ''}${escapeHtml(employeeName)}${isOwnShift ? ' <strong class="own-shift-label">· Dein Dienst</strong>' : ''}</div>
        ${requestMarker}
        ${poolAssignAction}
        ${poolClaimAction}
        ${poolReleaseAction}
        ${note}
        ${freeAction}
        ${swapAction}
        ${canManageShifts && !isOwnScheduleView ? `<button class="calendar-delete" type="button" data-delete-id="${escapeHtml(shift.id)}" aria-label="Dienst von ${escapeHtml(getEmployeeName(shift.employeeId))} löschen">Dienst löschen</button>` : ''}
        ${!['ND', 'ND-WE', 'N1', 'N2'].includes(shift.typeCode) ? `<span class="calendar-shift-duration">${formatHours(duration)}</span>` : ''}
    </div>`;
}

/**
 * Ermittelt alle Dienstanteile, die einen bestimmten Kalendertag berühren.
 * @param {string} date Datum im Format YYYY-MM-DD.
 * @returns {Array<object>} Dienste, die an diesem Tag ganz oder teilweise stattfinden.
 */
function getShiftsForDate(date) {
    const dayStart = new Date(`${date}T00:00:00`);
    const dayEnd = new Date(dayStart);
    dayEnd.setDate(dayEnd.getDate() + 1);
    return state.shifts.filter((shift) => {
        const interval = createShiftInterval(shift);
        return interval.start < dayEnd && interval.end > dayStart;
    }).sort((a, b) => createShiftInterval(a).start - createShiftInterval(b).start);
}

/**
 * Berechnet die Dienstminuten innerhalb des aktuell angezeigten Monats.
 * Dabei werden Nachtdienste an der Monatsgrenze korrekt aufgeteilt.
 * @param {object} shift Dienstdatensatz.
 * @returns {number} Minuten des Dienstes innerhalb des Monats.
 */
function getCreditedShiftMinutesInRange(shift, rangeStart, rangeEnd) {
    const interval = createShiftInterval(shift);
    const start = Math.max(interval.start.getTime(), rangeStart.getTime());
    const end = Math.min(interval.end.getTime(), rangeEnd.getTime());
    const actualMinutes = Math.max(0, Math.round((end - start) / 60000));
    // Normale Dienste zählen vollständig; Nachtdienste nur mit dem konfigurierten Vergütungsanteil.
    const factor = ['ND', 'ND-WE', 'N1', 'N2'].includes(shift.typeCode) ? nightShiftCreditPercent / 100 : 1;
    return Math.round(actualMinutes * factor);
}

/** Berechnet die vergütungsrelevanten Minuten eines Dienstes im angezeigten Monat. */
function getShiftMinutesInCurrentMonth(shift) {
    const monthStart = new Date(currentMonth.getFullYear(), currentMonth.getMonth(), 1);
    const monthEnd = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + 1, 1);
    return getCreditedShiftMinutesInRange(shift, monthStart, monthEnd);
}

/**
 * Prüft, ob ein Mitarbeiter am angegebenen Kalendertag abwesend ist.
 * Diese Prüfung beeinflusst die Besetzungsanalyse, löscht aber keinen bestehenden Dienst.
 *
 * @param {string|number} employeeId Mitarbeiter-ID aus dem Dienst.
 * @param {string} date Kalendertag im Format YYYY-MM-DD.
 * @returns {boolean} True, wenn die Abwesenheit diesen Tag umfasst.
 */
function isEmployeeAbsentOnDate(employeeId, date) {
    return teamAbsences.some((absence) =>
        String(absence.employeeId) === String(employeeId)
        && absence.startDate <= date && absence.endDate >= date
    );
}

/** Liefert alle Abwesenheiten eines Kalendertages ohne vertrauliche Gründe. */
function getAbsencesForDate(date) {
    return teamAbsences.filter((absence) => absence.startDate <= date && absence.endDate >= date);
}

/** Rendert die Kalender-Markierung einer Abwesenheit ohne Grund oder interne Notiz. */
function renderCalendarAbsence(absence) {
    const colorIndex = CALENDAR_COLORS.findIndex((color) =>
        color.value === String(absence.employeeColor || '').toUpperCase()
    );
    const colorClass = ` calendar-absence-color-${colorIndex >= 0 ? colorIndex + 1 : 1}`;
    return `<div class="calendar-absence${colorClass}">
        <span class="calendar-absence-label">Abwesend:</span>
        <span>${escapeHtml(absence.employeeName)}</span>
    </div>`;
}

/**
 * Rendert den Monatskalender der geplanten Dienste.
 * Nachtdienste erscheinen ab Mitternacht zusätzlich am Folgetag.
 * @returns {void}
 */
/** Rendert die Mitarbeiter-Auswahl für die farbliche Hervorhebung im Teamleitungskalender. */
function renderEmployeeColorFilter() {
    const container = document.querySelector('#employee-color-filter');
    if (!container) return;
    const employees = teamMembers.filter((member) => member.roles.includes('employee'));
    const allSelected = employees.length > 0 && employees.every((member) => highlightedEmployeeIds.has(String(member.id)));
    container.innerHTML = `<label class="employee-color-filter-item employee-color-filter-all">
        <input type="checkbox" data-highlight-all ${allSelected ? 'checked' : ''}>
        <strong>Zeige Alle</strong>
    </label>` + employees.map((member) => `
        <label class="employee-color-filter-item">
            <input type="checkbox" data-highlight-employee="${escapeHtml(member.id)}" ${highlightedEmployeeIds.has(String(member.id)) ? 'checked' : ''}>
            <span>${escapeHtml(member.display_name)}</span>
        </label>`).join('');
}

/** Übernimmt die Filterauswahl und aktualisiert ausschließlich die Kalenderdarstellung. */
function handleEmployeeColorFilterChange(event) {
    const target = event.target;
    if (!(target instanceof HTMLInputElement)) return;
    const employees = teamMembers.filter((member) => member.roles.includes('employee'));
    if (target.matches('[data-highlight-all]')) {
        highlightedEmployeeIds = target.checked
            ? new Set(employees.map((member) => String(member.id)))
            : new Set();
    } else if (target.matches('[data-highlight-employee]')) {
        const employeeId = String(target.dataset.highlightEmployee);
        if (target.checked) highlightedEmployeeIds.add(employeeId);
        else highlightedEmployeeIds.delete(employeeId);
    } else {
        return;
    }
    renderEmployeeColorFilter();
    renderShiftCalendar();
}

function renderShiftCalendar() {
    document.querySelector('#shift-calendar').innerHTML = renderCalendar((cell) => {
        const shifts = getShiftsForDate(cell.date);
        const absences = getAbsencesForDate(cell.date);
        return `<div class="calendar-day">
            <div class="calendar-day-heading"><span class="calendar-day-number">${cell.day}</span><span class="calendar-day-count">${shifts.length ? `${shifts.length} Dienst(e)` : ''}</span></div>
            <div class="calendar-day-content">${absences.map(renderCalendarAbsence).join('')}${shifts.length ? shifts.map((shift) => renderCalendarShift(shift, cell.date)).join('') : '<span class="calendar-no-shifts">Keine Dienste</span>'}</div>
        </div>`;
    });
}

/**
 * Ermittelt die nicht besetzten Zeitabschnitte eines Kalendertages minutengenau.
 * Nachtdienste vom Vortag und in den Folgetag reichende Dienste werden berücksichtigt.
 * @param {string} date Datum im Format YYYY-MM-DD.
 * @returns {Array<{start:number,end:number}>} Fehlende Zeitintervalle in Tagesminuten.
 */
function calculateGapRanges(date) {
    const dayStart = new Date(`${date}T00:00:00`);
    const dayEnd = new Date(dayStart);
    dayEnd.setDate(dayEnd.getDate() + 1);
    // Ein offener Pooldienst ist noch keine Besetzung und darf die Lückenprüfung nicht schließen.
    const intervals = state.shifts.filter((shift) => !shift.isPoolOpen && !isEmployeeAbsentOnDate(shift.employeeId, date)).map(createShiftInterval)
        .filter((interval) => interval.start < dayEnd && interval.end > dayStart);
    const gaps = [];
    let gapStart = null;

    for (let minute = 0; minute <= 1440; minute += 1) {
        const instant = dayStart.getTime() + minute * 60_000;
        const covered = minute < 1440 && intervals.some((interval) =>
            interval.start.getTime() <= instant && interval.end.getTime() > instant
        );
        if (!covered && gapStart === null && minute < 1440) gapStart = minute;
        if ((covered || minute === 1440) && gapStart !== null) {
            gaps.push({ start: gapStart, end: minute });
            gapStart = null;
        }
    }
    return gaps;
}

/**
 * Formatiert Tagesminuten als Uhrzeit.
 * @param {number} minute Minuten seit Mitternacht.
 * @returns {string} Uhrzeit HH:MM.
 */
function formatMinuteTime(minute) {
    const hours = Math.floor(minute / 60);
    const minutes = minute % 60;
    return `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`;
}

/**
 * Berechnet die Besetzung für jeden Tag des angezeigten Monats.
 * @returns {Array<object>} Tageswerte der Besetzungsprüfung.
 */
function calculateMonthCoverage() {
    const year = currentMonth.getFullYear();
    const month = currentMonth.getMonth();
    const results = [];
    for (let day = 1; day <= getDaysInMonth(year, month); day += 1) {
        const date = toDateKey(new Date(year, month, day));
        const availableShifts = state.shifts.filter((shift) => !shift.isPoolOpen && !isEmployeeAbsentOnDate(shift.employeeId, date));
        results.push({ date, ...calculateDayCoverage(date, availableShifts), gaps: calculateGapRanges(date) });
    }
    return results;
}

/**
 * Rendert den Besetzungskalender. Tage mit fehlender Zeit erhalten eine rote Markierung.
 * Die Tageszelle nennt sowohl die fehlenden Stunden als auch die konkreten Zeiträume.
 * @returns {void}
 */
function renderCoverageCalendar() {
    const results = new Map(calculateMonthCoverage().map((result) => [result.date, result]));
    document.querySelector('#coverage-calendar').innerHTML = renderCalendar((cell) => {
        const result = results.get(cell.date);
        const dayStart = new Date(`${cell.date}T00:00:00`);
        const dayEnd = new Date(dayStart);
        dayEnd.setDate(dayEnd.getDate() + 1);
        const conflicts = state.shifts.filter((shift) => {
            const interval = createShiftInterval(shift);
            return !shift.isPoolOpen && interval.start < dayEnd && interval.end > dayStart
                && isEmployeeAbsentOnDate(shift.employeeId, cell.date);
        });
        const hasGap = result.uncoveredMinutes > 0;
        const ranges = result.gaps.map((gap) =>
            `${formatMinuteTime(gap.start)}–${formatMinuteTime(gap.end)}`
        ).join(', ');
        const detail = (hasGap
            ? `<strong class="coverage-gap-hours">Fehlen: ${formatHours(result.uncoveredMinutes)}</strong><span class="coverage-gap-times">${escapeHtml(ranges)}</span>`
            : '<strong class="coverage-ok">24 h besetzt</strong>')
            + (conflicts.length ? `<span class="coverage-absence-conflict">Abwesenheitskonflikt: ${escapeHtml([...new Set(conflicts.map((shift) => getEmployeeName(shift.employeeId, shift)))].join(', '))}</span>` : '');
        return `<div class="calendar-day coverage-day ${hasGap || conflicts.length ? 'has-gap' : 'is-covered'}">
            <div class="calendar-day-heading"><span class="calendar-day-number">${cell.day}</span></div>
            <div class="coverage-day-detail">${detail}</div>
        </div>`;
    });
}

/**
 * Ermittelt die höchste Wochenarbeitszeit eines Mitarbeiters in den Wochen,
 * die den ausgewählten Monat berühren. Dienste werden an Wochen- und
 * Monatsgrenzen minutengenau aufgeteilt; die Kalenderwoche beginnt am Montag.
 * @param {string} employeeId Technische Mitarbeiter-ID.
 * @returns {{minutes:number,weekStart:string}} Höchste Wochenzeit und Wochenbeginn.
 */
function getMaximumEmployeeWeek(employeeId) {
    const monthStart = new Date(currentMonth.getFullYear(), currentMonth.getMonth(), 1);
    const monthEnd = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + 1, 1);
    const weeklyMinutes = new Map();

    for (const shift of state.shifts) {
        if (shift.employeeId !== employeeId) continue;
        const interval = createShiftInterval(shift);
        const firstWeek = new Date(interval.start);
        firstWeek.setHours(0, 0, 0, 0);
        firstWeek.setDate(firstWeek.getDate() - ((firstWeek.getDay() + 6) % 7));

        for (let weekStart = new Date(firstWeek); weekStart < interval.end; weekStart.setDate(weekStart.getDate() + 7)) {
            const weekEnd = new Date(weekStart);
            weekEnd.setDate(weekEnd.getDate() + 7);
            // Nur Wochen berücksichtigen, die mindestens einen Tag im gewählten Monat haben.
            if (weekStart >= monthEnd || weekEnd <= monthStart) continue;
            // Die zentrale Hilfsfunktion begrenzt den Dienst auf diese Kalenderwoche.
            const key = toDateKey(weekStart);
            const creditedMinutes = getCreditedShiftMinutesInRange(shift, weekStart, weekEnd);
            weeklyMinutes.set(key, (weeklyMinutes.get(key) ?? 0) + creditedMinutes);
        }
    }

    let maximum = { minutes: 0, weekStart: '' };
    for (const [weekStart, minutes] of weeklyMinutes) {
        if (minutes > maximum.minutes) maximum = { minutes, weekStart };
    }
    return maximum;
}

/**
 * Berechnet Monatsstunden und Wochenkontrolle für alle Demomitarbeiter.
 * Die Monatsdifferenz allein kann eine starke Überlastung in einer Einzelwoche
 * verdecken; deshalb wird zusätzlich die stärkste Kalenderwoche ausgewiesen.
 * @returns {Array<object>} Stundenwerte und Wochenprüfung für alle Mitarbeiter.
 */
function calculateEmployeeMonthSummary() {
    // Die Stundenübersicht arbeitet mit den echten Konten des Teams statt alten Demo-IDs.
    const employees = teamMembers.map((member) => ({ id: String(member.id), name: member.display_name, weeklyHours: 0 }));
    return employees.map((employee) => {
        let plannedMinutes = 0;
        const shiftCounts = { early: 0, late: 0, night: 0 };

        for (const shift of state.shifts) {
            if (shift.employeeId !== employee.id) continue;

            plannedMinutes += getShiftMinutesInCurrentMonth(shift);

            // Die Dienstanzahl richtet sich nach dem Startdatum des Dienstes.
            // Ein Nachtdienst, der am Monatsende beginnt, wird somit genau einmal gezählt.
            if (!String(shift.date || '').startsWith(getCurrentMonthKey())) continue;

            const typeCode = String(shift.typeCode || '').toUpperCase();
            const typeName = String(shift.typeName || '').toLocaleLowerCase('de-DE');

            // Wochenendvarianten und ältere Rotationskürzel werden derselben Dienstgruppe zugeordnet.
            if (['FD', 'FD-WE', 'FW', 'FE'].includes(typeCode) || typeName.includes('früh')) {
                shiftCounts.early += 1;
            } else if (['SD', 'SD-WE', 'SW', 'SE'].includes(typeCode) || typeName.includes('spät')) {
                shiftCounts.late += 1;
            } else if (['ND', 'ND-WE', 'N1', 'N2'].includes(typeCode) || typeName.includes('nacht')) {
                shiftCounts.night += 1;
            }
        }
        const monthlyHours = getMonthlyContractHours(employee, getCurrentMonthKey());
        const targetMinutes = monthlyHours * 60;
        const maximumWeek = getMaximumEmployeeWeek(employee.id);
        // Die Wochenprüfung leitet ein durchschnittliches Wochensoll aus dem Monatssoll ab.
        const weeklyTargetMinutes = monthlyHours * 12 / 52 * 60;
        return {
            ...employee,
            monthlyHours,
            targetMinutes,
            plannedMinutes,
            earlyShiftCount: shiftCounts.early,
            lateShiftCount: shiftCounts.late,
            nightShiftCount: shiftCounts.night,
            differenceMinutes: plannedMinutes - targetMinutes,
            maximumWeekMinutes: maximumWeek.minutes,
            maximumWeekStart: maximumWeek.weekStart,
            weeklyDifferenceMinutes: maximumWeek.minutes - weeklyTargetMinutes
        };
    });
}

/**
 * Formatiert eine Stundendifferenz mit explizitem Vorzeichen.
 * @param {number} minutes Differenz in Minuten.
 * @returns {string} Vorzeichen und Stundenwert im deutschen Zahlenformat.
 */
function formatSignedHours(minutes) {
    const sign = minutes > 0 ? '+' : minutes < 0 ? '−' : '';
    return `${sign}${formatHours(Math.abs(minutes))}`;
}

/**
 * Rendert die Monatsstundenübersicht der aktiven Teamkonten.
 * @returns {void}
 */
function renderEmployeeHours() {
    const rows = calculateEmployeeMonthSummary();
    document.querySelector('#employee-hours-body').innerHTML = rows.map((employee) => {
        const differenceClass = employee.differenceMinutes < 0 ? 'gap' : 'covered';
        const weeklyOverload = employee.weeklyDifferenceMinutes > 0;
        const weekLabel = employee.maximumWeekStart
            ? `KW ab ${formatDate(employee.maximumWeekStart)}`
            : 'Keine Dienste';
        const weeklyClass = weeklyOverload ? 'gap weekly-overload' : 'covered';
        return `<tr>
            <td>${escapeHtml(employee.name)}</td><td>${employee.monthlyHours > 0 ? (employee.monthlyHours * 12 / 52).toLocaleString('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' h/Woche' : 'Nicht hinterlegt'}</td>
            <td>${employee.monthlyHours > 0 ? formatHours(employee.targetMinutes) : 'Nicht hinterlegt'}</td><td>${formatHours(employee.plannedMinutes)}</td>
            <td>${employee.earlyShiftCount}</td><td>${employee.lateShiftCount}</td><td>${employee.nightShiftCount}</td>
            <td class="${employee.monthlyHours > 0 ? differenceClass : ''}">${employee.monthlyHours > 0 ? formatSignedHours(employee.differenceMinutes) : '–'}</td>
            <td class="${employee.monthlyHours > 0 ? weeklyClass : ''}"><strong>${formatHours(employee.maximumWeekMinutes)}</strong><small>${escapeHtml(weekLabel)} · ${employee.monthlyHours > 0 ? (weeklyOverload ? `+${formatHours(employee.weeklyDifferenceMinutes)} über Soll` : 'Wochen-Soll eingehalten') : 'Sollstunden noch nicht hinterlegt'}</small></td>
        </tr>`;
    }).join('');
    renderMonthlyHoursHistory();
}

/**
 * Erstellt einen leeren Zähler für eine Quartals- oder Jahressumme.
 * Jeder Dienst zählt als eine Belastungseinheit – unabhängig von seiner
 * arbeitszeitlichen Anrechnung. Für die Dienststatistik zählt der Starttag:
 * Samstag und Sonntag gelten als Wochenendtage.
 * @returns {object} Zähler für Tag- und Wochenenddienste.
 */
function createMonitoringCounter() {
    return {
        weekday: { total: 0, early: 0, late: 0, night: 0 },
        weekend: { total: 0, early: 0, late: 0, night: 0 }
    };
}

/**
 * Ordnet einen Dienst anhand seines Kürzels oder Namens einer Dienstart zu.
 * Unbekannte Sonderdienste fließen in die Gesamtsumme und werden als Sonstige gezeigt.
 * @param {object} shift Gespeicherter Dienst.
 * @returns {'early'|'late'|'night'|null} Erkannte Dienstart.
 */
function getMonitoringShiftKind(shift) {
    const code = String(shift.typeCode ?? shift.type_code ?? '').toUpperCase();
    const name = String(shift.typeName ?? shift.type_name ?? '').toLocaleLowerCase('de-DE');

    if (['FD', 'FD-WE', 'FW', 'FE'].includes(code) || name.includes('früh')) return 'early';
    if (['SD', 'SD-WE', 'SW', 'SE'].includes(code) || name.includes('spät')) return 'late';
    if (['ND', 'ND-WE', 'N1', 'N2'].includes(code) || name.includes('nacht')) return 'night';
    return null;
}

/**
 * Ordnet einen Dienst dem gesetzlichen Wochenend-Prüffenster zu.
 * Für ein freies Wochenende zählen ausschließlich Samstag und Sonntag:
 * Dienste am Samstag bzw. Sonntag belegen den jeweiligen Tag; ein
 * Freitags-Nachtdienst zählt zusätzlich als Samstagsbelegung, weil er
 * in den Samstag hineinreicht. Freitags-Früh-/Spätdienste bleiben unberücksichtigt.
 * @param {object} shift Gespeicherter Dienst.
 * @returns {{saturdayKey:string,weekendDay:number}|null} Wochenendtag oder null.
 */
function getMonitoringWeekendAssignment(shift) {
    const date = new Date(shift.date + 'T12:00:00');
    const day = date.getDay();
    const isNight = getMonitoringShiftKind(shift) === 'night';

    // Freitag-Nacht reicht bis Samstagmorgen und verhindert damit ein freies Wochenende.
    if (day === 5 && isNight) {
        date.setDate(date.getDate() + 1);
        return { saturdayKey: toDateKey(date), weekendDay: 6 };
    }
    if (day === 6) {
        // Ein Samstags-ND reicht bis Sonntagmorgen und belegt damit auch den Sonntag.
        return { saturdayKey: toDateKey(date), weekendDay: 6, alsoSunday: isNight };
    }
    if (day === 0) {
        date.setDate(date.getDate() - 1);
        return { saturdayKey: toDateKey(date), weekendDay: 0 };
    }
    return null;
}

/**
 * Zählt gesetzlich freie Wochenenden in einem Kalenderzeitraum.
 * Gezählt werden ausschließlich Samstag und Sonntag. Ein Wochenende ist vollständig
 * frei, wenn an keinem der beiden Tage ein Dienst beginnt bzw. ein Freitags-ND
 * in den Samstag hineinreicht. Teilweise frei bedeutet: genau einer der beiden Tage
 * ist dienstfrei.
 * @param {Map} weekendDays Gemerkte Einsatztage je Samstag.
 * @param {number} year Kalenderjahr.
 * @param {number|null} quarterIndex Quartal 0–3 oder null für das Gesamtjahr.
 * @returns {{free:number,partlyFree:number,worked:number,total:number}} Wochenendbilanz.
 */
function getMonitoringWeekendSummary(weekendDays, year, quarterIndex = null) {
    const periodStart = quarterIndex === null
        ? new Date(year, 0, 1)
        : new Date(year, quarterIndex * 3, 1);
    const periodEnd = quarterIndex === null
        ? new Date(year, 11, 31)
        : new Date(year, quarterIndex * 3 + 3, 0);
    const saturday = new Date(periodStart);
    while (saturday.getDay() !== 6) saturday.setDate(saturday.getDate() + 1);

    let free = 0;
    let partlyFree = 0;
    let worked = 0;
    let total = 0;
    for (let date = saturday; date <= periodEnd; date.setDate(date.getDate() + 7)) {
        const key = toDateKey(date);
        const days = weekendDays.get(key);
        total += 1;
        if (!days) {
            free += 1;
        } else if (!days.saturday || !days.sunday) {
            partlyFree += 1;
            worked += 1;
        } else {
            worked += 1;
        }
    }

    // Die gesetzliche Sonntagsruhe wird unabhängig davon gezählt, ob der Samstag frei war.
    // Für jeden Sonntag wird geprüft, ob an diesem Sonntag ein Dienst beginnt.
    let freeSundays = 0;
    const sunday = new Date(periodStart);
    while (sunday.getDay() !== 0) sunday.setDate(sunday.getDate() + 1);
    for (let date = sunday; date <= periodEnd; date.setDate(date.getDate() + 7)) {
        const saturdayDate = new Date(date);
        saturdayDate.setDate(saturdayDate.getDate() - 1);
        const days = weekendDays.get(toDateKey(saturdayDate));
        if (!days || !days.sunday) freeSundays += 1;
    }

    return { free, partlyFree, worked, total, freeSundays };
}

/**
 * Rendert eine kompakte Tabellenübersicht mit senkrechten Balken.
 * Die Balken werden als SVG-Geometrie erzeugt; es werden keine Inline-Styles benötigt.
 * @param {string} title Überschrift der Übersicht.
 * @param {Array<object>} employees Sortierte Mitarbeiter.
 * @param {Function} valueForEmployee Liefert den Balkenwert.
 * @param {Function|null} noteForEmployee Liefert einen optionalen Zusatzwert.
 * @returns {string} HTML der Balkentabelle.
 */
function renderMonitoringBarTable(title, employees, valueForEmployee, noteForEmployee = null) {
    const values = employees.map((employee) => valueForEmployee(employee));
    const maximum = Math.max(1, ...values);
    const cells = employees.map((employee, index) => {
        const value = values[index];
        const height = value > 0 ? Math.max(3, Math.round((value / maximum) * 78)) : 0;
        const y = 108 - height;
        const note = noteForEmployee ? noteForEmployee(employee) : '';
        const accessibleLabel = employee.name + ': ' + value + (note ? ', ' + note : '');
        return '<td><div class="monitoring-chart-cell">' +
            '<svg class="monitoring-bar-chart" viewBox="0 0 70 124" role="img" aria-label="' + escapeHtml(accessibleLabel) + '">' +
            '<text class="monitoring-bar-value" x="35" y="16">' + value + '</text>' +
            '<line class="monitoring-bar-baseline" x1="10" y1="109" x2="60" y2="109"></line>' +
            '<rect class="monitoring-bar" x="22" y="' + y + '" width="26" height="' + height + '" rx="3"></rect>' +
            '</svg>' +
            (note ? '<small class="monitoring-chart-note">' + escapeHtml(note) + '</small>' : '') +
            '</div></td>';
    }).join('');

    return '<section class="monitoring-chart-section">' +
        '<h3>' + escapeHtml(title) + '</h3>' +
        '<div class="table-wrap"><table class="monitoring-chart-table"><thead><tr><th scope="col">Mitarbeiter</th>' +
        employees.map((employee) => '<th scope="col">' + escapeHtml(employee.name) + '</th>').join('') +
        '</tr></thead><tbody><tr><th scope="row">' + escapeHtml(title) + '</th>' + cells + '</tr></tbody></table></div>' +
        '</section>';
}

/**
 * Rendert die vierte Monitoringgrafik als Vergleich von Vertragsstunden und
 * proportional abgeleiteten Dienststunden pro Woche.
 *
 * Die Vertragsstunden werden aus dem Jahressoll zurückgerechnet. Dadurch werden
 * auch unterjährige Vertragsänderungen zeitanteilig berücksichtigt.
 * Die 168 Besetzungsstunden werden ausschließlich nach Vertragsanteilen verteilt;
 * die Nachtdienst-Anrechnung hat auf diese Verteilung keinen Einfluss.
 *
 * @param {Array<object>} employees Mitarbeiter mit totalTarget (Jahressoll in Stunden).
 * @returns {string} HTML der Vergleichsgrafik.
 */
function renderMonitoringWeeklyHoursChart(employees) {
    // Alle aktiven Schichtkräfte werden berücksichtigt – ausdrücklich auch die Teamleitung.
    // Die 168 Stunden entsprechen der gesamten 24/7-Besetzung (3 Dienste à 8 Stunden täglich).
    const rosterEmployees = employees;
    const totalContractHours = rosterEmployees.reduce((sum, employee) =>
        sum + Math.max(0, Number(employee.totalTarget || 0) / 52), 0);
    const rows = rosterEmployees.map((employee) => {
        const weeklyContractHours = Math.max(0, Number(employee.totalTarget || 0) / 52);
        const weeklyServiceHours = totalContractHours > 0
            ? weeklyContractHours / totalContractHours * 168
            : 0;
        return { ...employee, weeklyContractHours, weeklyServiceHours };
    });
    const maximum = Math.max(1, ...rows.flatMap((employee) =>
        [employee.weeklyContractHours, employee.weeklyServiceHours]));
    const cells = rows.map((employee) => {
        const contractHeight = employee.weeklyContractHours > 0
            ? Math.max(3, Math.round(employee.weeklyContractHours / maximum * 76)) : 0;
        const serviceHeight = employee.weeklyServiceHours > 0
            ? Math.max(3, Math.round(employee.weeklyServiceHours / maximum * 76)) : 0;
        const contractY = 108 - contractHeight;
        const serviceY = 108 - serviceHeight;
        const contractLabel = employee.weeklyContractHours.toLocaleString('de-DE', {
            minimumFractionDigits: 1, maximumFractionDigits: 1
        });
        const serviceLabel = employee.weeklyServiceHours.toLocaleString('de-DE', {
            minimumFractionDigits: 1, maximumFractionDigits: 1
        });
        return '<td><div class="monitoring-chart-cell">' +
            '<svg class="monitoring-bar-chart monitoring-hours-chart" viewBox="0 0 84 124" role="img" aria-label="' +
            escapeHtml(employee.name) + ': Vertrag ' + contractLabel + ' Stunden, Dienstanteil ' + serviceLabel + ' Stunden pro Woche">' +
            '<text class="monitoring-bar-value" x="42" y="16">' + serviceLabel + '</text>' +
            '<line class="monitoring-bar-baseline" x1="8" y1="109" x2="76" y2="109"></line>' +
            '<rect class="monitoring-bar monitoring-bar-contract" x="18" y="' + contractY + '" width="18" height="' + contractHeight + '" rx="3"></rect>' +
            '<rect class="monitoring-bar monitoring-bar-service" x="47" y="' + serviceY + '" width="18" height="' + serviceHeight + '" rx="3"></rect>' +
            '</svg>' +
            '<small class="monitoring-chart-note">' + contractLabel + ' h Vertrag<br>' + serviceLabel + ' h Dienst</small>' +
            '</div></td>';
    }).join('');
    const totalServiceHours = rows.reduce((sum, employee) => sum + employee.weeklyServiceHours, 0);
    return '<section class="monitoring-chart-section monitoring-weekly-hours-section">' +
        '<h3>Verteilung der Dienststunden pro Woche</h3>' +
        '<p class="monitoring-chart-intro">Vertragsanteil und daraus abgeleitete Dienststunden bei 168 Stunden Gesamtbesetzung.</p>' +
        '<div class="monitoring-chart-legend"><span class="monitoring-legend-contract">Vertragliche Wochenstunden</span>' +
        '<span class="monitoring-legend-service">Anteil an 168 Dienststunden</span></div>' +
        '<div class="table-wrap"><table class="monitoring-chart-table"><thead><tr><th scope="col">Mitarbeiter</th>' +
        rows.map((employee) => '<th scope="col">' + escapeHtml(employee.name) + '</th>').join('') +
        '</tr></thead><tbody><tr><th scope="row">Stunden / Woche</th>' + cells + '</tr></tbody></table></div>' +
        '<p class="monitoring-chart-footnote">Gesamt: ' +
        totalContractHours.toLocaleString('de-DE', { maximumFractionDigits: 1 }) +
        ' Vertragsstunden → ' + totalServiceHours.toLocaleString('de-DE', { maximumFractionDigits: 1 }) +
        ' Dienststunden pro Woche. Die Nachtdienst-Anrechnung verändert diese Verteilung nicht.</p>' +
        '</section>';
}

/**
 * Lädt und rendert die unveränderlichen Sicherungsversionen eines Teamjahres.
 */
async function loadPlanBackups(teamId, year) {
    const body = document.querySelector('#plan-backup-body');
    const message = document.querySelector('#plan-backup-message');
    if (!body || !message) return;
    body.innerHTML = '<tr><td colspan="6">Sicherungshistorie wird geladen …</td></tr>';
    try {
        const backups = await fetchPlanBackups(teamId, year);
        if (!Array.isArray(backups) || backups.length === 0) {
            body.innerHTML = '<tr><td colspan="6">Für dieses Jahr liegen noch keine Sicherungen vor.</td></tr>';
            updatePlanBackupRestoreButton();
            return;
        }
        body.innerHTML = backups.map((backup) => {
            const createdAt = String(backup.created_at ?? '').replace('T', ' ');
            const checksum = String(backup.snapshot_sha256 ?? '');
            return `<tr>
                <td><input type="checkbox" class="plan-backup-selection" data-backup-id="${escapeHtml(backup.id)}" data-backup-month="${escapeHtml(backup.month_key)}" aria-label="Sicherung ${escapeHtml(backup.month_key)} Version ${escapeHtml(backup.version_no)} auswählen"></td>
                <td>${escapeHtml(backup.month_key)}</td>
                <td>${escapeHtml(backup.version_no)}</td>
                <td>${escapeHtml(createdAt)}</td>
                <td>${escapeHtml(backup.actor_display_name || 'Unbekannt')}</td>
                <td title="${escapeHtml(checksum)}">${escapeHtml(checksum.slice(0, 16))}…</td>
            </tr>`;
        }).join('');
        body.querySelectorAll('.plan-backup-selection').forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) {
                    body.querySelectorAll('.plan-backup-selection').forEach((other) => {
                        if (other !== checkbox && other.dataset.backupMonth === checkbox.dataset.backupMonth) {
                            other.checked = false;
                        }
                    });
                }
                updatePlanBackupRestoreButton();
            });
        });
        updatePlanBackupRestoreButton();
        message.textContent = '';
        message.classList.remove('error');
    } catch (error) {
        body.innerHTML = '<tr><td colspan="6">Sicherungshistorie konnte nicht geladen werden.</td></tr>';
        message.textContent = error.message;
        message.classList.add('error');
    }
}

function updatePlanBackupRestoreButton() {
    const button = document.querySelector('#plan-backup-restore');
    const body = document.querySelector('#plan-backup-body');
    if (button && body) {
        button.disabled = body.querySelectorAll('.plan-backup-selection:checked').length === 0;
    }
}

async function handlePlanBackupCreate() {
    if (!activeTeamId) return;
    const year = Number(document.querySelector('#plan-backup-year')?.value);
    const button = document.querySelector('#plan-backup-create');
    const message = document.querySelector('#plan-backup-message');
    if (!Number.isInteger(year) || !button || !message) return;
    button.disabled = true;
    message.textContent = 'Fertige Monatspläne werden geprüft und gesichert …';
    message.classList.remove('error');
    try {
        const result = await createPlanBackups(activeTeamId, year);
        const summary = `Sicherung abgeschlossen: ${result.created} neue Version(en), ${result.unchanged} unveränderte Monat(e).`;
        await loadPlanBackups(activeTeamId, year);
        message.textContent = summary;
        message.classList.remove('error');
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    } finally {
        button.disabled = false;
    }
}

async function handlePlanBackupRestore() {
    if (!activeTeamId) return;
    const body = document.querySelector('#plan-backup-body');
    const button = document.querySelector('#plan-backup-restore');
    const message = document.querySelector('#plan-backup-message');
    const selected = Array.from(body?.querySelectorAll('.plan-backup-selection:checked') ?? []);
    if (selected.length === 0 || !button || !message) return;
    const backupIds = selected.map((checkbox) => Number(checkbox.dataset.backupId));
    const months = selected.map((checkbox) => checkbox.dataset.backupMonth).sort();
    const period = months.length === 1 ? months[0] : months[0] + ' bis ' + months[months.length - 1];
    if (!window.confirm(`Achtung: Die aktuellen Dienstpläne für ${period} werden durch die ausgewählten Sicherungsversionen ersetzt. Diese Aktion wird protokolliert und kann nicht automatisch rückgängig gemacht werden. Möchtest du fortfahren?`)) return;
    button.disabled = true;
    message.textContent = 'Ausgewählte Monatspläne werden wiederhergestellt …';
    message.classList.remove('error');
    try {
        const restored = await restorePlanBackups(activeTeamId, backupIds);
        const summary = `Wiederhergestellt: ${restored.months.join(', ')}. Die Aktion wurde im Audit-Protokoll dokumentiert.`;
        await loadPlanBackups(activeTeamId, Number(document.querySelector('#plan-backup-year').value));
        message.textContent = summary;
        message.classList.remove('error');
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    } finally {
        button.disabled = false;
        updatePlanBackupRestoreButton();
    }
}

/**
 * Lädt alle Monatsdienste eines Kalenderjahres und erstellt die drei bestehenden
 * Belastungsübersichten sowie die zusätzliche Vertrags-/Dienststundenverteilung.
 * Die Dienstbelastung zählt Dienste, während nur das Planungs-Stundenkonto
 * die konfigurierte Anrechnung für Nachtdienste berücksichtigt.
 * @param {number} teamId Team-ID.
 * @param {number} year Auszuwertendes Kalenderjahr.
 * @returns {Promise<void>}
 */
async function loadMonitoringData(teamId, year) {
    const dutyBody = document.querySelector('#monitoring-duty-body');
    const weekendBody = document.querySelector('#monitoring-weekend-body');
    const hoursBody = document.querySelector('#monitoring-hours-body');
    const charts = document.querySelector('#monitoring-charts');
    const message = document.querySelector('#monitoring-message');
    if (!dutyBody || !weekendBody || !hoursBody || !charts || !message) return;

    dutyBody.innerHTML = '<tr><td colspan="7">Auswertung wird geladen …</td></tr>';
    weekendBody.innerHTML = '<tr><td colspan="9">Auswertung wird geladen …</td></tr>';
    hoursBody.innerHTML = '<tr><td colspan="5">Auswertung wird geladen …</td></tr>';
    charts.innerHTML = '';
    message.textContent = 'Die zwölf Monatspläne werden geladen …';
    message.classList.remove('error');

    try {
        const yearShifts = [];
        for (let month = 1; month <= 12; month += 1) {
            const monthKey = year + '-' + String(month).padStart(2, '0');
            const monthlyShifts = await fetchTeamShifts(teamId, monthKey);
            yearShifts.push(...monthlyShifts);
        }

        const employees = new Map();
        teamMembers.forEach((member) => {
            if (member.is_active) {
                employees.set(String(member.id), {
                    id: String(member.id),
                    name: member.display_name,
                    // Die Teamleitung gehört nicht zur Verteilung der 168 regulären Besetzungsstunden.
                    isTeamLead: Array.isArray(member.roles) && member.roles.includes('team_lead'),
                    quarters: Array.from({ length: 4 }, () => createMonitoringCounter()),
                    total: createMonitoringCounter(),
                    weekendDays: new Map(),
                    quarterHours: [0, 0, 0, 0],
                    totalHours: 0
                });
            }
        });

        yearShifts.forEach((shift) => {
            if (!shift.date || !shift.date.startsWith(year + '-')) return;
            const employeeId = String(shift.employeeId ?? shift.employee_id ?? '');
            if (!employeeId) return;

            if (!employees.has(employeeId)) {
                employees.set(employeeId, {
                    id: employeeId,
                    name: shift.employeeName || 'Unbekannt',
                    isTeamLead: false,
                    quarters: Array.from({ length: 4 }, () => createMonitoringCounter()),
                    total: createMonitoringCounter(),
                    weekendDays: new Map(),
                    quarterHours: [0, 0, 0, 0],
                    totalHours: 0
                });
            }

            const month = Number(shift.date.slice(5, 7));
            const quarterIndex = Math.floor((month - 1) / 3);
            const dayOfWeek = new Date(shift.date + 'T12:00:00').getDay();
            const group = dayOfWeek === 0 || dayOfWeek === 6 ? 'weekend' : 'weekday';
            const kind = getMonitoringShiftKind(shift);
            const employee = employees.get(employeeId);

            [employee.quarters[quarterIndex], employee.total].forEach((counter) => {
                counter[group].total += 1;
                if (kind) counter[group][kind] += 1;
            });

            // Für die gesetzliche Wochenendbilanz zählen nur Samstag und Sonntag.
            // Ein Freitags-ND wird dem Samstag zugerechnet, weil er in diesen hineinreicht;
            // Freitags-Früh- und Spätdienste verändern die Zahl freier Wochenenden nicht.
            const weekendAssignment = getMonitoringWeekendAssignment(shift);
            if (weekendAssignment) {
                const { saturdayKey, weekendDay } = weekendAssignment;
                if (!employee.weekendDays.has(saturdayKey)) {
                    employee.weekendDays.set(saturdayKey, { saturday: false, sunday: false });
                }
                const weekend = employee.weekendDays.get(saturdayKey);
                if (weekendDay === 6) weekend.saturday = true;
                if (weekendDay === 0 || weekendAssignment.alsoSunday) weekend.sunday = true;
            }

            // Nur das Planungs-Stundenkonto nutzt die konfigurierte Nachtdienst-Anrechnung.
            // Ein Dienst über Mitternacht oder eine Quartalsgrenze wird zeitlich aufgeteilt.
            for (let quarter = 0; quarter < 4; quarter += 1) {
                const quarterStart = new Date(year, quarter * 3, 1);
                const quarterEnd = new Date(year, (quarter + 1) * 3, 1);
                employee.quarterHours[quarter] += getCreditedShiftMinutesInRange(shift, quarterStart, quarterEnd);
            }
            employee.totalHours = employee.quarterHours.reduce((sum, minutes) => sum + minutes, 0);
        });

        // Das Vertragssoll stammt aus der zentralen Vertragshistorie des Teams.
        // Eine Änderung gilt ab ihrem Gültigkeitsmonat bis zur nächsten Änderung.
        employees.forEach((employee) => {
            employee.quarterTargets = [0, 0, 0, 0];
            for (let month = 1; month <= 12; month += 1) {
                const quarterIndex = Math.floor((month - 1) / 3);
                const monthKey = year + '-' + String(month).padStart(2, '0');
                employee.quarterTargets[quarterIndex] += getMonthlyContractHours(
                    { id: employee.id, weeklyHours: 0 },
                    monthKey
                );
            }
            employee.totalTarget = employee.quarterTargets.reduce((sum, hours) => sum + hours, 0);
        });

        const rows = [...employees.values()].sort((a, b) => a.name.localeCompare(b.name, 'de'));
        if (!rows.length) {
            dutyBody.innerHTML = '<tr><td colspan="7">Keine aktiven Teammitglieder gefunden.</td></tr>';
            weekendBody.innerHTML = '<tr><td colspan="9">Keine aktiven Teammitglieder gefunden.</td></tr>';
            hoursBody.innerHTML = '<tr><td colspan="5">Keine aktiven Teammitglieder gefunden.</td></tr>';
            message.textContent = 'Keine Mitarbeiterkonten für ' + year + ' gefunden.';
            return;
        }

        // Die drei bestehenden Belastungsgrafiken bleiben inhaltlich unverändert.
        // Die vierte Grafik ergänzt den proportionalen Wochenstundenvergleich.
        // Der Vertragsanteil zeigt, welchen prozentualen Anteil jeder Mitarbeiter
        // an der gesamten vertraglichen Jahresarbeitszeit des Teams hat.
        const totalContractHours = rows.reduce((sum, employee) => sum + employee.totalTarget, 0);
        charts.innerHTML =
            renderMonitoringBarTable('Dienste gesamt', rows, (employee) =>
                employee.total.weekday.total + employee.total.weekend.total, (employee) => {
                    const share = totalContractHours > 0
                        ? (employee.totalTarget / totalContractHours) * 100
                        : 0;
                    return share.toLocaleString('de-DE', {
                        minimumFractionDigits: 1,
                        maximumFractionDigits: 1
                    }) + ' % Anteil am Gesamtvertrag';
                }) +
            renderMonitoringBarTable('Nachtdienste', rows, (employee) =>
                employee.total.weekday.night + employee.total.weekend.night) +
            renderMonitoringBarTable('Vollständig freie Wochenenden (Sa + So)', rows, (employee) =>
                getMonitoringWeekendSummary(employee.weekendDays, year).free, (employee) =>
                getMonitoringWeekendSummary(employee.weekendDays, year).freeSundays + ' freie Sonntage') +
            renderMonitoringWeeklyHoursChart(rows);

        const dutyRows = [];
        const weekendRows = [];
        const hoursRows = [];
        rows.forEach((employee) => {
            const periods = employee.quarters.map((counter, index) => ({
                label: (index + 1) + '. Quartal',
                counter,
                targetMinutes: employee.quarterTargets[index] * 60,
                actualMinutes: employee.quarterHours[index],
                weekendSummary: getMonitoringWeekendSummary(employee.weekendDays, year, index)
            }));
            periods.push({
                label: 'Jahressumme',
                counter: employee.total,
                targetMinutes: employee.totalTarget * 60,
                actualMinutes: employee.totalHours,
                weekendSummary: getMonitoringWeekendSummary(employee.weekendDays, year)
            });

            periods.forEach((period) => {
                const counter = period.counter;
                const weekdayTotal = counter.weekday.total;
                const weekendTotal = counter.weekend.total;
                const early = counter.weekday.early + counter.weekend.early;
                const late = counter.weekday.late + counter.weekend.late;
                const night = counter.weekday.night + counter.weekend.night;
                const other = weekdayTotal + weekendTotal - early - late - night;
                const total = weekdayTotal + weekendTotal;

                dutyRows.push('<tr' + (period.label === 'Jahressumme' ? ' class="monitoring-total-row"' : '') + '>' +
                    '<td>' + escapeHtml(employee.name) + '</td><td>' + period.label + '</td>' +
                    '<td>' + early + '</td><td>' + late + '</td><td>' + night + '</td><td>' + other + '</td><td><strong>' + total + '</strong></td></tr>');

                const weekendOther = weekendTotal - counter.weekend.early - counter.weekend.late - counter.weekend.night;
                weekendRows.push('<tr' + (period.label === 'Jahressumme' ? ' class="monitoring-total-row"' : '') + '>' +
                    '<td>' + escapeHtml(employee.name) + '</td><td>' + period.label + '</td>' +
                    '<td>' + counter.weekend.early + '</td><td>' + counter.weekend.late + '</td>' +
                    '<td>' + counter.weekend.night + '</td><td>' + weekendOther + '</td><td><strong>' + weekendTotal + '</strong></td>' +
                    '<td>' + period.weekendSummary.free + '</td><td>' + period.weekendSummary.freeSundays + '</td></tr>');

                const differenceMinutes = period.actualMinutes - period.targetMinutes;
                const differenceClass = period.targetMinutes > 0
                    ? (differenceMinutes > 0 ? 'gap' : 'covered')
                    : '';
                hoursRows.push('<tr' + (period.label === 'Jahressumme' ? ' class="monitoring-total-row"' : '') + '>' +
                    '<td>' + escapeHtml(employee.name) + '</td><td>' + period.label + '</td>' +
                    '<td>' + (period.targetMinutes > 0 ? formatHours(period.targetMinutes) : 'Nicht hinterlegt') + '</td>' +
                    '<td>' + formatHours(period.actualMinutes) + '</td>' +
                    '<td class="' + differenceClass + '">' + (period.targetMinutes > 0 ? formatSignedHours(differenceMinutes) : '–') + '</td></tr>');
            });
        });

        dutyBody.innerHTML = dutyRows.join('');
        weekendBody.innerHTML = weekendRows.join('');
        hoursBody.innerHTML = hoursRows.join('');

        const shiftCount = yearShifts.filter((shift) => shift.date && shift.date.startsWith(year + '-')).length;
        const hasTargets = rows.some((employee) => employee.totalTarget > 0);
        message.textContent = 'Auswertung ' + year + ': ' + rows.length + ' Mitarbeiterkonten und ' + shiftCount +
            ' Dienste berücksichtigt. Dienstbelastung zählt jeden Dienst einmal; die Nachtdienst-Anrechnung wirkt ausschließlich im Planungs-Stundenkonto. ' +
            (hasTargets
                ? 'Das Vertragssoll stammt aus der zentralen Vertragshistorie des Teams.'
                : 'Für dieses Jahr sind keine Vertragssollwerte hinterlegt.');
    } catch (error) {
        dutyBody.innerHTML = '<tr><td colspan="7">Die Monitoringdaten konnten nicht geladen werden.</td></tr>';
        weekendBody.innerHTML = '<tr><td colspan="9">Die Monitoringdaten konnten nicht geladen werden.</td></tr>';
        hoursBody.innerHTML = '<tr><td colspan="5">Die Monitoringdaten konnten nicht geladen werden.</td></tr>';
        charts.innerHTML = '';
        message.textContent = error.message;
        message.classList.add('error');
    }
}

/**
 * Rendert die gespeicherten Sollstundenänderungen chronologisch.
 * @returns {void}
 */
function renderMonthlyHoursHistory() {
    const body = document.querySelector('#monthly-hours-history-body');
    if (!body) return;
    const entries = [...monthlyHoursHistory].sort((a, b) =>
        b.effectiveMonth.localeCompare(a.effectiveMonth) || getEmployeeName(a.employeeId).localeCompare(getEmployeeName(b.employeeId))
    );
    body.innerHTML = entries.length ? entries.map((entry) => {
        const [year, month] = entry.effectiveMonth.split('-').map(Number);
        const label = new Intl.DateTimeFormat('de-DE', { month: 'long', year: 'numeric' }).format(new Date(year, month - 1, 1));
        const basis = entry.weeklyHundredths !== null && entry.weeklyHundredths !== undefined
            ? `${formatContractHours(Number(entry.weeklyHundredths) / 100)} h/Woche (Monatssoll: ${formatContractHours(Number(entry.weeklyHundredths) / 100 * 52 / 12)} h)`
            : `${formatContractHours(Number(entry.monthlyHundredths) / 100)} h/Monat`;
        return `<tr><td>${escapeHtml(getEmployeeName(entry.employeeId))}</td><td>${label}</td><td>${basis}</td></tr>`;
    }).join('') : '<tr><td colspan="3">Noch keine Änderungen hinterlegt.</td></tr>';
}

/**
 * Übernimmt eine neue monatliche Sollstundenvorgabe ab dem angegebenen Monat.
 * Ein bereits vorhandener Eintrag desselben Mitarbeiters und Monats wird ersetzt.
 * @param {SubmitEvent} event Absendeereignis des Sollstundenformulars.
 * @returns {void}
 */
async function handleMonthlyHoursSubmit(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const employeeId = String(data.get('employeeId'));
    const effectiveMonth = String(data.get('effectiveMonth'));
    const unit = String(data.get('hoursUnit'));
    const enteredHours = Number(String(data.get('hoursValue')).replace(',', '.'));
    const hundredths = Math.round(enteredHours * 100);
    if (!teamMembers.some((member) => String(member.id) === employeeId)
        || !/^\d{4}-(0[1-9]|1[0-2])$/.test(effectiveMonth)
        || !Number.isFinite(enteredHours) || hundredths < 1
        || (unit === 'weekly' && hundredths > 10000)
        || (unit === 'monthly' && hundredths > 30000)
        || !['weekly', 'monthly'].includes(unit)
        || Math.abs(enteredHours * 100 - hundredths) > 0.000001) {
        showMonthlyHoursMessage('Bitte einen gültigen Mitarbeiter, Monat und Stundenwert mit höchstens zwei Nachkommastellen eingeben.', true);
        return;
    }
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
        const saved = await saveTeamContractHours(activeTeamId, {
            employee_id: Number(employeeId),
            effective_month: effectiveMonth,
            weekly_hundredths: unit === 'weekly' ? hundredths : null,
            monthly_hundredths: unit === 'monthly' ? hundredths : null
        });
        monthlyHoursHistory = monthlyHoursHistory.filter((entry) =>
            !(String(entry.employeeId) === employeeId && entry.effectiveMonth === effectiveMonth)
        );
        monthlyHoursHistory.push({
            employeeId: String(saved.employeeId),
            effectiveMonth: saved.effectiveMonth,
            weeklyHundredths: saved.weeklyHundredths === null ? null : Number(saved.weeklyHundredths),
            monthlyHundredths: saved.monthlyHundredths === null ? null : Number(saved.monthlyHundredths)
        });
        renderApp();
        form.reset();
        document.querySelector('#hours-effective-month').value = getCurrentMonthKey();
        updateContractHoursInputLabel();
        showMonthlyHoursMessage('Sollstunden zentral gespeichert. Sie gelten ab dem gewählten Monat bis zur nächsten Änderung.');
    } catch (error) {
        showMonthlyHoursMessage(error.message, true);
    } finally {
        button.disabled = false;
    }
}

/** Aktualisiert Beschriftung und Wertebereich passend zur Stundenbasis. */
function updateContractHoursInputLabel() {
    const unit = document.querySelector('#hours-unit')?.value || 'monthly';
    const label = document.querySelector('#hours-value-label');
    const input = document.querySelector('#hours-value');
    if (!label || !input) return;
    label.textContent = unit === 'weekly' ? 'Vertragliche Wochenstunden' : 'Abweichendes monatliches Soll';
    input.placeholder = unit === 'weekly' ? 'z. B. 20,00' : 'z. B. 80,00 oder 140,00';
    input.max = unit === 'weekly' ? '100' : '300';
}

/**
 * Zeigt eine Rückmeldung unter dem Sollstundenformular an.
 * @param {string} message Rückmeldung.
 * @param {boolean} isError True bei einer Fehlermeldung.
 * @returns {void}
 */
function showMonthlyHoursMessage(message, isError = false) {
    const element = document.querySelector('#monthly-hours-message');
    element.textContent = message;
    element.classList.toggle('error', isError);
}

/**
 * Aktualisiert die Monatskennzahlen einschließlich fehlender Besetzungszeit.
 * @returns {void}
 */
function renderSummary() {
    const shifts = getCurrentMonthShifts();
    let plannedMinutes = 0;
    for (const shift of state.shifts) plannedMinutes += getShiftMinutesInCurrentMonth(shift);
    const coverage = calculateMonthCoverage();
    const gapDays = coverage.filter((result) => result.uncoveredMinutes > 0).length;
    const gapMinutes = coverage.reduce((total, result) => total + result.uncoveredMinutes, 0);

    document.querySelector('#summary-shifts').textContent = String(shifts.length);
    document.querySelector('#summary-hours').textContent = formatHours(plannedMinutes);
    document.querySelector('#summary-gaps').textContent = String(gapDays);
    document.querySelector('#summary-gap-hours').textContent = formatHours(gapMinutes);
    document.querySelector('#month-heading').textContent = new Intl.DateTimeFormat('de-DE', {
        month: 'long', year: 'numeric'
    }).format(currentMonth);
}

const PLAN_STATUS_LABELS = {
    entwurf: 'Entwurf',
    bearbeitung: 'Bearbeitung',
    fertig: 'Fertig'
};

/** Zeigt den aktuellen Monatsstatus an und synchronisiert die Teamleiter-Auswahl. */
function renderMonthPlanStatus() {
    const badge = document.querySelector('#draft-status');
    if (badge) {
        badge.textContent = PLAN_STATUS_LABELS[monthPlanStatus] ?? 'Entwurf';
        badge.dataset.status = monthPlanStatus;
    }
    const select = document.querySelector('#plan-status-select');
    if (select) select.value = monthPlanStatus;
}

/** Lädt den Status des aktuell ausgewählten Monats aus der zentralen Datenbank. */
async function loadMonthPlanStatus() {
    if (!activeTeamId) return;
    const result = await fetchMonthPlanStatus(activeTeamId, getCurrentMonthKey());
    monthPlanStatus = result.status;
    renderMonthPlanStatus();
}

/** Speichert einen Statuswechsel für den ausgewählten Monat. */
async function handleMonthPlanStatusSave() {
    if (!activeTeamId || !canManageShifts) return;
    const select = document.querySelector('#plan-status-select');
    const button = document.querySelector('#plan-status-save');
    const message = document.querySelector('#plan-status-message');
    button.disabled = true;
    message.textContent = 'Status wird gespeichert …';
    message.classList.remove('error');
    try {
        const result = await updateMonthPlanStatus(activeTeamId, getCurrentMonthKey(), select.value);
        monthPlanStatus = result.status;
        renderMonthPlanStatus();
        const ntfyStatusAvailable = await refreshNtfyNotifications();
        message.textContent = `Status für ${getCurrentMonthKey()} auf „${PLAN_STATUS_LABELS[monthPlanStatus]}“ gesetzt.`
            + (result.notification_queued === false ? ' ACHTUNG: Die Benachrichtigung konnte nicht einmal in der Versandliste gespeichert werden.' : !ntfyStatusAvailable ? ' ACHTUNG: Der ntfy-Versandstatus konnte nicht geprüft werden.' : ntfyNotifications.length ? ' ACHTUNG: Es gibt nicht bestätigte ntfy-Benachrichtigungen; bitte den Benachrichtigungsbereich prüfen.' : '');
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
        select.value = monthPlanStatus;
    } finally {
        button.disabled = false;
    }
}

/** Lädt die teamweit gespeicherte Anrechnungsregel; gilt für Leitung und Beschäftigte. */
async function loadTeamSettings(teamId) {
    const settings = await fetchTeamSettings(teamId);
    nightShiftCreditPercent = Number(settings.night_shift_credit_percent);
    if (!Number.isFinite(nightShiftCreditPercent)) nightShiftCreditPercent = 12.5;
    const input = document.querySelector('#night-shift-credit-percent');
    if (input) input.value = String(nightShiftCreditPercent);
}

/** Speichert den Bereitschafts-Anrechnungsanteil und berechnet die sichtbaren Kennzahlen neu. */
async function handleNightShiftCreditSubmit(event) {
    event.preventDefault();
    if (!activeTeamId) return;
    const form = event.currentTarget;
    const input = form.querySelector('#night-shift-credit-percent');
    const value = Number(String(input.value).replace(',', '.'));
    const message = form.querySelector('#night-shift-credit-message');
    const button = form.querySelector('button[type="submit"]');
    if (!Number.isFinite(value) || value < 0 || value > 100) {
        message.textContent = 'Bitte einen Wert zwischen 0 und 100 Prozent eingeben.';
        message.classList.add('error');
        return;
    }
    button.disabled = true;
    try {
        const settings = await saveTeamSettings(activeTeamId, { night_shift_credit_percent: value });
        nightShiftCreditPercent = Number(settings.night_shift_credit_percent);
        input.value = String(nightShiftCreditPercent);
        renderApp();
        message.textContent = 'Vergütungsregel gespeichert. Die Stundenübersicht wurde neu berechnet.';
        message.classList.remove('error');
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    } finally {
        button.disabled = false;
    }
}

/**
 * Rendert alle Bereiche neu, die vom ausgewählten Monat oder den Demodiensten abhängen.
 * @returns {void}
 */
function renderApp() {
    // Der Monatsparameter wird bei jeder Monatsänderung auch in den Navigationslinks aktualisiert.
    updateMonthNavigationLinks();
    renderMonthPlanStatus();
    renderSummary();
    renderShiftCalendar();
    renderCoverageCalendar();
    renderAbsenceManagement();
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
 * Prüft die Eingaben und speichert einen neuen Dienst zentral in der Teamdatenbank.
 * Die API kontrolliert zusätzlich die Teamleiterrolle und mögliche Überschneidungen.
 * @param {SubmitEvent} event Absendeereignis des Formulars.
 * @returns {Promise<void>} Wird nach dem Speichern und Aktualisieren des Kalenders abgeschlossen.
 */
async function handleShiftSubmit(event) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const selectedType = shiftTypes.find((type) => type.code === String(data.get('typeCode')));
    const shift = {
        date: String(data.get('date')),
        employeeId: String(data.get('employeeId')),
        typeCode: selectedType?.code ?? '',
        typeName: selectedType?.name ?? '',
        start: String(data.get('start')),
        end: String(data.get('end')),
        note: String(data.get('note')).trim()
    };

    if (!activeTeamId || !isValidDateKey(shift.date)
        || !teamMembers.some((member) => String(member.id) === shift.employeeId)) {
        showFormMessage('Bitte ein gültiges Datum und einen aktiven Teammitarbeiter auswählen.', true);
        return;
    }
    try {
        calculateShiftDuration(shift.start, shift.end);
    } catch (error) {
        showFormMessage(error.message, true);
        return;
    }

    const hasOverlap = state.shifts.some((existingShift) =>
        existingShift.employeeId === shift.employeeId && shiftsOverlap(existingShift, shift)
    );
    if (hasOverlap) {
        showFormMessage('Dieser Mitarbeiter ist zu dieser Zeit bereits eingeteilt.', true);
        return;
    }

    const submitButton = event.currentTarget.querySelector('button[type="submit"]');
    submitButton.disabled = true;
    let savedShift = null;
    try {
        // Erst speichern und den Zielmonat vollständig nachladen. Der aktuell sichtbare
        // Kalender bleibt unverändert, falls die anschließende Aktualisierung fehlschlägt.
        savedShift = await createTeamShift(activeTeamId, shift);
        const targetMonth = new Date(`${shift.date}T00:00:00`);
        targetMonth.setDate(1);
        const targetMonthKey = `${targetMonth.getFullYear()}-${String(targetMonth.getMonth() + 1).padStart(2, '0')}`;
        const refreshedShifts = await fetchTeamShifts(activeTeamId, targetMonthKey);

        // Sicherstellen, dass der gerade gespeicherte Dienst auch in der Lesesicht erscheint.
        const savedShiftIsVisible = refreshedShifts.some((item) => String(item.id) === String(savedShift.id));
        if (!savedShiftIsVisible) {
            throw new Error('Der Dienst wurde gespeichert, konnte aber beim erneuten Laden nicht im Kalender gefunden werden. Die bisherige Ansicht bleibt geöffnet.');
        }

        currentMonth = targetMonth;
        document.querySelector('#shift-date').value = shift.date;
        state.shifts = refreshedShifts;
        await loadMonthPlanStatus();
        renderApp();
        showFormMessage('Der Dienst wurde zentral gespeichert und ist jetzt auf allen Geräten verfügbar.');
        document.querySelector('#shift-note').value = '';
    } catch (error) {
        // Ein erfolgreicher Schreibvorgang darf bei einem Lesefehler nicht den Kalender leeren.
        const message = savedShift
            ? `Der Dienst wurde gespeichert. Die Kalenderansicht konnte jedoch nicht aktualisiert werden: ${error.message}`
            : error.message;
        showFormMessage(message, true);
    } finally {
        submitButton.disabled = false;
    }
}


/** Öffnet den Frei-Antragsdialog für den angeklickten eigenen Dienst. */
function handleFreeRequestOpen(event) {
    const button = event.target.closest('[data-free-request-id]');
    if (!button) return false;
    const shift = state.shifts.find((item) => String(item.id) === button.dataset.freeRequestId);
    if (!shift) return true;
    const [year, month, day] = shift.date.split('-').map(Number);
    const dateLabel = new Intl.DateTimeFormat('de-DE', {
        weekday: 'long', day: '2-digit', month: 'long', year: 'numeric'
    }).format(new Date(year, month - 1, day));
    const previousRejections = rejectedFreeRequests.filter((request) => String(request.shiftId) === String(shift.id));
    document.querySelector('#free-request-summary').textContent =
        `${dateLabel} · ${shift.start}–${shift.end}${shift.typeCode ? ' · ' + shift.typeCode : ''}`;
    const dialog = document.querySelector('#free-request-dialog');
    dialog.dataset.shiftId = String(shift.id);
    document.querySelector('#free-request-dialog-message').textContent = previousRejections.length
        ? `Für diesen Dienst wurde bereits ${previousRejections.length} Mal ein Frei-Antrag abgelehnt. Ein erneuter Antrag ist möglich; die bisherigen Entscheidungen bleiben in deiner Antragsübersicht sichtbar.`
        : 'Der Antrag wird an die Teamleitung übermittelt. Bis zur Entscheidung bleibt der Dienst unverändert.';
    document.querySelector('#free-request-dialog-message').classList.remove('error');
    document.querySelector('#free-request-submit').hidden = false;
    document.querySelector('#free-request-close').textContent = 'Abbrechen';
    dialog.showModal();
    return true;
}

/** Übermittelt den Frei-Antrag und markiert den Dienst anschließend im Kalender. */
async function handleFreeRequestSubmit(event) {
    event.preventDefault();
    const dialog = document.querySelector('#free-request-dialog');
    const shiftId = dialog.dataset.shiftId;
    const submit = document.querySelector('#free-request-submit');
    const message = document.querySelector('#free-request-dialog-message');
    if (!activeTeamId || !shiftId) return;
    submit.disabled = true;
    message.textContent = 'Antrag wird übermittelt …';
    message.classList.remove('error');
    try {
        await createFreeRequest(activeTeamId, shiftId);
        await loadFreeRequests(activeTeamId);
        message.textContent = 'Dein erneuter Frei-Antrag wurde an die Teamleitung übermittelt. Frühere Ablehnungen bleiben in deiner Antragsübersicht sichtbar.';
        submit.hidden = true;
        document.querySelector('#free-request-close').textContent = 'Schließen';
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    } finally {
        submit.disabled = false;
    }
}

/** Lädt teamweit offene Anträge für die Teamleitung bzw. eigene Anträge für Mitarbeiter. */
async function loadFreeRequests(teamId) {
    const result = await fetchFreeRequests(teamId);
    openFreeRequests = Array.isArray(result.requests) ? result.requests : [];
    requestedFreeShiftIds = new Set((result.requested_shift_ids || []).map(String));
    rejectedFreeRequests = Array.isArray(result.rejected_requests) ? result.rejected_requests : [];
    renderFreeRequestList();
    renderRejectedFreeRequestHistory();
    renderShiftCalendar();
    await loadShiftSwaps(teamId);
    await loadScheduleChanges(teamId);
}

/**
 * Lädt je nach aktueller Webansicht entweder eigene oder teamweite Dienstplanänderungen.
 * Die API erzwingt dieselbe Trennung nochmals serverseitig.
 */
async function loadScheduleChanges(teamId) {
    const teamView = canManageShifts && !isOwnScheduleView;
    const section = document.querySelector(teamView
        ? '#team-schedule-changes-panel'
        : '#personal-schedule-changes-panel');
    const body = document.querySelector(teamView
        ? '#team-schedule-changes-body'
        : '#personal-schedule-changes-body');
    const message = document.querySelector(teamView
        ? '#team-schedule-changes-message'
        : '#personal-schedule-changes-message');
    if (!section || !body) return;

    section.hidden = false;
    if (message) {
        message.textContent = 'Änderungen werden geladen …';
        message.classList.remove('error');
    }
    try {
        const changes = await fetchScheduleChanges(teamId, teamView ? 'team' : 'mine');
        const dateLabel = (value) => {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value || ''))) return 'Datum unbekannt';
            const [year, month, day] = value.split('-').map(Number);
            return new Intl.DateTimeFormat('de-DE', { dateStyle: 'medium' })
                .format(new Date(year, month - 1, day));
        };
        const shiftLabel = (shift) => {
            if (!shift || !shift.date) return '—';
            return `${dateLabel(shift.date)} · ${escapeHtml(shift.typeCode || shift.typeName || 'Dienst')} · ${escapeHtml(shift.start || '')}–${escapeHtml(shift.end || '')}`;
        };
        const labels = {
            created: 'Neuer Dienst',
            deleted: 'Dienst gelöscht',
            assignment_changed: 'Zuordnung geändert'
        };
        body.innerHTML = changes.length ? changes.map((item) => {
            const oldShift = item.old || null;
            const newShift = item.new || null;
            const service = item.changeType === 'deleted'
                ? shiftLabel(oldShift)
                : item.changeType === 'assignment_changed'
                    ? `${shiftLabel(oldShift)} → ${shiftLabel(newShift)}`
                    : shiftLabel(newShift);
            const affected = teamView ? (item.affectedEmployees || 'Keine persönliche Zuordnung') : '';
            const changedAt = item.changedAt
                ? new Date(String(item.changedAt).replace(' ', 'T')).toLocaleString('de-DE')
                : '—';
            return `<tr>
                <td>${escapeHtml(labels[item.changeType] || 'Dienstplanänderung')}</td>
                <td>${service}</td>
                ${teamView ? `<td>${escapeHtml(affected)}</td>` : ''}
                <td>${escapeHtml(item.changedBy || 'Unbekannt')}</td>
                <td>${escapeHtml(changedAt)}</td>
            </tr>`;
        }).join('') : `<tr><td colspan="${teamView ? 5 : 4}">Keine Dienstplanänderungen vorhanden.</td></tr>`;
        if (message) message.textContent = '';
    } catch (error) {
        body.innerHTML = `<tr><td colspan="${teamView ? 5 : 4}">Änderungen konnten nicht geladen werden.</td></tr>`;
        if (message) {
            message.textContent = error.message || 'Die Dienstplanänderungen konnten nicht geladen werden.';
            message.classList.add('error');
        }
    }
}

/** Lädt fehlgeschlagene ntfy-Nachrichten ausschließlich für die Teamleitungsansicht. */
async function loadNtfyNotifications(teamId) {
    if (!canManageShifts || isOwnScheduleView || !document.querySelector('#ntfy-notifications-panel')) return;
    ntfyNotifications = await fetchNtfyNotifications(teamId);
    renderNtfyNotifications();
}

/** Aktualisiert den Versandstatus, ohne einen bereits gespeicherten Fachvorgang als fehlgeschlagen darzustellen. */
async function refreshNtfyNotifications() {
    try {
        await loadNtfyNotifications(activeTeamId);
        return true;
    } catch (error) {
        ntfyNotifications = [];
        const message = document.querySelector('#ntfy-notifications-message');
        if (message) {
            message.textContent = `Der Versandstatus konnte nicht geladen werden: ${error.message}`;
            message.classList.add('error');
        }
        return false;
    }
}

/** Zeigt Versandfehler mit einer gezielten manuellen Wiederholungsaktion an. */
function renderNtfyNotifications() {
    const section = document.querySelector('#ntfy-notifications-panel');
    const body = document.querySelector('#ntfy-notifications-body');
    if (!section || !body) return;
    section.hidden = !canManageShifts || isOwnScheduleView;
    if (!canManageShifts || isOwnScheduleView) return;
    const labels = {
        plan_status: 'Monatsstatus geändert',
        free_decision: 'Frei-Antrag entschieden',
        swap_applied: 'Diensttausch umgesetzt'
    };
    body.innerHTML = ntfyNotifications.length ? ntfyNotifications.map((item) => {
        const created = new Date(String(item.createdAt).replace(' ', 'T'));
        const createdLabel = Number.isNaN(created.getTime())
            ? escapeHtml(item.createdAt)
            : new Intl.DateTimeFormat('de-DE', { dateStyle: 'short', timeStyle: 'short' }).format(created);
        const status = item.status === 'fehlgeschlagen' ? 'Versand fehlgeschlagen' : 'Noch nicht bestätigt';
        const detail = item.error ? `<span class="muted">${escapeHtml(item.error)}</span>` : '';
        return `<tr><td>${escapeHtml(labels[item.type] || 'Benachrichtigung')}</td>
            <td>${createdLabel}</td><td>${item.attempts}</td>
            <td><strong class="free-request-rejected">${status}</strong><br>${detail}</td>
            <td><button class="button primary small" type="button" data-ntfy-retry-id="${escapeHtml(item.id)}">Erneut senden</button></td></tr>`;
    }).join('') : '<tr><td colspan="5">Keine offenen oder fehlgeschlagenen ntfy-Benachrichtigungen.</td></tr>';
}

/** Wiederholt den Versand genau einer ausgewählten Benachrichtigung. */
async function handleNtfyRetry(event) {
    const button = event.target.closest('[data-ntfy-retry-id]');
    if (!button || !activeTeamId || !canManageShifts) return;
    button.disabled = true;
    const message = document.querySelector('#ntfy-notifications-message');
    if (message) {
        message.textContent = 'Benachrichtigung wird erneut versendet …';
        message.classList.remove('error');
    }
    try {
        const result = await retryNtfyNotification(activeTeamId, button.dataset.ntfyRetryId);
        const statusAvailable = await refreshNtfyNotifications();
        if (message) {
            message.textContent = result.status === 'versendet'
                ? (statusAvailable
                    ? 'Der ntfy-Server hat die Benachrichtigung angenommen.'
                    : 'Der Versand wurde angestoßen; der aktuelle Status konnte jedoch nicht neu geladen werden.')
                : `Der Versand ist weiterhin fehlgeschlagen. ${result.error || 'Bitte später erneut versuchen.'}`;
            if (result.status !== 'versendet' || !statusAvailable) message.classList.add('error');
        }
    } catch (error) {
        if (message) {
            message.textContent = error.message;
            message.classList.add('error');
        }
        button.disabled = false;
    }
}

/** Lädt Tauschangebote des angemeldeten Mitarbeiters oder angenommene Tausche für die Teamleitung. */
async function loadShiftSwaps(teamId) {
    const result = await fetchShiftSwaps(teamId);
    employeeSwapOffers = Array.isArray(result.offers) ? result.offers : [];
    teamSwapOffers = Array.isArray(result.team_offers) ? result.team_offers : [];
    renderEmployeeShiftSwaps();
    renderTeamShiftSwaps();
}

/** Formatiert ein gespeichertes Tauschdienst-Snapshot kompakt für Listen. */
function formatSwapShift(shift) {
    const [year, month, day] = shift.date.split('-').map(Number);
    const date = new Intl.DateTimeFormat('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric' })
        .format(new Date(year, month - 1, day));
    return `${date} · ${shift.start}–${shift.end}${shift.typeCode ? ' · ' + shift.typeCode : ''}`;
}

/** Zeigt eingehende Angebote und den eigenen Tauschverlauf für Beschäftigte. */
function renderEmployeeShiftSwaps() {
    const section = document.querySelector('#employee-shift-swaps-panel');
    const body = document.querySelector('#employee-shift-swaps-body');
    if (!section || !body) return;
    section.hidden = employeeSwapOffers.length === 0;
    body.innerHTML = employeeSwapOffers.map((offer) => {
        const incoming = offer.incoming && offer.status === 'offen';
        const status = offer.status === 'offen' ? (offer.incoming ? 'Antwort ausstehend' : 'Wartet auf Kollegen')
            : offer.status === 'angenommen' ? 'Angenommen – Umsetzung ausstehend'
            : offer.status === 'abgelehnt' ? 'Abgelehnt' : 'Im Dienstplan umgesetzt';
        return `<tr><td>${escapeHtml(offer.senderName)}</td><td>${escapeHtml(formatSwapShift(offer.offered))}</td>
            <td>${escapeHtml(offer.recipientName)}</td><td>${escapeHtml(formatSwapShift(offer.requested))}</td>
            <td>${escapeHtml(status)}</td><td class="request-actions">${incoming
                ? `<button class="button primary small" type="button" data-swap-response="angenommen" data-swap-id="${escapeHtml(offer.id)}">Annehmen</button>
                   <button class="button secondary small" type="button" data-swap-response="abgelehnt" data-swap-id="${escapeHtml(offer.id)}">Ablehnen</button>`
                : '—'}</td></tr>`;
    }).join('');
}

/** Zeigt angenommene Tausche, die von der Teamleitung noch in den Plan übernommen werden müssen. */
function renderTeamShiftSwaps() {
    const section = document.querySelector('#team-shift-swaps-panel');
    const body = document.querySelector('#team-shift-swaps-body');
    if (!section || !body) return;
    section.hidden = !canManageShifts || teamSwapOffers.length === 0;
    if (!canManageShifts) return;
    body.innerHTML = teamSwapOffers.length ? teamSwapOffers.map((offer) => `
        <tr><td>${escapeHtml(offer.senderName)}</td><td>${escapeHtml(formatSwapShift({date:offer.offeredDate,start:offer.offeredStart,end:offer.offeredEnd,typeCode:offer.offeredType}))}</td>
        <td>${escapeHtml(offer.recipientName)}</td><td>${escapeHtml(formatSwapShift({date:offer.recipientDate,start:offer.recipientStart,end:offer.recipientEnd,typeCode:offer.recipientType}))}</td>
        <td><strong>Angenommen</strong></td><td><button class="button primary small" type="button" data-swap-apply-id="${escapeHtml(offer.id)}">In Dienstplan übernehmen</button></td></tr>
    `).join('') : '<tr><td colspan="6">Derzeit liegen keine angenommenen Tauschangebote vor.</td></tr>';
}

/** Öffnet die Auswahl eines Gegendienstes für den ausgewählten eigenen Dienst. */
function handleShiftSwapOpen(event) {
    const button = event.target.closest('[data-swap-offer-id]');
    if (!button) return false;
    const ownShift = state.shifts.find((shift) => String(shift.id) === button.dataset.swapOfferId);
    if (!ownShift) return true;
    const select = document.querySelector('#swap-recipient-shift');
    const monthInput = document.querySelector('#swap-recipient-month');
    if (!select || !monthInput) return true;
    monthInput.value = getCurrentMonthKey();
    populateSwapRecipientOptions(state.shifts);
    document.querySelector('#shift-swap-summary').textContent =
        `Dein Dienst: ${formatSwapShift({date:ownShift.date,start:ownShift.start,end:ownShift.end,typeCode:ownShift.typeCode})}`;
    const dialog = document.querySelector('#shift-swap-dialog');
    dialog.dataset.offeredShiftId = String(ownShift.id);
    document.querySelector('#shift-swap-message').classList.remove('error');
    dialog.showModal();
    return true;
}

/** Baut die Gegendienst-Auswahl aus den Diensten des gewählten Monats auf. */
function populateSwapRecipientOptions(shifts) {
    const select = document.querySelector('#swap-recipient-shift');
    const options = shifts.filter((shift) => String(shift.employeeId) !== String(currentUserId));
    select.innerHTML = '<option value="">Gegendienst auswählen</option>' + options.map((shift) =>
        `<option value="${escapeHtml(shift.id)}">${escapeHtml(getEmployeeName(shift.employeeId, shift))} · ${escapeHtml(formatSwapShift({date:shift.date,start:shift.start,end:shift.end,typeCode:shift.typeCode}))}</option>`
    ).join('');
    select.disabled = options.length === 0;
    document.querySelector('#shift-swap-submit').disabled = options.length === 0;
    document.querySelector('#shift-swap-message').classList.remove('error');
    document.querySelector('#shift-swap-message').textContent = options.length
        ? 'Wähle den Dienst eines Kollegen, den du im Gegenzug übernehmen möchtest.'
        : 'In diesem Monat sind keine Dienste anderer Mitarbeiter verfügbar.';
}

/** Lädt die Dienste des im Tauschangebotsdialog gewählten Monats nach. */
async function handleSwapRecipientMonthChange() {
    const month = document.querySelector('#swap-recipient-month').value;
    if (!month) return;
    const message = document.querySelector('#shift-swap-message');
    message.textContent = 'Dienste werden geladen …';
    try {
        const shifts = month === getCurrentMonthKey()
            ? state.shifts
            : await fetchTeamShifts(activeTeamId, month);
        populateSwapRecipientOptions(shifts);
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    }
}

/** Übermittelt das Tauschangebot an den Mitarbeiter des ausgewählten Gegendienstes. */
async function handleShiftSwapSubmit(event) {
    event.preventDefault();
    const dialog = document.querySelector('#shift-swap-dialog');
    const ownId = dialog.dataset.offeredShiftId;
    const otherId = document.querySelector('#swap-recipient-shift').value;
    const message = document.querySelector('#shift-swap-message');
    const button = document.querySelector('#shift-swap-submit');
    if (!activeTeamId || !ownId || !otherId) return;
    button.disabled = true;
    try {
        await createShiftSwap(activeTeamId, ownId, otherId);
        await loadShiftSwaps(activeTeamId);
        message.textContent = 'Das Tauschangebot wurde an den betreffenden Kollegen übermittelt.';
        document.querySelector('#shift-swap-close').textContent = 'Schließen';
        button.hidden = true;
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    } finally {
        button.disabled = false;
    }
}

/** Nimmt ein eingehendes Tauschangebot an oder lehnt es mit nachvollziehbarem Verlauf ab. */
async function handleShiftSwapResponse(event) {
    const button = event.target.closest('[data-swap-response]');
    if (!button || !activeTeamId) return;
    const offer = employeeSwapOffers.find((item) => String(item.id) === button.dataset.swapId);
    if (!offer) return;
    const decision = button.dataset.swapResponse;
    const question = decision === 'angenommen'
        ? 'Möchtest du den angebotenen Diensttausch annehmen? Die Teamleitung setzt ihn anschließend im Dienstplan um.'
        : 'Möchtest du dieses Tauschangebot ablehnen? Die Ablehnung bleibt für beide Beteiligten dokumentiert.';
    if (!window.confirm(question)) return;
    button.disabled = true;
    try {
        await respondShiftSwap(activeTeamId, offer.id, decision);
        await loadShiftSwaps(activeTeamId);
    } catch (error) {
        window.alert(error.message);
        button.disabled = false;
    }
}

/** Übernimmt einen von beiden Mitarbeitern angenommenen Tausch nach erneuter Konfliktprüfung. */
async function handleShiftSwapApply(event) {
    const button = event.target.closest('[data-swap-apply-id]');
    if (!button || !activeTeamId || !canManageShifts) return;
    const offer = teamSwapOffers.find((item) => String(item.id) === button.dataset.swapApplyId);
    if (!offer) return;
    if (!window.confirm(`Den angenommenen Tausch zwischen ${offer.senderName} und ${offer.recipientName} jetzt in den Dienstplan übernehmen?`)) return;
    button.disabled = true;
    try {
        const swapResult = await applyShiftSwap(activeTeamId, offer.id);
        state.shifts = await fetchTeamShifts(activeTeamId, getCurrentMonthKey());
        await loadMonthPlanStatus();
        await loadFreeRequests(activeTeamId);
        const ntfyStatusAvailable = await refreshNtfyNotifications();
        if (swapResult.notification_queued === false) {
            window.alert('Der Tausch wurde umgesetzt, aber die ntfy-Benachrichtigung konnte nicht in der Versandliste gespeichert werden. Bitte informiere die Mitarbeiter anderweitig.');
        } else if (!ntfyStatusAvailable) {
            window.alert('Der Tausch wurde im Dienstplan umgesetzt. Der ntfy-Versandstatus konnte nicht geprüft werden. Bitte informiere die Mitarbeiter vorsichtshalber anderweitig.');
        } else if (ntfyNotifications.length) {
            window.alert('Der Tausch wurde umgesetzt. Es gibt nicht bestätigte ntfy-Benachrichtigungen; bitte prüfe den Versandstatus und informiere die Mitarbeiter gegebenenfalls anderweitig.');
        }
        renderApp();
        const monitoringYear = document.querySelector('#monitoring-year');
        if (monitoringYear && document.body.classList.contains('monitoring-page')) {
            await loadMonitoringData(activeTeamId, Number(monitoringYear.value));
        }
    } catch (error) {
        window.alert(error.message);
        button.disabled = false;
    }
}

/** Zeigt dem Mitarbeiter alle abgelehnten Anträge mit dem Zeitpunkt der Entscheidung. */
function renderRejectedFreeRequestHistory() {
    const section = document.querySelector('#rejected-free-requests-panel');
    const body = document.querySelector('#rejected-free-requests-body');
    if (!section || !body) return;
    section.hidden = canManageShifts || rejectedFreeRequests.length === 0;
    if (canManageShifts) return;

    body.innerHTML = rejectedFreeRequests.map((request) => {
        const [year, month, day] = request.date.split('-').map(Number);
        const dateLabel = new Intl.DateTimeFormat('de-DE', {
            weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric'
        }).format(new Date(year, month - 1, day));
        const decidedAt = new Date(request.decidedAt.replace(' ', 'T'));
        const decisionLabel = Number.isNaN(decidedAt.getTime())
            ? escapeHtml(request.decidedAt)
            : new Intl.DateTimeFormat('de-DE', {
                dateStyle: 'short', timeStyle: 'short'
            }).format(decidedAt);
        return `<tr><td>${escapeHtml(dateLabel)}</td>
            <td>${escapeHtml(request.start)}–${escapeHtml(request.end)}</td>
            <td>${escapeHtml(request.typeCode || request.typeName || 'Dienst')}</td>
            <td><strong class="free-request-rejected">Abgelehnt</strong></td>
            <td>${decisionLabel}</td></tr>`;
    }).join('');
}

/** Zeigt offene Frei-Anträge aller Monate mit direkten Entscheidungsaktionen an. */
function renderFreeRequestList() {
    const section = document.querySelector('#free-requests-panel');
    const body = document.querySelector('#free-requests-body');
    if (!section || !body) return;
    section.hidden = !canManageShifts;
    if (!canManageShifts) return;
    body.innerHTML = openFreeRequests.length ? openFreeRequests.map((request) => {
        const [year, month, day] = request.date.split('-').map(Number);
        const monthLabel = new Intl.DateTimeFormat('de-DE', { month: 'long', year: 'numeric' })
            .format(new Date(year, month - 1, 1));
        const dateLabel = new Intl.DateTimeFormat('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric' })
            .format(new Date(year, month - 1, day));
        return `<tr><td>${escapeHtml(request.employeeName)}</td><td>${escapeHtml(monthLabel)}</td>
            <td>${escapeHtml(dateLabel)}</td><td>${escapeHtml(request.start)}–${escapeHtml(request.end)}</td>
            <td>${escapeHtml(request.typeCode || request.typeName || 'Dienst')}</td><td>Offen</td>
            <td class="request-actions">
                <button class="button primary small" type="button" data-free-request-action="genehmigt" data-request-id="${escapeHtml(request.id)}">Genehmigen</button>
                <button class="button secondary small" type="button" data-free-request-action="abgelehnt" data-request-id="${escapeHtml(request.id)}">Ablehnen</button>
            </td></tr>`;
    }).join('') : '<tr><td colspan="7">Derzeit liegen keine offenen Frei-Anträge vor.</td></tr>';
}

/** Verarbeitet Genehmigung oder Ablehnung und aktualisiert bei Genehmigung den betroffenen Monat. */
async function handleFreeRequestDecision(event) {
    const button = event.target.closest('[data-free-request-action]');
    if (!button || !activeTeamId || !canManageShifts) return;

    const requestId = button.dataset.requestId;
    const decision = button.dataset.freeRequestAction;
    const request = openFreeRequests.find((item) => String(item.id) === String(requestId));
    if (!request || !['genehmigt', 'abgelehnt'].includes(decision)) return;

    const verb = decision === 'genehmigt' ? 'genehmigen' : 'ablehnen';
    const prompt = decision === 'genehmigt'
        ? `Den Frei-Antrag von ${request.employeeName} für den ${request.date} (${request.start}–${request.end}) genehmigen? Der Dienst wird gelöscht und der Monat auf „Bearbeitung“ gesetzt.`
        : `Den Frei-Antrag von ${request.employeeName} für den ${request.date} (${request.start}–${request.end}) ablehnen? Der Dienst bleibt im Dienstplan.`;
    if (!window.confirm(prompt)) return;

    button.disabled = true;
    const message = document.querySelector('#free-requests-message');
    if (message) {
        message.textContent = `Antrag wird ${verb} …`;
        message.classList.remove('error');
    }

    try {
        const result = await decideFreeRequest(activeTeamId, requestId, decision);

        // Nach einer Genehmigung wird direkt der betroffene Monat angezeigt.
        if (decision === 'genehmigt') {
            currentMonth = new Date(`${result.month}-01T00:00:00`);
            state.shifts = await fetchTeamShifts(activeTeamId, getCurrentMonthKey());
            teamAbsences = await fetchTeamAbsences(activeTeamId, getCurrentMonthKey());
            await loadMonthPlanStatus();
            renderApp();
        }

        await loadFreeRequests(activeTeamId);
        const ntfyStatusAvailable = await refreshNtfyNotifications();
        if (message) {
            const deliveryWarning = result.notification_queued === false
                ? ' ACHTUNG: Die Benachrichtigung konnte nicht in der Versandliste gespeichert werden. Bitte den Mitarbeiter anderweitig informieren.'
                : !ntfyStatusAvailable
                    ? ' ACHTUNG: Der ntfy-Versandstatus konnte nicht geprüft werden. Bitte den Mitarbeiter vorsichtshalber anderweitig informieren.'
                : ntfyNotifications.length
                    ? ' ACHTUNG: Es gibt nicht bestätigte ntfy-Benachrichtigungen. Bitte den Versandstatus prüfen und Mitarbeiter gegebenenfalls anderweitig informieren.'
                    : '';
            message.textContent = (decision === 'genehmigt'
                ? `Antrag genehmigt. Der Dienst wurde entfernt; ${result.month} steht jetzt auf „Bearbeitung“.`
                : 'Antrag abgelehnt. Der Dienst bleibt unverändert im Dienstplan.') + deliveryWarning;
        }
    } catch (error) {
        if (message) {
            message.textContent = error.message;
            message.classList.add('error');
        }
        button.disabled = false;
    }
}

/**
 * Weist einen offenen Pooldienst durch die Teamleitung einem Mitarbeiter zu.
 * @param {MouseEvent} event Klickereignis im Monatskalender.
 * @returns {Promise<boolean>} True, wenn ein Zuweisungsknopf verarbeitet wurde.
 */
async function handlePoolAssign(event) {
    const button = event.target.closest('[data-pool-assign-id]');
    if (!button || !activeTeamId) return false;
    const select = button.parentElement.querySelector('[data-pool-assign-member]');
    if (!select || !select.value) {
        window.alert('Bitte zuerst einen Mitarbeiter auswählen.');
        return true;
    }
    button.disabled = true;
    try {
        await assignPoolShift(activeTeamId, button.dataset.poolAssignId, select.value);
        state.shifts = await fetchTeamShifts(activeTeamId, getCurrentMonthKey());
        renderApp();
    } catch (error) {
        window.alert(error.message);
        button.disabled = false;
    }
    return true;
}

/**
 * Hebt auf Wunsch der Teamleitung die Mitarbeiterzuordnung eines Pooldienstes auf.
 * Der Dienst bleibt im Pool erhalten und kann anschließend erneut übernommen werden.
 * @param {MouseEvent} event Klickereignis im Monatskalender.
 * @returns {Promise<boolean>} True, wenn ein Freigabeknopf verarbeitet wurde.
 */
async function handlePoolRelease(event) {
    const button = event.target.closest('[data-pool-release-id]');
    if (!button || !activeTeamId) return false;

    const shift = state.shifts.find((item) => String(item.id) === button.dataset.poolReleaseId);
    if (!shift) return true;
    const employeeName = getEmployeeName(shift.employeeId, shift);
    const confirmed = window.confirm(
        `Die Zuordnung des Dienstes am ${shift.date} (${shift.start}–${shift.end}) von ${employeeName} aufheben? ` +
        'Der Dienst bleibt im Pool bestehen und wird wieder für alle Mitarbeiter zur Übernahme freigegeben.'
    );
    if (!confirmed) return true;

    button.disabled = true;
    try {
        await releasePoolShift(activeTeamId, button.dataset.poolReleaseId);
        state.shifts = await fetchTeamShifts(activeTeamId, getCurrentMonthKey());
        await loadMonthPlanStatus();
        renderApp();
        showFormMessage('Die Zuordnung wurde aufgehoben. Der Dienst ist wieder offen.');
    } catch (error) {
        window.alert(error.message);
        button.disabled = false;
    }
    return true;
}

/**
 * Übernimmt einen offenen Pooldienst für den angemeldeten Mitarbeiter.
 * Die API prüft parallele Vergabe und zeitliche Überschneidungen serverseitig.
 * @param {MouseEvent} event Klickereignis im Monatskalender.
 * @returns {Promise<boolean>} True, wenn ein Poolknopf verarbeitet wurde.
 */
async function handlePoolClaim(event) {
    const button = event.target.closest('[data-claim-pool-id]');
    if (!button || !activeTeamId) return false;
    button.disabled = true;
    try {
        await claimPoolShift(activeTeamId, button.dataset.claimPoolId);
        state.shifts = await fetchTeamShifts(activeTeamId, getCurrentMonthKey());
        renderApp();
    } catch (error) {
        window.alert(error.message);
        button.disabled = false;
    }
    return true;
}

/**
 * Löscht einen Dienst nach serverseitiger Berechtigungsprüfung aus der Datenbank.
 * @param {MouseEvent} event Klickereignis aus einem Kalendereintrag.
 * @returns {Promise<void>} Wird nach der Rückmeldung und Aktualisierung abgeschlossen.
 */
async function handleDeleteShift(event) {
    const button = event.target.closest('[data-delete-id]');
    if (!button || !activeTeamId) return;
    button.disabled = true;
    try {
        await deleteTeamShift(activeTeamId, button.dataset.deleteId);
        state.shifts = state.shifts.filter((shift) => String(shift.id) !== button.dataset.deleteId);
        await loadMonthPlanStatus();
        renderApp();
        showFormMessage('Der Dienst wurde aus dem gemeinsamen Dienstplan gelöscht.');
    } catch (error) {
        showFormMessage(error.message, true);
        button.disabled = false;
    }
}

/**
 * Wechselt den angezeigten Monat um die angegebene Anzahl Monate.
 * @param {number} offset Monatsverschiebung, beispielsweise -1 oder +1.
 * @returns {void}
 */
async function changeMonth(offset) {
    currentMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + offset, 1);
    try {
        if (activeTeamId) {
            state.shifts = await fetchTeamShifts(activeTeamId, getCurrentMonthKey());
            teamAbsences = await fetchTeamAbsences(activeTeamId, getCurrentMonthKey());
            await loadMonthPlanStatus();
        }
        renderApp();
    } catch (error) {
        showFormMessage(error.message, true);
    }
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
 * @param {Array<object>} members Vom Backend gelieferte Mitglieder.
 * @returns {void}
 */
function renderShiftEmployeeOptions() {
    const select = document.querySelector('#shift-employee');
    if (!select) return;
    const previousValue = select.value;
    select.innerHTML = '<option value="">Mitarbeiter auswählen</option>' + teamMembers.map((member) =>
        `<option value="${escapeHtml(member.id)}">${escapeHtml(member.display_name)}</option>`
    ).join('');
    if (teamMembers.some((member) => String(member.id) === previousValue)) {
        select.value = previousValue;
    }
    const hoursSelect = document.querySelector('#hours-employee');
    if (hoursSelect) {
        const previousHoursValue = hoursSelect.value;
        const eligibleEmployees = teamMembers.filter((member) => member.roles.includes('employee'));
        hoursSelect.innerHTML = '<option value="">Mitarbeiter auswählen</option>' + eligibleEmployees.map((member) =>
            `<option value="${escapeHtml(member.id)}">${escapeHtml(member.display_name)}</option>`
        ).join('');
        if (eligibleEmployees.some((member) => String(member.id) === previousHoursValue)) hoursSelect.value = previousHoursValue;
    }
}

/**
 * Rendert die Mitgliederliste des angemeldeten Teams.
 * @param {Array<object>} members Vom Backend gelieferte Mitglieder.
 * @returns {void}
 */
function renderTeamMembers(members) {
    document.querySelector('#team-members-body').innerHTML = members.map((member) => {
        const roles = member.roles.map((role) => role === 'team_lead' ? 'Teamleitung' : 'Mitarbeiter').join(', ');
        const activeAction = member.membership_is_active ? 'deactivate' : 'activate';
        const activeLabel = member.membership_is_active ? 'Teamzugang deaktivieren' : 'Teamzugang aktivieren';
        const accountStatus = member.account_is_active
            ? (member.membership_is_active ? 'Aktiv' : 'Teamzugang deaktiviert')
            : 'Benutzerkonto global gesperrt';
        const accountActionDisabled = member.account_is_active ? '' : 'disabled';
        return `<tr>
            <td>${escapeHtml(member.display_name)}</td>
            <td>${escapeHtml(member.email)}</td>
            <td>${escapeHtml(roles)}</td>
            <td>${accountStatus}</td>
            <td class="member-actions">
                <select data-member-color="${member.id}" aria-label="Kalenderfarbe für ${escapeHtml(member.display_name)}">
                    ${CALENDAR_COLORS.map((color) => `<option value="${color.value}" ${color.value === String(member.calendar_color || '#3971B9').toUpperCase() ? 'selected' : ''}>${color.label}</option>`).join('')}
                </select>
                <button class="button secondary small" type="button" data-member-action="${activeAction}" data-member-id="${member.id}" ${accountActionDisabled}>${activeLabel}</button>
                <button class="button secondary small" type="button" data-member-action="reset_password" data-member-id="${member.id}">Passwort</button>
                <button class="button danger small" type="button" data-member-action="delete" data-member-id="${member.id}">Aus Team entfernen</button>
            </td>
        </tr>`;
    }).join('');
}


/**
 * Verarbeitet Aktivieren, Deaktivieren, Passwort-Reset und endgültiges Löschen.
 * Kritische Aktionen werden vor dem API-Aufruf ausdrücklich bestätigt.
 */
async function handleTeamMemberAdminClick(event) {
    const button = event.target.closest('[data-member-action]');
    if (!button || !activeTeamId) return;
    const memberId = Number(button.dataset.memberId);
    const action = button.dataset.memberAction;
    let extra = {};

    if (action === 'delete') {
        if (!window.confirm('Dieses Mitglied wird aus dem aktuellen Team entfernt. Dienste in diesem Team werden gelöscht; Mitgliedschaften in anderen Teams bleiben bestehen. Fortfahren?')) return;
    } else if (action === 'deactivate') {
        if (!window.confirm('Der Zugang dieses Mitarbeiters zum aktuellen Team wird deaktiviert. Sein Benutzerkonto und Zugänge zu anderen Teams bleiben unberührt. Bestehende Dienste bleiben erhalten. Fortfahren?')) return;
    } else if (action === 'reset_password') {
        if (!window.confirm('Das Passwort gehört zum globalen Benutzerkonto. Der Reset ändert den Login für ALLE Teams, denen diese Person angehört. Beim nächsten Login muss ein neues Passwort festgelegt werden. Fortfahren?')) return;
        const temporaryPassword = window.prompt('Globales temporäres Benutzerpasswort (mindestens 14 Zeichen):');
        if (temporaryPassword === null) return;
        if (temporaryPassword.length < 14 || temporaryPassword.length > 1024) {
            document.querySelector('#team-member-message').textContent = 'Das temporäre Passwort muss mindestens 14 Zeichen lang sein.';
            document.querySelector('#team-member-message').classList.add('error');
            return;
        }
        extra = { temporary_password: temporaryPassword };
    }

    button.disabled = true;
    try {
        await manageTeamMember(activeTeamId, memberId, action, extra);
        document.querySelector('#team-member-message').textContent =
            action === 'delete' ? 'Mitglied wurde aus diesem Team entfernt. Andere Teammitgliedschaften bleiben erhalten.'
                : action === 'reset_password' ? 'Passwort wurde zurückgesetzt. Beim nächsten Login muss ein neues Passwort festgelegt werden.'
                    : action === 'deactivate' ? 'Zugang zum aktuellen Team wurde deaktiviert.'
                        : 'Zugang zum aktuellen Team wurde aktiviert.';
        document.querySelector('#team-member-message').classList.remove('error');
        await loadTeamMembers(activeTeamId);
    } catch (error) {
        const message = document.querySelector('#team-member-message');
        message.textContent = error.message;
        message.classList.add('error');
        button.disabled = false;
    }
}

/** Speichert eine geänderte Kalenderfarbe zentral für das Team. */
async function handleMemberColorChange(event) {
    const input = event.target.closest('[data-member-color]');
    if (!input || !activeTeamId) return;
    input.disabled = true;
    try {
        await manageTeamMember(activeTeamId, Number(input.dataset.memberColor), 'set_color', { color: input.value });
        // Lokale Teamliste und bereits geladene Dienste sofort auf die neue Farbe umstellen.
        teamMembers = teamMembers.map((member) => String(member.id) === input.dataset.memberColor
            ? { ...member, calendar_color: input.value }
            : member);
        state.shifts = state.shifts.map((shift) => String(shift.employeeId) === input.dataset.memberColor
            ? { ...shift, employeeColor: input.value }
            : shift);
        renderShiftCalendar();
        document.querySelector('#team-member-message').textContent = 'Kalenderfarbe wurde gespeichert.';
        document.querySelector('#team-member-message').classList.remove('error');
    } catch (error) {
        const message = document.querySelector('#team-member-message');
        message.textContent = error.message;
        message.classList.add('error');
    } finally {
        input.disabled = false;
    }
}


/**
 * Lädt Abwesenheiten für den Kalender und die vertrauliche Teamleitungsverwaltung.
 */
async function loadTeamAbsences(teamId) {
    teamAbsences = await fetchTeamAbsences(teamId, getCurrentMonthKey());
    if (canManageShifts && !isOwnScheduleView) {
        managedTeamAbsences = await fetchManagedTeamAbsences(teamId);
    }
}

/** Formatiert ein ISO-Datum für die Abwesenheitsverwaltung. */
function formatAbsenceDate(value) {
    const [year, month, day] = value.split('-').map(Number);
    return new Intl.DateTimeFormat('de-DE').format(new Date(year, month - 1, day));
}

/** Rendert die vollständige Abwesenheitsliste nur für die Teamleitung. */
function renderAbsenceManagement() {
    const body = document.querySelector('#team-absences-body');
    const section = document.querySelector('#absence-admin-panel');
    if (!body || !section) return;
    section.hidden = !canManageShifts || isOwnScheduleView || document.body.classList.contains('monitoring-page');
    if (section.hidden) return;
    const categoryLabels = {
        urlaub: 'Urlaub',
        fortbildung: 'Fortbildung',
        freizeit: 'Freizeit',
        sonstiges: 'Sonstiges'
    };
    const statusLabels = { fest: 'Fest', vorlaeufig: 'Vorläufig' };
    body.innerHTML = managedTeamAbsences.length ? managedTeamAbsences.map((absence) => `
        <tr>
            <td>${escapeHtml(absence.employeeName)}</td>
            <td>${escapeHtml(formatAbsenceDate(absence.startDate))}–${escapeHtml(formatAbsenceDate(absence.endDate))}</td>
            <td>${escapeHtml(categoryLabels[absence.absenceCategory] || 'Sonstiges')}</td>
            <td>${escapeHtml(statusLabels[absence.absenceStatus] || 'Fest')}</td>
            <td class="member-actions">
                <button class="button secondary small" type="button" data-absence-edit="${escapeHtml(absence.id)}">Ändern</button>
                <button class="button danger small" type="button" data-absence-delete="${escapeHtml(absence.id)}">Löschen</button>
            </td>
        </tr>`).join('') : '<tr><td colspan="5">Noch keine Abwesenheiten eingetragen.</td></tr>';
}

/** Lädt Kalender- und Verwaltungsdaten neu. */
async function refreshAbsences() {
    await loadTeamAbsences(activeTeamId);
    renderApp();
}

/** Speichert eine neue Abwesenheit oder die Änderungen eines bestehenden Eintrags. */
async function handleAbsenceSubmit(event) {
    event.preventDefault();
    if (!activeTeamId || !canManageShifts) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const message = document.querySelector('#absence-message');
    const button = form.querySelector('button[type="submit"]');
    const absenceId = document.querySelector('#absence-id').value;
    const payload = {
        employee_id: Number(data.get('employee_id')),
        start_date: String(data.get('start_date')),
        end_date: String(data.get('end_date')),
        absence_category: String(data.get('absence_category')),
        absence_status: String(data.get('absence_status'))
    };
    button.disabled = true;
    message.textContent = 'Abwesenheit wird gespeichert …';
    message.classList.remove('error');
    try {
        if (absenceId) await updateTeamAbsence(activeTeamId, absenceId, payload);
        else await createTeamAbsence(activeTeamId, payload);
        form.reset();
        document.querySelector('#absence-id').value = '';
        document.querySelector('#absence-submit').textContent = 'Abwesenheit speichern';
        document.querySelector('#absence-cancel-edit').hidden = true;
        await refreshAbsences();
        await loadMonthPlanStatus();
        renderApp();
        message.textContent = 'Die Abwesenheit wurde gespeichert. Der Kalender wurde aktualisiert.';
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    } finally {
        button.disabled = false;
    }
}

/** Verarbeitet Ändern und Löschen aus der Teamleitungs-Abwesenheitsliste. */
async function handleAbsenceManagementClick(event) {
    const editButton = event.target.closest('[data-absence-edit]');
    const deleteButton = event.target.closest('[data-absence-delete]');
    if (!activeTeamId || !canManageShifts) return;
    if (editButton) {
        const absence = managedTeamAbsences.find((item) => String(item.id) === editButton.dataset.absenceEdit);
        if (!absence) return;
        document.querySelector('#absence-id').value = absence.id;
        document.querySelector('#absence-employee').value = absence.employeeId;
        document.querySelector('#absence-start').value = absence.startDate;
        document.querySelector('#absence-end').value = absence.endDate;
        document.querySelector('#absence-category').value = ['urlaub', 'fortbildung', 'freizeit', 'sonstiges'].includes(absence.absenceCategory) ? absence.absenceCategory : 'sonstiges';
        document.querySelector('#absence-status').value = absence.absenceStatus || 'fest';
        document.querySelector('#absence-submit').textContent = 'Änderungen speichern';
        document.querySelector('#absence-cancel-edit').hidden = false;
        document.querySelector('#absence-message').textContent = 'Eintrag wird bearbeitet. Änderungen werden erst nach dem Speichern übernommen.';
        document.querySelector('#absence-admin-panel').scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
    }
    if (deleteButton) {
        const absence = managedTeamAbsences.find((item) => String(item.id) === deleteButton.dataset.absenceDelete);
        if (!absence || !window.confirm(`Abwesenheit von ${absence.employeeName} (${formatAbsenceDate(absence.startDate)} bis ${formatAbsenceDate(absence.endDate)}) löschen?`)) return;
        deleteButton.disabled = true;
        try {
            await deleteTeamAbsence(activeTeamId, absence.id);
            await refreshAbsences();
            await loadMonthPlanStatus();
            renderApp();
            document.querySelector('#absence-message').textContent = 'Die Abwesenheit wurde gelöscht.';
        } catch (error) {
            const message = document.querySelector('#absence-message');
            message.textContent = error.message;
            message.classList.add('error');
            deleteButton.disabled = false;
        }
    }
}

/**
 * Lädt die Teammitglieder vom Backend und zeigt Fehler in der Verwaltungsansicht.
 * @param {number} teamId ID des Teams.
 * @returns {Promise<void>} Wird nach dem Rendern der Mitgliederliste abgeschlossen.
 */
async function loadTeamMembers(teamId) {
    const message = document.querySelector('#team-member-message');
    try {
        const members = await fetchTeamMembers(teamId);
        teamMembers = members.filter((member) => member.is_active);
        renderShiftEmployeeOptions();
        renderEmployeeColorFilter();
        const absenceEmployee = document.querySelector('#absence-employee');
        if (absenceEmployee) {
            absenceEmployee.innerHTML = '<option value="">Mitarbeiter auswählen</option>' + teamMembers
                .map((member) => `<option value="${escapeHtml(member.id)}">${escapeHtml(member.display_name)}</option>`)
                .join('');
        }
        renderTeamMembers(members);
        await loadTeamMobileDevices(teamId);
        message.textContent = `${members.length} Teammitglied(er) geladen.`;
        message.classList.remove('error');
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    }
}

/**
 * Lädt und rendert die im ausgewählten Team registrierten App-Installationen.
 * Der Server begrenzt die Liste zusätzlich auf aktive Mitglieder des Teams.
 */
async function loadTeamMobileDevices(teamId) {
    const body = document.querySelector('#team-mobile-devices-body');
    const message = document.querySelector('#team-mobile-devices-message');
    if (!body || !message) return;

    message.textContent = 'Registrierte Geräte werden geladen …';
    message.classList.remove('error');
    try {
        const devices = await fetchTeamMobileDevices(teamId);
        if (!devices.length) {
            body.innerHTML = '<tr><td colspan="6">Für Mitglieder dieses Teams sind derzeit keine Mobilgeräte registriert.</td></tr>';
        } else {
            body.innerHTML = devices.map((device) => {
                const platform = device.platform === 'ios' ? 'iOS' : 'Android';
                const lastSeen = device.last_seen_at
                    ? new Date(device.last_seen_at.replace(' ', 'T') + 'Z').toLocaleString('de-DE')
                    : 'Noch keine Aktivität';
                let status = 'Aktiv';
                if (device.revoked_at) status = 'Vom Mitarbeiter global widerrufen';
                else if (device.team_status === 'blocked') status = 'Vorübergehend gesperrt';
                else if (device.team_status === 'revoked') status = 'Für dieses Team dauerhaft widerrufen';

                let actions = '—';
                if (!device.revoked_at && device.team_status !== 'revoked') {
                    actions = device.team_status === 'blocked'
                        ? `<button class="button secondary small" type="button" data-team-device-action="unblock" data-team-device-id="${escapeHtml(device.id)}">Sperre aufheben</button>
                           <button class="button danger small" type="button" data-team-device-action="revoke" data-team-device-id="${escapeHtml(device.id)}">Dauerhaft widerrufen</button>`
                        : `<button class="button secondary small" type="button" data-team-device-action="block" data-team-device-id="${escapeHtml(device.id)}">Vorübergehend sperren</button>
                           <button class="button danger small" type="button" data-team-device-action="revoke" data-team-device-id="${escapeHtml(device.id)}">Dauerhaft widerrufen</button>`;
                }
                return `<tr>
                    <td>${escapeHtml(device.display_name)}</td>
                    <td>${escapeHtml(device.device_name)}</td>
                    <td>${platform}</td>
                    <td>${escapeHtml(device.app_version || '—')}</td>
                    <td>${escapeHtml(lastSeen)}</td>
                    <td><span>${escapeHtml(status)}</span><div class="device-admin-actions">${actions}</div></td>
                </tr>`;
            }).join('');
        }
        message.textContent = `${devices.length} registrierte Geräte im Team.`;
    } catch (error) {
        body.innerHTML = '<tr><td colspan="6">Die Geräteliste konnte nicht geladen werden.</td></tr>';
        message.textContent = error.message;
        message.classList.add('error');
    }
}

/** Führt eine bestätigte teambezogene Geräteaktion aus und aktualisiert die Liste. */
async function handleTeamMobileDeviceAction(event, teamId) {
    const button = event.target.closest('[data-team-device-action]');
    if (!button) return;
    const action = button.dataset.teamDeviceAction;
    const deviceId = button.dataset.teamDeviceId;
    if (action === 'revoke' && !window.confirm(
        'Die Nutzung dieser App-Installation für dieses Team dauerhaft widerrufen? ' +
        'Diese Maßnahme kann nicht durch die Teamleitung aufgehoben werden. Andere Teams bleiben unberührt.'
    )) return;
    if (action === 'block' && !window.confirm(
        'Dieses Gerät vorübergehend für das ausgewählte Team sperren? Der Zugang zu anderen Teams bleibt bestehen.'
    )) return;

    button.disabled = true;
    const message = document.querySelector('#team-mobile-devices-message');
    try {
        await manageTeamMobileDevice(teamId, deviceId, action);
        await loadTeamMobileDevices(teamId);
        message.textContent = action === 'block' ? 'Gerät für dieses Team vorübergehend gesperrt.'
            : action === 'unblock' ? 'Die Sperre für dieses Team wurde aufgehoben.'
            : 'Die Nutzung für dieses Team wurde dauerhaft widerrufen.';
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
        button.disabled = false;
    }
}

/**
 * Legt über das Teamleiterformular ein neues Benutzerkonto an.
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
 * Erzeugt nach Bestätigung alle drei täglichen offenen Dienste für ein ganzes Pooljahr.
 * Die API verhindert die Erzeugung, wenn im gewählten Jahr bereits Dienste existieren.
 * @returns {Promise<void>}
 */
async function handleGeneratePoolYear() {
    if (!activeTeamId) return;
    const year = Number(document.querySelector('#pool-plan-year').value);
    const confirmed = window.confirm(
        `Den vollständigen Poolplan vom 01.01.${year} bis 31.12.${year} erzeugen? ` +
        'Für jeden Tag werden Früh-, Spät- und Nachtdienst als offene Dienste angelegt. ' +
        'Bereits vorhandene Dienste in diesem Jahr verhindern die Erzeugung.'
    );
    if (!confirmed) return;

    const button = document.querySelector('#generate-pool-year');
    const message = document.querySelector('#pool-plan-message');
    button.disabled = true;
    message.textContent = 'Poolplan wird erzeugt …';
    message.classList.remove('error');
    try {
        const result = await generateTeamPoolYear(activeTeamId, year);
        currentMonth = new Date(year, 0, 1);
        state.shifts = await fetchTeamShifts(activeTeamId, getCurrentMonthKey());
        teamAbsences = await fetchTeamAbsences(activeTeamId, getCurrentMonthKey());
        await loadMonthPlanStatus();
        renderApp();
        message.textContent =
            `Poolplan gespeichert: ${result.created} offene Dienste für ${year}. Januar ${year} wird jetzt im Kalender angezeigt.`;
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('error');
    } finally {
        button.disabled = false;
    }
}

/**
 * Druckt genau den ausgewählten Monatskalender ohne Navigation und übrige Dashboard-Bereiche.
 * Der Browser bietet anschließend auch das Speichern als PDF an.
 * @param {MouseEvent} event Klick auf die Druckschaltfläche.
 * @returns {void}
 */
function handleCalendarPrint(event) {
    const button = event.currentTarget;
    const targetId = button.dataset.printCalendar;
    const target = targetId ? document.getElementById(targetId) : null;
    if (!target || !target.closest('section')) return;

    const cleanup = () => {
        document.body.classList.remove('printing-calendar');
        delete document.body.dataset.printTarget;
        delete document.body.dataset.printTitle;
    };

    // Der Monatsname wird als Drucküberschrift oberhalb des Kalenders ausgegeben.
    document.body.dataset.printTarget = targetId;
    document.body.dataset.printTitle = document.querySelector('#month-heading')?.textContent?.trim() || 'Dienstplan';
    document.body.classList.add('printing-calendar');
    window.addEventListener('afterprint', cleanup, { once: true });
    window.print();
}

/**
 * Registriert alle Ereignisbehandler und rendert den initialen Zustand.
 * @param {object} user Angemeldeter Benutzer mit seinen Teamrollen.
 * @returns {void}
 */
async function initializeApplication(user) {
    const icalExportButton = document.querySelector('#ical-export-button');
    if (icalExportButton) icalExportButton.addEventListener('click', exportCurrentMonthIcal);
    document.querySelectorAll('[data-print-calendar]').forEach((button) => {
        button.addEventListener('click', handleCalendarPrint);
    });
    const teamCreateForm = document.querySelector('#team-create-form');
    if (teamCreateForm) {
        const teamCreatePanel = document.querySelector('#team-create-panel');
        if (teamCreatePanel) teamCreatePanel.hidden = !user?.teams?.some((team) => team.roles.includes('team_lead'));
        teamCreateForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const data = new FormData(teamCreateForm);
            const message = document.querySelector('#team-create-message');
            const button = teamCreateForm.querySelector('button[type="submit"]');
            button.disabled = true;
            message.textContent = 'Team wird angelegt …';
            try {
                const teamId = await createTeam(String(data.get('name')).trim());
                message.textContent = 'Team wurde angelegt. Die neue Teamansicht wird geöffnet …';
                window.location.href = `/verwaltung.php?team_id=${encodeURIComponent(teamId)}`;
            } catch (error) {
                message.textContent = error.message;
                message.classList.add('error');
            } finally {
                button.disabled = false;
            }
        });
    }

    // Die Teamleitung wählt das Modell des Teams. Ein Wechsel ist nur vor dem ersten Dienst möglich.
    const scheduleModelForm = document.querySelector('#schedule-model-form');
    if (scheduleModelForm) {
        scheduleModelForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!activeTeamId) return;
            const select = document.querySelector('#schedule-model-select');
            const message = document.querySelector('#schedule-model-message');
            const button = scheduleModelForm.querySelector('button[type="submit"]');
            button.disabled = true;
            message.textContent = 'Dienstplanmodell wird gespeichert …';
            try {
                await saveTeamScheduleModel(activeTeamId, String(select.value));
                message.textContent = 'Das Dienstplanmodell wurde gespeichert. Die Verwaltung wird aktualisiert …';
                window.location.href = `/verwaltung.php?team_id=${encodeURIComponent(activeTeamId)}`;
            } catch (error) {
                message.textContent = error.message;
                message.classList.add('error');
            } finally {
                button.disabled = false;
            }
        });
    }

    const absenceForm = document.querySelector('#team-absence-form');
    if (absenceForm) {
        absenceForm.addEventListener('submit', handleAbsenceSubmit);
        document.querySelector('#team-absences-body').addEventListener('click', handleAbsenceManagementClick);
        document.querySelector('#absence-cancel-edit').addEventListener('click', () => {
            absenceForm.reset();
            document.querySelector('#absence-id').value = '';
            document.querySelector('#absence-submit').textContent = 'Abwesenheit speichern';
            document.querySelector('#absence-cancel-edit').hidden = true;
            document.querySelector('#absence-message').textContent = '';
        });
    }

    const poolShiftForm = document.querySelector('#pool-shift-form');
    if (poolShiftForm) {
        poolShiftForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!activeTeamId) return;
            const data = new FormData(poolShiftForm);
            const message = document.querySelector('#pool-shift-message');
            const button = poolShiftForm.querySelector('button[type="submit"]');
            button.disabled = true;
            message.textContent = 'Offener Dienst wird gespeichert …';
            try {
                await createPoolShift(activeTeamId, { date: String(data.get('date')), typeCode: String(data.get('typeCode')) });
                state.shifts = await fetchTeamShifts(activeTeamId, getCurrentMonthKey());
                renderApp();
                message.textContent = 'Der Dienst wurde im Pool bereitgestellt.';
                poolShiftForm.reset();
                document.querySelector('#pool-shift-date').value = toDateKey(new Date());
            } catch (error) {
                message.textContent = error.message;
                message.classList.add('error');
            } finally {
                button.disabled = false;
            }
        });
    }
    document.querySelector('#shift-form').addEventListener('submit', handleShiftSubmit);
    document.querySelector('#shift-type').addEventListener('change', applySelectedShiftType);
    document.querySelector('#shift-type-form').addEventListener('submit', handleShiftTypeSubmit);
    document.querySelector('#monthly-hours-form').addEventListener('submit', handleMonthlyHoursSubmit);
    const hoursUnitSelect = document.querySelector('#hours-unit');
    if (hoursUnitSelect) hoursUnitSelect.addEventListener('change', updateContractHoursInputLabel);
    const nightCreditForm = document.querySelector('#night-shift-credit-form');
    if (nightCreditForm) nightCreditForm.addEventListener('submit', handleNightShiftCreditSubmit);
    const monitoringYear = document.querySelector('#monitoring-year');
    if (monitoringYear) {
        const queryYear = new URLSearchParams(window.location.search).get('year');
        const selectedYear = /^\d{4}$/.test(queryYear || '') ? Number(queryYear) : currentMonth.getFullYear();
        const firstYear = Math.min(new Date().getFullYear() - 3, selectedYear);
        const lastYear = Math.max(new Date().getFullYear() + 5, selectedYear);
        monitoringYear.innerHTML = Array.from({ length: lastYear - firstYear + 1 }, (_, index) => firstYear + index)
            .map((year) => `<option value="${year}">${year}</option>`).join('');
        monitoringYear.value = String(selectedYear);
        monitoringYear.addEventListener('change', () => {
            if (activeTeamId) loadMonitoringData(activeTeamId, Number(monitoringYear.value));
        });
    }
    const backupYear = document.querySelector('#plan-backup-year');
    if (backupYear) {
        const queryYear = new URLSearchParams(window.location.search).get('year');
        const selectedYear = /^\\d{4}$/.test(queryYear || '') ? Number(queryYear) : currentMonth.getFullYear();
        const firstYear = Math.min(new Date().getFullYear() - 3, selectedYear);
        const lastYear = Math.max(new Date().getFullYear() + 5, selectedYear);
        backupYear.innerHTML = Array.from({ length: lastYear - firstYear + 1 }, (_, index) => firstYear + index)
            .map((year) => `<option value="${year}">${year}</option>`).join('');
        backupYear.value = String(selectedYear);
        backupYear.addEventListener('change', () => {
            if (activeTeamId) loadPlanBackups(activeTeamId, Number(backupYear.value));
        });
    }
    document.querySelector('#plan-backup-create')?.addEventListener('click', handlePlanBackupCreate);
    document.querySelector('#plan-backup-restore')?.addEventListener('click', handlePlanBackupRestore);

    const monitoringPanel = document.querySelector('#monitoring-panel');
    if (monitoringPanel) monitoringPanel.hidden = !document.body.classList.contains('monitoring-page');
    document.querySelector('#hours-effective-month').value = getCurrentMonthKey();
    updateContractHoursInputLabel();
    document.querySelector('#shift-types-body').addEventListener('click', handleShiftTypeAdminClick);
    renderShiftTypeOptions();
    renderShiftTypeAdmin();
    document.querySelector('#shift-calendar').addEventListener('click', async (event) => {
        if (await handlePoolAssign(event)) return;
        if (await handlePoolRelease(event)) return;
        if (await handlePoolClaim(event)) return;
        if (handleFreeRequestOpen(event)) return;
        if (handleShiftSwapOpen(event)) return;
        handleDeleteShift(event);
    });
    const swapForm = document.querySelector('#shift-swap-form');
    if (swapForm) swapForm.addEventListener('submit', handleShiftSwapSubmit);
    const swapRecipientMonth = document.querySelector('#swap-recipient-month');
    if (swapRecipientMonth) swapRecipientMonth.addEventListener('change', handleSwapRecipientMonthChange);
    const swapClose = document.querySelector('#shift-swap-close');
    if (swapClose) swapClose.addEventListener('click', () => {
        document.querySelector('#shift-swap-dialog').close();
        swapForm.reset();
        document.querySelector('#shift-swap-submit').hidden = false;
        swapClose.textContent = 'Abbrechen';
    });
    const employeeSwapsBody = document.querySelector('#employee-shift-swaps-body');
    if (employeeSwapsBody) employeeSwapsBody.addEventListener('click', handleShiftSwapResponse);
    const teamSwapsBody = document.querySelector('#team-shift-swaps-body');
    if (teamSwapsBody) teamSwapsBody.addEventListener('click', handleShiftSwapApply);
    const ntfyBody = document.querySelector('#ntfy-notifications-body');
    if (ntfyBody) ntfyBody.addEventListener('click', handleNtfyRetry);
    // Entscheidungsaktionen der Teamleitung werden delegiert, damit Tabellenzeilen neu gerendert werden können.
    const freeRequestsBody = document.querySelector('#free-requests-body');
    if (freeRequestsBody) {
        freeRequestsBody.addEventListener('click', handleFreeRequestDecision);
    }
    // Die Verwaltungsseite kann ohne Mitarbeiter-Antragsdialog geladen werden.
    // Eventhandler daher nur registrieren, wenn die jeweilige Dialogkomponente vorhanden ist.
    const freeRequestForm = document.querySelector('#free-request-form');
    const freeRequestClose = document.querySelector('#free-request-close');
    if (freeRequestForm && freeRequestClose) {
        freeRequestForm.addEventListener('submit', handleFreeRequestSubmit);
        freeRequestClose.addEventListener('click', () => {
            const dialog = document.querySelector('#free-request-dialog');
            dialog.close();
            freeRequestForm.reset();
            document.querySelector('#free-request-submit').hidden = false;
            freeRequestClose.textContent = 'Abbrechen';
        });
    }
    const employeeColorFilter = document.querySelector('#employee-color-filter');
    if (employeeColorFilter) employeeColorFilter.addEventListener('change', handleEmployeeColorFilterChange);
    document.querySelector('#previous-month').addEventListener('click', showPreviousMonth);
    document.querySelector('#next-month').addEventListener('click', showNextMonth);
    // Der Rotationsjahresplan wird ausschließlich über die eigenständige Jahresplanungsseite erzeugt.
    const generatePoolButton = document.querySelector('#generate-pool-year');
    if (generatePoolButton) generatePoolButton.addEventListener('click', handleGeneratePoolYear);
    document.querySelector('#plan-status-save').addEventListener('click', handleMonthPlanStatusSave);

    document.querySelector('#shift-date').value = toDateKey(new Date());

    // Teamleitungen können zwischen ihrer Verwaltungsansicht und der normalen Mitarbeiteransicht wechseln.
    isOwnScheduleView = new URLSearchParams(window.location.search).get('view') === 'own';
    document.body.classList.toggle('employee-view', isOwnScheduleView);

    // Das aktive Team kann über den Teamwähler oder den URL-Parameter team_id gewählt werden.
    // Jede Teamrolle wird separat ausgewertet, damit Rechte nicht zwischen Teams übertragen werden.
    currentUserId = user?.id !== undefined && user?.id !== null ? String(user.id) : null;
    const availableTeams = Array.isArray(user?.teams) ? user.teams : [];
    const requestedTeamId = new URLSearchParams(window.location.search).get('team_id');
    const activeTeam = availableTeams.find((team) => String(team.id) === String(requestedTeamId))
        ?? availableTeams.find((team) => team.roles.includes('team_lead'))
        ?? availableTeams[0]
        ?? null;
    const leadTeam = activeTeam?.roles?.includes('team_lead') ? activeTeam : null;
    activeTeamId = activeTeam ? Number(activeTeam.id) : null;
    canManageShifts = Boolean(leadTeam);
    canRequestShiftSwap = Boolean(activeTeam?.roles?.includes('employee'));

    let scheduleModelStatus = null;
    if (leadTeam && activeTeamId) {
        try {
            scheduleModelStatus = await fetchTeamScheduleModelStatus(activeTeamId);
            // Die API liefert den Datenbankstand; damit funktionieren auch ältere Sitzungen,
            // deren gespeicherte Teamdaten noch kein schedule_model enthalten.
            activeTeam.schedule_model = scheduleModelStatus.schedule_model;
            activeScheduleModel = scheduleModelStatus.schedule_model;
        } catch (error) {
            console.warn('Dienstplanmodell konnte nicht geladen werden.', error);
        }
    }

    // Bei mehreren Teammitgliedschaften kann ohne erneute Anmeldung umgeschaltet werden.
    const teamSelector = document.querySelector('#team-selector');
    if (teamSelector && availableTeams.length > 1) {
        teamSelector.innerHTML = availableTeams.map((team) =>
            `<option value="${escapeHtml(team.id)}">${escapeHtml(team.name)} – ${team.schedule_model === 'pool' ? 'Poolmodell' : 'Rotation'}</option>`
        ).join('');
        teamSelector.value = String(activeTeamId ?? '');
        teamSelector.hidden = false;
        teamSelector.addEventListener('change', () => {
            const parameters = new URLSearchParams(window.location.search);
            parameters.set('team_id', teamSelector.value);
            parameters.delete('view');
            window.location.href = `${window.location.pathname}?${parameters.toString()}`;
        });
    }
    // Der Verwaltungslink ist ausschließlich für Teamleitungen sichtbar.
    const managementLink = document.querySelector('#management-link');
    if (managementLink) managementLink.hidden = !leadTeam || isOwnScheduleView;
    const monitoringLink = document.querySelector('#monitoring-link');
    if (monitoringLink) monitoringLink.hidden = !leadTeam || isOwnScheduleView || document.body.classList.contains('monitoring-page');
    const ownScheduleLink = document.querySelector('#own-schedule-link');
    if (ownScheduleLink) ownScheduleLink.hidden = !leadTeam || isOwnScheduleView;
    if (ownScheduleLink && activeTeamId) ownScheduleLink.href = `/?view=own&team_id=${encodeURIComponent(activeTeamId)}`;
    const teamLeadViewLink = document.querySelector('#team-lead-view-link');
    if (teamLeadViewLink) teamLeadViewLink.hidden = !leadTeam || !isOwnScheduleView;
    if (teamLeadViewLink && activeTeamId) teamLeadViewLink.href = `/?team_id=${encodeURIComponent(activeTeamId)}`;
    // Auf der Verwaltungsseite führt der Rückweg immer zur Dienstplanübersicht.
    const dashboardLink = document.querySelector('#dashboard-link');
    if (dashboardLink) dashboardLink.hidden = false;
    // Der direkte Aufruf der Verwaltungsseite durch Mitarbeiter zeigt keinen Verwaltungsinhalt.
    const adminAccessDenied = document.querySelector('#admin-access-denied');
    if (adminAccessDenied && !leadTeam) adminAccessDenied.hidden = false;
    document.querySelector('#shift-entry-panel').hidden = !leadTeam || isOwnScheduleView || activeTeam?.schedule_model === 'pending';
    const poolPanel = document.querySelector('#pool-shift-entry-panel');
    if (poolPanel) poolPanel.hidden = !leadTeam || activeTeam?.schedule_model !== 'pool' || isOwnScheduleView;
    document.querySelector('#calendar-description').textContent = isOwnScheduleView
        ? 'Dein persönlicher Dienstplan. Eigene Dienste sind rot hervorgehoben; die übrigen Dienste werden neutral angezeigt.'
        : 'Monatsübersicht des gemeinsamen Team-Dienstplans. Eigene Dienste sind rot hervorgehoben.';

    // Mitarbeiter erhalten eine bewusst reduzierte, reine Dienstplanansicht.
    // Kennzahlen, Besetzungsanalyse und interne Stunden-/Verwaltungsbereiche
    // bleiben Teamleitungen vorbehalten.
    if (!leadTeam || isOwnScheduleView) {
        document.querySelector('#summary-grid').hidden = true;
        document.querySelector('#management-heading-note').hidden = true;
        document.querySelector('#coverage-panel').hidden = true;
        document.querySelector('#employee-hours-panel').hidden = true;
        document.querySelector('#calendar-description').textContent =
            'Gemeinsamer Team-Dienstplan. Deine eigenen Dienste sind rot hervorgehoben.';
    }

    if (leadTeam) {
        const colorFilterPanel = document.querySelector('#employee-color-filter-panel');
        if (colorFilterPanel) colorFilterPanel.hidden = isOwnScheduleView;
        const scheduleModelPanel = document.querySelector('#schedule-model-panel');
        if (scheduleModelPanel && scheduleModelStatus) {
            scheduleModelPanel.hidden = isOwnScheduleView || document.body.classList.contains('monitoring-page');
            const modelForm = document.querySelector('#schedule-model-form');
            const modelSelect = document.querySelector('#schedule-model-select');
            const lockedNote = document.querySelector('#schedule-model-locked-note');
            const modelMessage = document.querySelector('#schedule-model-message');
            if (modelForm && modelSelect) {
                modelForm.hidden = scheduleModelStatus.has_shifts;
                modelSelect.value = scheduleModelStatus.schedule_model === 'pending'
                    ? ''
                    : scheduleModelStatus.schedule_model;
                modelSelect.disabled = scheduleModelStatus.has_shifts;
            }
            if (lockedNote) {
                lockedNote.hidden = !scheduleModelStatus.has_shifts;
                lockedNote.textContent = `Das Modell ist festgelegt und gesperrt, weil bereits ${scheduleModelStatus.shift_count} Dienst(e) in diesem Team angelegt wurden.`;
            }
            if (modelMessage && scheduleModelStatus.schedule_model === 'pending') {
                modelMessage.textContent = 'Bitte zuerst ein Dienstplanmodell auswählen. Danach werden die passenden Vorlagen und Funktionen freigeschaltet.';
            }
        }
        const modelPending = activeTeam?.schedule_model === 'pending';
        // Die Statussteuerung ist ausschließlich für Teamleitungen sichtbar.
        document.querySelector('#plan-status-admin').hidden = !canManageShifts || isOwnScheduleView || modelPending;
        document.querySelector('#team-admin-panel').hidden = isOwnScheduleView;
        const planBackupPanel = document.querySelector('#plan-backup-panel');
        if (planBackupPanel) planBackupPanel.hidden = isOwnScheduleView || document.body.classList.contains('monitoring-page');
        const absencePanel = document.querySelector('#absence-admin-panel');
        if (absencePanel) absencePanel.hidden = isOwnScheduleView || document.body.classList.contains('monitoring-page');
        document.querySelector('#shift-type-admin-panel').hidden = isOwnScheduleView || modelPending;
        document.querySelector('#employee-hours-admin-panel').hidden = isOwnScheduleView || modelPending;
        const rotationAdminPanel = document.querySelector('#rotation-admin-panel');
        if (rotationAdminPanel) rotationAdminPanel.hidden = isOwnScheduleView || activeTeam?.schedule_model !== 'rotation';
        const poolPlanAdminPanel = document.querySelector('#pool-plan-admin-panel');
        if (poolPlanAdminPanel) poolPlanAdminPanel.hidden = isOwnScheduleView || activeTeam?.schedule_model !== 'pool';
        const nightCreditPanel = document.querySelector('#night-shift-credit-panel');
        if (nightCreditPanel) nightCreditPanel.hidden = isOwnScheduleView;
        document.querySelector('#team-members-body').addEventListener('click', handleTeamMemberAdminClick);
        const teamMobileDevicesBody = document.querySelector('#team-mobile-devices-body');
        if (teamMobileDevicesBody) {
            teamMobileDevicesBody.addEventListener('click', (event) => handleTeamMobileDeviceAction(event, leadTeam.id));
        }
        document.querySelector('#team-members-body').addEventListener('change', handleMemberColorChange);
        document.querySelector('#team-member-form').addEventListener('submit', (event) => {
            handleTeamMemberSubmit(event, leadTeam.id);
        });
        await loadTeamMembers(leadTeam.id);
        if (planBackupPanel && !isOwnScheduleView && !document.body.classList.contains('monitoring-page')) {
            await loadPlanBackups(leadTeam.id, Number(document.querySelector('#plan-backup-year')?.value || currentMonth.getFullYear()));
        }
    }

    if (!activeTeamId) {
        showFormMessage('Für dieses Benutzerkonto ist kein aktives Team hinterlegt.', true);
        return;
    }

    // Vertragssollstunden werden teamweit aus MySQL geladen; alte Browserwerte werden einmalig migriert.
    if (leadTeam) {
        try {
            const legacySourceTeam = availableTeams.find((team) => team.roles.includes('team_lead'));
            await loadTeamContractHours(activeTeamId, String(legacySourceTeam?.id) === String(activeTeamId));
        } catch (error) {
            showMonthlyHoursMessage('Zentrale Sollstunden konnten nicht geladen werden: ' + error.message, true);
        }
    }

    // Lokale Browser-Demodienste werden nicht mehr automatisch importiert.
    // Die zentrale MySQL-Datenbank ist die einzige Quelle für den Dienstplan.

    try {
        await loadTeamSettings(activeTeamId);
        state.shifts = await fetchTeamShifts(activeTeamId, getCurrentMonthKey());
        teamAbsences = await fetchTeamAbsences(activeTeamId, getCurrentMonthKey());
        if (canManageShifts && !isOwnScheduleView) managedTeamAbsences = await fetchManagedTeamAbsences(activeTeamId);
        await loadMonthPlanStatus();
        await loadFreeRequests(activeTeamId);
        await refreshNtfyNotifications();
        renderApp();

        // Die Monitoringseite lädt unabhängig vom aktuell angezeigten Monat alle
        // zwölf Monate des ausgewählten Kalenderjahres.
        const monitoringYear = document.querySelector('#monitoring-year');
        if (monitoringYear && document.body.classList.contains('monitoring-page')) {
            await loadMonitoringData(activeTeamId, Number(monitoringYear.value));
        }
    } catch (error) {
        showFormMessage(error.message, true);
    }
}

// Neue Tauschangebote und angenommene Umsetzungen werden während einer geöffneten Sitzung
// regelmäßig nachgeladen, damit Hinweise auch ohne Seitenwechsel erscheinen.
window.setInterval(() => {
    if (activeTeamId) {
        loadShiftSwaps(activeTeamId).catch((error) => {
            console.warn('Tauschangebote konnten nicht aktualisiert werden.', error);
        });
    }
}, 30000);

initializeAuth(initializeApplication);
