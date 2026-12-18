/**
 * Reine Erzeugung der Exportinhalte für iCalendar und PDF.
 * Von der UI getrennt, damit Format und Byte-Struktur automatisiert testbar bleiben.
 */

/** Escaped Text nach RFC 5545 (TEXT-Werte). */
function escapeIcalText(value) {
  return String(value ?? '')
    .replace(/\\/g, '\\\\')
    .replace(/\r?\n/g, '\\n')
    .replace(/,/g, '\\,')
    .replace(/;/g, '\\;');
}

/** Addiert einen Kalendertag ohne UTC-/Zeitzonenverschiebung. */
function addDaysToDate(dateKey, days) {
  const date = new Date(`${dateKey}T12:00:00`);
  date.setDate(date.getDate() + days);
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function formatIcalDateTime(date, time) {
  const [year, month, day] = date.split('-');
  const [hour, minute] = time.split(':');
  return `${year}${month}${day}T${hour}${minute}00`;
}

/** Liefert einen vollständigen RFC-5545-Kalendertext mit echten CRLF-Zeilenenden. */
export function buildIcalContent(shifts, monthKey, calendarName, now = new Date()) {
  const stamp = now.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}Z$/, 'Z');
  const events = shifts
    .filter((shift) => /^\d{4}-\d{2}-\d{2}$/.test(shift.date)
      && /^\d{2}:\d{2}$/.test(shift.start) && /^\d{2}:\d{2}$/.test(shift.end))
    .map((shift) => {
      const start = formatIcalDateTime(shift.date, shift.start);
      const endDate = String(shift.end) <= String(shift.start) ? addDaysToDate(shift.date, 1) : shift.date;
      const end = formatIcalDateTime(endDate, shift.end);
      const summary = shift.typeName || shift.typeCode || 'Dienst';
      const description = [shift.employeeName, `${shift.start}–${shift.end} Uhr`].filter(Boolean).join(' · ');
      return [
        'BEGIN:VEVENT',
        `UID:shift-${escapeIcalText(shift.id)}-${escapeIcalText(shift.teamId || 'team')}@planung`,
        `DTSTAMP:${stamp}`,
        `DTSTART:${start}`,
        `DTEND:${end}`,
        `SUMMARY:${escapeIcalText(summary)}`,
        `DESCRIPTION:${escapeIcalText(description)}`,
        'END:VEVENT',
      ].join('\r\n');
    });
  return [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//Dienstplanung//Mobile//DE',
    'CALSCALE:GREGORIAN',
    `X-WR-CALNAME:${escapeIcalText(calendarName)} ${monthKey}`,
    ...events,
    'END:VCALENDAR',
  ].join('\r\n') + '\r\n';
}

/**
 * Erzeugt ein minimales, aber strukturell gültiges PDF 1.4.
 * Text wird auf druckbare ASCII-Zeichen normalisiert, damit Byte-Offsets
 * und Stream-Längen im klassischen xref-Abschnitt exakt bleiben.
 */
export function buildShiftPdfContent(shift, dateLabel) {
  const normalize = (value) => String(value ?? '').normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^\x20-\x7E]/g, ' ');
  const escapePdfString = (value) => normalize(value).replace(/([\\()])/g, '\\$1');
  const lines = [
    'DIENSTPLANUNG',
    shift.typeName || shift.typeCode || 'Dienst',
    dateLabel,
    `${shift.start} - ${shift.end} Uhr`,
    shift.employeeName || '',
  ];
  const commands = ['BT', '/F1 22 Tf', '72 760 Td'];
  lines.forEach((line, index) => {
    if (index > 0) commands.push('0 -42 Td', index === 1 ? '/F1 28 Tf' : '/F1 18 Tf');
    commands.push(`(${escapePdfString(line)}) Tj`);
  });
  commands.push('ET');
  const stream = commands.join('\n');
  const streamLength = new TextEncoder().encode(stream).length;
  const objects = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    `<< /Length ${streamLength} >>\nstream\n${stream}\nendstream`,
  ];

  let pdf = '%PDF-1.4\n';
  const offsets = [0];
  objects.forEach((object, index) => {
    offsets.push(new TextEncoder().encode(pdf).length);
    pdf += `${index + 1} 0 obj\n${object}\nendobj\n`;
  });
  const xrefOffset = new TextEncoder().encode(pdf).length;
  pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
  offsets.slice(1).forEach((offset) => {
    pdf += `${String(offset).padStart(10, '0')} 00000 n \n`;
  });
  pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xrefOffset}\n%%EOF\n`;
  return pdf;
}
