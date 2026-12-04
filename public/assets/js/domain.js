/**
 * Prüft, ob eine Uhrzeit dem erwarteten Format HH:MM entspricht.
 * @param {string} value Zu prüfende Uhrzeit.
 * @returns {boolean} True, wenn Stunde und Minute gültig sind.
 */
export function isValidTime(value) {
    return typeof value === 'string' && /^([01]\d|2[0-3]):[0-5]\d$/.test(value);
}

/**
 * Wandelt eine gültige Uhrzeit in Minuten seit Mitternacht um.
 * @param {string} value Uhrzeit im Format HH:MM.
 * @returns {number} Minuten seit Mitternacht.
 * @throws {TypeError} Bei ungültiger Uhrzeit.
 */
export function timeToMinutes(value) {
    if (!isValidTime(value)) throw new TypeError('Die Uhrzeit muss im Format HH:MM angegeben werden.');
    const parts = value.split(':');
    return Number(parts[0]) * 60 + Number(parts[1]);
}

/**
 * Berechnet die Dauer eines Dienstes, auch wenn er über Mitternacht hinausgeht.
 * Gleiche Anfangs- und Endzeiten werden bewusst als ungültig behandelt.
 * @param {string} start Beginn im Format HH:MM.
 * @param {string} end Ende im Format HH:MM.
 * @returns {number} Dauer in Minuten.
 * @throws {RangeError|TypeError} Bei identischen oder ungültigen Uhrzeiten.
 */
export function calculateShiftDuration(start, end) {
    const startMinutes = timeToMinutes(start);
    const endMinutes = timeToMinutes(end);
    if (startMinutes === endMinutes) throw new RangeError('Beginn und Ende dürfen nicht identisch sein.');
    return endMinutes > startMinutes ? endMinutes - startMinutes : 1440 - startMinutes + endMinutes;
}

/**
 * Formatiert ein lokales Datum als ISO-Datumsschlüssel ohne UTC-Verschiebung.
 * @param {Date} date Lokales Datum.
 * @returns {string} Datum im Format YYYY-MM-DD.
 */
export function toDateKey(date) {
    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

/**
 * Erzeugt ein absolutes Zeitintervall für einen Dienst und verschiebt Nachtdienste
 * bei Bedarf auf den Folgetag.
 * @param {{date:string,start:string,end:string}} shift Dienstangaben.
 * @returns {{start:Date,end:Date}} Start- und Endzeitpunkt.
 */
export function createShiftInterval(shift) {
    const startMinutes = timeToMinutes(shift.start);
    const endMinutes = timeToMinutes(shift.end);
    const start = new Date(`${shift.date}T${shift.start}:00`);
    const end = new Date(`${shift.date}T${shift.end}:00`);
    if (endMinutes <= startMinutes) end.setDate(end.getDate() + 1);
    return { start, end };
}

/**
 * Prüft für jeden Kalenderminutenwert, ob mindestens eine Person eingeteilt ist.
 * Nachtdienste vom Vortag werden ausdrücklich mit berücksichtigt.
 * @param {string} date Datum im Format YYYY-MM-DD.
 * @param {Array<object>} shifts Alle Dienste einschließlich angrenzender Tage.
 * @returns {{coveredMinutes:number,uncoveredMinutes:number,minimumStaff:number}} Besetzungsergebnis.
 */
export function calculateDayCoverage(date, shifts) {
    const dayStart = new Date(`${date}T00:00:00`);
    const dayEnd = new Date(dayStart);
    dayEnd.setDate(dayEnd.getDate() + 1);
    const intervals = [];

    for (const shift of shifts) {
        const interval = createShiftInterval(shift);
        if (interval.start < dayEnd && interval.end > dayStart) intervals.push(interval);
    }

    let coveredMinutes = 0;
    let minimumStaff = Number.POSITIVE_INFINITY;
    for (let minute = 0; minute < 1440; minute += 1) {
        const instant = dayStart.getTime() + minute * 60_000;
        let staffCount = 0;
        for (const interval of intervals) {
            if (interval.start.getTime() <= instant && interval.end.getTime() > instant) staffCount += 1;
        }
        if (staffCount > 0) coveredMinutes += 1;
        minimumStaff = Math.min(minimumStaff, staffCount);
    }

    return {
        coveredMinutes,
        uncoveredMinutes: 1440 - coveredMinutes,
        minimumStaff: minimumStaff === Number.POSITIVE_INFINITY ? 0 : minimumStaff
    };
}

/**
 * Sortiert Dienste chronologisch nach Startdatum und Startuhrzeit.
 * @param {object} first Erster Dienst.
 * @param {object} second Zweiter Dienst.
 * @returns {number} Vergleichswert für Array.sort().
 */
export function compareShifts(first, second) {
    return `${first.date}T${first.start}`.localeCompare(`${second.date}T${second.start}`);
}

/**
 * Prüft, ob sich zwei Dienste zeitlich überschneiden.
 * Die Berechnung verwendet absolute Zeitpunkte und erkennt deshalb auch
 * Überschneidungen zwischen einem Nachtdienst und einem Dienst am Folgetag.
 *
 * @param {object} first Erster Dienst mit Datum, Beginn und Ende.
 * @param {object} second Zweiter Dienst mit Datum, Beginn und Ende.
 * @returns {boolean} True, wenn beide Dienste einen gemeinsamen Zeitraum haben.
 */
export function shiftsOverlap(first, second) {
    const firstInterval = createShiftInterval(first);
    const secondInterval = createShiftInterval(second);
    return firstInterval.start < secondInterval.end && secondInterval.start < firstInterval.end;
}

/**
 * Prüft, ob ein Datum exakt existiert und im ISO-Format YYYY-MM-DD vorliegt.
 * Die Prüfung verhindert beispielsweise den ungültigen 31. Februar.
 *
 * @param {string} value Datumsschlüssel.
 * @returns {boolean} True bei einem real existierenden Kalenderdatum.
 */
export function isValidDateKey(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const [year, month, day] = value.split('-').map(Number);
    const date = new Date(year, month - 1, day);
    return date.getFullYear() === year
        && date.getMonth() === month - 1
        && date.getDate() === day;
}
