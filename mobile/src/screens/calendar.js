const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
const MONTHS = [
  'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
  'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember',
];

/**
 * Erste UI-Stufe: Monatskalender und Umschaltung der Ansichten.
 *
 * Es werden hier absichtlich keine erfundenen Dienste angezeigt. Bis der
 * native Login und die echte API-Anbindung fertig sind, zeigt der Kalender
 * einen klaren Hinweis, dass noch keine Serverdaten geladen wurden.
 */
export function renderCalendar(root, { onLogout = null } = {}) {
  let visibleMonth = new Date();
  visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1);
  let viewMode = 'own';
  let selectedDay = null;

  function render() {
    const year = visibleMonth.getFullYear();
    const month = visibleMonth.getMonth();
    const firstDayOffset = (new Date(year, month, 1).getDay() + 6) % 7;
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const cells = [];

    for (let i = 0; i < firstDayOffset; i += 1) {
      cells.push('<div class="day-cell day-cell--empty" aria-hidden="true"></div>');
    }

    for (let day = 1; day <= daysInMonth; day += 1) {
      const date = new Date(year, month, day);
      const isToday = isSameDate(date, new Date());
      const isWeekend = date.getDay() === 0 || date.getDay() === 6;
      cells.push(`
        <button class="day-cell ${isToday ? 'day-cell--today' : ''} ${isWeekend ? 'day-cell--weekend' : ''}"
          type="button" aria-label="${day}. ${MONTHS[month]} ${year}" data-day="${day}">
          <span class="day-number">${day}</span>
        </button>
      `);
    }

    const remaining = (7 - (cells.length % 7)) % 7;
    for (let i = 0; i < remaining; i += 1) {
      cells.push('<div class="day-cell day-cell--empty" aria-hidden="true"></div>');
    }

    root.innerHTML = `
      <div class="app-shell">
        <header class="app-header">
          <div class="brand-mark" aria-hidden="true">D</div>
          <div class="brand-copy">
            <span class="eyebrow">Mitarbeiter-App</span>
            <h1>Dienstplanung</h1>
          </div>
          <button class="logout-button" type="button" data-action="logout">Abmelden</button>
        </header>

        <main class="main-content">
          <section class="calendar-section" aria-label="Dienstplankalender">
            <div class="calendar-toolbar">
              <div>
                <span class="eyebrow">Dienstplan</span>
                <h2>${MONTHS[month]} ${year}</h2>
              </div>
              <div class="month-controls">
                <button class="icon-button" type="button" data-action="previous" aria-label="Vorheriger Monat">‹</button>
                <button class="icon-button" type="button" data-action="next" aria-label="Nächster Monat">›</button>
              </div>
            </div>

            <div class="view-switch" role="group" aria-label="Kalenderansicht">
              <button type="button" data-view="own" class="${viewMode === 'own' ? 'is-active' : ''}" aria-pressed="${viewMode === 'own'}">Meine Dienste</button>
              <button type="button" data-view="team" class="${viewMode === 'team' ? 'is-active' : ''}" aria-pressed="${viewMode === 'team'}">Team</button>
            </div>

            <div class="calendar-grid" role="grid" aria-label="${MONTHS[month]} ${year}">
              ${WEEKDAYS.map((day) => `<div class="weekday" role="columnheader">${day}</div>`).join('')}
              ${cells.join('')}
            </div>

            <div class="calendar-footer">
              <button class="text-button" type="button" data-action="today">Heute anzeigen</button>
              <span class="view-label">${viewMode === 'own' ? 'Persönliche Ansicht' : 'Gemeinsamer Teamplan'}</span>
            </div>
          </section>

          <section class="selected-day-card" aria-live="polite">
            <div class="section-heading">
              <h3>${selectedDay ? `${selectedDay}. ${MONTHS[month]} ${year}` : 'Tag auswählen'}</h3>
              <span class="muted-label">${selectedDay ? 'Tagesdetails' : 'Kalender'}</span>
            </div>
            <p class="legend-placeholder">${selectedDay ? 'Für diesen Tag liegen noch keine Serverdaten vor. Nach der Anmeldung erscheinen hier Dienst, Uhrzeit, Mitarbeiterfarbe und mögliche Aktionen.' : 'Tippe auf einen Kalendertag, um später die zugehörigen Dienste und Aktionen zu sehen.'}</p>
          </section>

          <section class="notice-card" aria-live="polite">
            <div class="notice-icon" aria-hidden="true">i</div>
            <div>
              <h3>Kalender-Grundgerüst</h3>
              <p>Die Monatsnavigation und der Wechsel zwischen eigener Ansicht und Teamansicht sind vorbereitet. Dienste und Mitarbeiterfarben werden nach Einrichtung der sicheren Anmeldung aus dem PHP-Backend geladen.</p>
            </div>
          </section>

          <section class="legend-card">
            <div class="section-heading">
              <h3>Mitarbeiterfarben</h3>
              <span class="muted-label">Teamübersicht</span>
            </div>
            <p class="legend-placeholder">Die bestehende Farbzuordnung wird direkt aus den Mitarbeiterdaten übernommen. Es wird keine zweite Farbliste gepflegt.</p>
          </section>
        </main>

        <nav class="bottom-nav" aria-label="Hauptnavigation">
          <button class="bottom-nav-item is-current" type="button" aria-current="page"><span>▦</span>Kalender</button>
          <button class="bottom-nav-item" type="button" disabled><span>♡</span>Frei</button>
          <button class="bottom-nav-item" type="button" disabled><span>⇄</span>Tausch</button>
          <button class="bottom-nav-item" type="button" disabled><span>☰</span>Mehr</button>
        </nav>
      </div>
    `;

    root.querySelector('[data-action="logout"]').addEventListener('click', async () => {\n      if (onLogout) await onLogout();\n    });\n    root.querySelector('[data-action="previous"]').addEventListener('click', () => {
      visibleMonth = new Date(year, month - 1, 1);
      selectedDay = null;
      render();
    });
    root.querySelector('[data-action="next"]').addEventListener('click', () => {
      visibleMonth = new Date(year, month + 1, 1);
      selectedDay = null;
      render();
    });
    root.querySelector('[data-action="today"]').addEventListener('click', () => {
      const now = new Date();
      visibleMonth = new Date(now.getFullYear(), now.getMonth(), 1);
      selectedDay = null;
      render();
    });
    root.querySelectorAll('[data-day]').forEach((button) => {
      button.addEventListener('click', () => {
        selectedDay = Number(button.dataset.day);
        render();
      });
    });
    root.querySelectorAll('[data-view]').forEach((button) => {
      button.addEventListener('click', () => {
        viewMode = button.dataset.view;
        render();
      });
    });
  }

  render();
}

function isSameDate(left, right) {
  return left.getFullYear() === right.getFullYear()
    && left.getMonth() === right.getMonth()
    && left.getDate() === right.getDate();
}
