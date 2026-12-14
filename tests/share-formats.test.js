import test from 'node:test';
import assert from 'node:assert/strict';
import {
  buildIcalContent,
  buildShiftPdfContent,
} from '../mobile/src/services/share-formats.js';

test('iCalendar uses real CRLF line endings and correct UTC DTSTAMP', () => {
  const ical = buildIcalContent([{
    id: 12,
    teamId: 3,
    date: '2027-01-08',
    start: '22:00',
    end: '06:00',
    typeName: 'Nacht, Bereitschaft; Dienst',
    employeeName: 'Müller',
  }], '2027-01', 'Mein Dienstplan', new Date('2027-01-01T12:34:56.789Z'));

  assert.match(ical, /^BEGIN:VCALENDAR\r\n/);
  assert.match(ical, /\r\nDTSTAMP:20270101T123456Z\r\n/);
  assert.match(ical, /\r\nDTSTART:20270108T220000\r\n/);
  assert.match(ical, /\r\nDTEND:20270109T060000\r\n/);
  assert.match(ical, /SUMMARY:Nacht\\, Bereitschaft\\; Dienst\r\n/);
  assert.match(ical, /DESCRIPTION:Müller · 22:00–06:00 Uhr\r\n/);
  assert.ok(ical.endsWith('END:VCALENDAR\r\n'));
  assert.equal(ical.includes('\\\\r\\\\n'), false);
});

test('iCalendar escapes backslashes and embedded newlines', () => {
  const ical = buildIcalContent([{
    id: 'a\\b',
    date: '2027-01-02',
    start: '06:00',
    end: '14:00',
    typeName: 'Früh\\Dienst\nZusatz',
    employeeName: 'Test',
  }], '2027-01', 'Plan', new Date('2027-01-01T00:00:00.000Z'));

  assert.match(ical, /UID:shift-a\\\\b-team@planung/);
  assert.match(ical, /SUMMARY:Früh\\\\Dienst\\nZusatz\r\n/);
});

test('PDF has a valid header, object offsets and xref pointer', () => {
  const pdf = buildShiftPdfContent({
    date: '2027-01-08',
    start: '06:00',
    end: '14:00',
    typeName: 'Frühdienst',
    employeeName: 'Müller (Team A)\\Vertretung',
  }, 'Freitag, 8. Januar 2027');

  assert.ok(pdf.startsWith('%PDF-1.4\n'));
  assert.ok(pdf.includes('(Fruhdienst) Tj'));
  assert.ok(pdf.includes('(Muller \\(Team A\\)\\\\Vertretung) Tj'));
  assert.equal(pdf.includes('\\\\n'), false);

  const xrefMatch = pdf.match(/startxref\n(\d+)\n%%EOF/);
  assert.ok(xrefMatch, 'PDF muss einen startxref-Verweis enthalten');
  const xrefOffset = Number(xrefMatch[1]);
  assert.equal(pdf.slice(xrefOffset, xrefOffset + 5), 'xref\n');

  const xrefLines = pdf.slice(xrefOffset).split('\n');
  const entryCount = Number(xrefLines[1].split(' ')[1]);
  for (let objectNumber = 1; objectNumber < entryCount; objectNumber += 1) {
    const offset = Number(xrefLines[2 + objectNumber].slice(0, 10));
    assert.equal(pdf.slice(offset, offset + String(objectNumber).length + 6), `${objectNumber} 0 obj`);
  }

  const streamMatch = pdf.match(/<< \/Length (\d+) >>\nstream\n([\s\S]*?)\nendstream/);
  assert.ok(streamMatch, 'PDF-Content-Stream muss vorhanden sein');
  assert.equal(new TextEncoder().encode(streamMatch[2]).length, Number(streamMatch[1]));
});
