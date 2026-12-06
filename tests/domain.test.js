import test from 'node:test';
import assert from 'node:assert/strict';
import {
    calculateDayCoverage,
    calculateShiftDuration,
    createShiftInterval,
    isValidDateKey,
    isValidTime,
    shiftsOverlap,
    timeToMinutes
} from '../public/assets/js/domain.js';

/** Prüft Zeitformat und Umrechnung in Minuten. */
test('Uhrzeiten werden validiert und umgerechnet', () => {
    assert.equal(isValidTime('06:30'), true);
    assert.equal(isValidTime('24:00'), false);
    assert.equal(timeToMinutes('06:30'), 390);
});

/** Prüft reguläre Dienste, Nachtdienste und identische Anfangs-/Endzeiten. */
test('Dienstlänge berücksichtigt Mitternacht', () => {
    assert.equal(calculateShiftDuration('06:00', '14:00'), 480);
    assert.equal(calculateShiftDuration('22:00', '06:00'), 480);
    assert.throws(() => calculateShiftDuration('08:00', '08:00'), RangeError);
});

/** Prüft die Zuordnung des Dienstendes zum Folgetag. */
test('Nachtdienst endet am Folgetag', () => {
    const interval = createShiftInterval({ date: '2026-12-04', start: '22:00', end: '06:00' });
    assert.equal(interval.start.getDate(), 4);
    assert.equal(interval.end.getDate(), 5);
});

/** Prüft, dass ein Nachtdienst vom Vortag die Zeit nach Mitternacht abdeckt. */
test('Besetzungsprüfung berücksichtigt Nachtdienst vom Vortag', () => {
    const shifts = [
        { date: '2026-12-03', start: '22:00', end: '06:00' },
        { date: '2026-12-04', start: '06:00', end: '22:00' },
        { date: '2026-12-04', start: '22:00', end: '06:00' }
    ];
    const result = calculateDayCoverage('2026-12-04', shifts);
    assert.equal(result.coveredMinutes, 1440);
    assert.equal(result.uncoveredMinutes, 0);
});

/** Prüft die minutengenaue Ermittlung einer einzelnen Besetzungslücke. */
test('Besetzungsprüfung ermittelt die genaue Lückenzeit', () => {
    const shifts = [
        { date: '2026-12-03', start: '22:00', end: '06:00' },
        { date: '2026-12-04', start: '06:00', end: '14:00' },
        { date: '2026-12-04', start: '15:30', end: '22:00' },
        { date: '2026-12-04', start: '22:00', end: '06:00' }
    ];
    const result = calculateDayCoverage('2026-12-04', shifts);
    assert.equal(result.uncoveredMinutes, 90);
});


/** Prüft Überschneidungen auch dann, wenn einer der Dienste über Mitternacht geht. */
test('Dienstüberschneidungen werden über Tagesgrenzen erkannt', () => {
    const nightShift = { date: '2026-12-04', start: '22:00', end: '06:00' };
    const nextMorning = { date: '2026-12-05', start: '05:30', end: '13:30' };
    const nextAfternoon = { date: '2026-12-05', start: '06:00', end: '14:00' };
    assert.equal(shiftsOverlap(nightShift, nextMorning), true);
    assert.equal(shiftsOverlap(nightShift, nextAfternoon), false);
});


/** Prüft gültige und ungültige Kalenderdaten einschließlich Schaltjahr. */
test('Kalenderdaten werden tatsächlich auf ihre Existenz geprüft', () => {
    assert.equal(isValidDateKey('2024-02-29'), true);
    assert.equal(isValidDateKey('2026-02-29'), false);
    assert.equal(isValidDateKey('2026-02-31'), false);
    assert.equal(isValidDateKey('04.12.2026'), false);
});
