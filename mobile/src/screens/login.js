/** Rendert die Anmeldemaske für native App und installierbare PWA. */
export function renderLogin(root, { onLogin }) {
  root.innerHTML = `
    <main class="login-shell">
      <section class="login-card" aria-labelledby="login-title">
        <div class="login-brand" aria-hidden="true">D</div>
        <p class="eyebrow">Mitarbeiter-App</p>
        <h1 id="login-title">Dienstplanung</h1>
        <p class="login-intro">Melde dich mit deinen bekannten Zugangsdaten an.</p>
        <form id="login-form" novalidate>
          <label for="login-email">E-Mail-Adresse</label>
          <input id="login-email" name="email" type="email" autocomplete="username"
            inputmode="email" required maxlength="254" placeholder="name@beispiel.de">
          <label for="login-password">Passwort</label>
          <input id="login-password" name="password" type="password"
            autocomplete="current-password" required maxlength="1024" placeholder="Passwort">
          <p id="login-error" class="login-message" role="alert" hidden></p>
          <button id="login-submit" class="login-submit" type="submit">Anmelden</button>
        </form>
        <p class="login-security">Deine Zugangsdaten werden nicht auf dem Gerät gespeichert.</p>
      </section>
    </main>
  `;

  const form = root.querySelector('#login-form');
  const submit = root.querySelector('#login-submit');
  const message = root.querySelector('#login-error');

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    message.hidden = true;
    message.textContent = '';

    const email = form.elements.email.value.trim();
    const password = form.elements.password.value;
    if (!email || !password) {
      message.textContent = 'Bitte E-Mail-Adresse und Passwort eingeben.';
      message.hidden = false;
      return;
    }

    submit.disabled = true;
    submit.textContent = 'Anmeldung läuft …';
    try {
      await onLogin(email, password);
    } catch (error) {
      message.textContent = error.message || 'Die Anmeldung ist fehlgeschlagen.';
      message.hidden = false;
    } finally {
      submit.disabled = false;
      submit.textContent = 'Anmelden';
      form.elements.password.value = '';
    }
  });
}
