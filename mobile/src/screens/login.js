/** Rendert die Anmeldemaske mit den auf dem Gerät verfügbaren Anmeldeoptionen. */
export function renderLogin(root, { onLogin, biometricAvailable = false }) {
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
          ${biometricAvailable ? `
            <label class="login-option">
              <input id="login-biometric" type="checkbox" checked>
              <span><strong>Biometrisch entsperren</strong><small>Beim nächsten App-Start mit Fingerabdruck oder Gesicht anmelden.</small></span>
            </label>
            <label class="login-option" id="remember-option" hidden>
              <input id="login-remember" type="checkbox">
              <span><strong>Angemeldet bleiben</strong><small>Ohne biometrische Abfrage auf diesem Gerät angemeldet bleiben.</small></span>
            </label>
          ` : `
            <label class="login-option">
              <input id="login-remember" type="checkbox">
              <span><strong>Angemeldet bleiben</strong><small>Die Sitzung wird verschlüsselt auf diesem Gerät gespeichert. Jeder mit Zugriff auf das entsperrte Gerät kann die App öffnen.</small></span>
            </label>
          `}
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
  const biometricInput = root.querySelector('#login-biometric');
  const rememberInput = root.querySelector('#login-remember');
  const rememberOption = root.querySelector('#remember-option');

  if (biometricInput && rememberOption) {
    biometricInput.addEventListener('change', () => {
      rememberOption.hidden = biometricInput.checked;
      if (biometricInput.checked && rememberInput) rememberInput.checked = false;
    });
  }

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
      await onLogin(email, password, {
        biometric: Boolean(biometricInput?.checked),
        remember: Boolean(rememberInput?.checked),
      });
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
