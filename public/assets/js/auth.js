/**
 * Stellt die Verbindung zwischen der Browseroberfläche und der PHP-Anmeldung her.
 * Die Dienstzeiten werden über die geschützte PHP-API teambezogen in MySQL gespeichert.
 */

let csrfToken = '';
let authenticatedUser = null;

/** Escaped server values before insertion into the account-settings table. */
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[character]);
}

/**
 * Sendet eine JSON-Anfrage an die PHP-API und verarbeitet einheitliche Fehler.
 *
 * @param {string} path Relativer API-Pfad unter /api/v1/.
 * @param {object} options Fetch-Optionen einschließlich Methode und JSON-Daten.
 * @returns {Promise<object>} Dekodierte Antwort der API.
 * @throws {Error} Bei Netzwerkfehlern oder einer negativen API-Antwort.
 */
async function apiRequest(path, options = {}) {
    const method = options.method ?? 'GET';
    const headers = { Accept: 'application/json', ...(options.headers ?? {}) };

    if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }
    if (method !== 'GET' && csrfToken) {
        headers['X-CSRF-Token'] = csrfToken;
    }

    const response = await fetch(`/api/v1/${path}`, {
        method,
        headers,
        credentials: 'same-origin',
        body: options.body === undefined ? undefined : JSON.stringify(options.body)
    });

    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.success !== true) {
        const message = payload.error?.message ?? 'Die Anfrage konnte nicht verarbeitet werden.';
        const error = new Error(message);
        error.status = response.status;
        throw error;
    }

    return payload;
}

/**
 * Fordert für die aktuelle PHP-Sitzung ein CSRF-Token an.
 *
 * @returns {Promise<void>} Wird abgeschlossen, sobald das Token vorliegt.
 */
async function loadCsrfToken() {
    const payload = await apiRequest('auth/csrf');
    csrfToken = payload.csrf_token;
}

/**
 * Schaltet die Anmeldeansicht ein und die Dienstplanoberfläche aus.
 *
 * @param {string} message Optionaler Hinweis unter dem Anmeldeformular.
 * @returns {void}
 */
function showLoginView(message = '') {
    document.querySelector('#app-content').classList.remove('password-reset-only', 'account-settings-only');
    document.querySelector('#password-toggle').textContent = 'Kontoeinstellungen';
    document.querySelector('#login-view').hidden = false;
    document.querySelector('#app-content').hidden = true;
    document.querySelector('#logout-button').hidden = true;
    document.querySelector('#password-toggle').hidden = true;
    document.querySelector('#password-panel').hidden = true;
    document.querySelector('#login-message').textContent = message;
}

/**
 * Schaltet die Dienstplanoberfläche ein und zeigt das angemeldete Konto an.
 *
 * @param {object} user Benutzerinformationen aus der PHP-Sitzung.
 * @returns {void}
 */
function showApplicationView(user) {
    authenticatedUser = user;
    document.querySelector('#app-content').classList.remove('password-reset-only', 'account-settings-only');
    document.querySelector('#password-toggle').textContent = 'Kontoeinstellungen';
    document.querySelector('#login-view').hidden = true;
    document.querySelector('#app-content').hidden = false;
    document.querySelector('#logout-button').hidden = false;
    document.querySelector('#password-toggle').hidden = false;
    document.querySelector('#current-user').textContent = user.display_name;
}


/**
 * Öffnet nach einem administrativen Passwort-Reset zwingend die Passwortänderung.
 * Die eigentliche Dienstplaninitialisierung erfolgt erst nach erfolgreicher Änderung.
 */
function showForcedPasswordChange(user) {
    const panel = document.querySelector('#password-panel');
    const form = document.querySelector('#password-form');
    panel.hidden = false;
    document.querySelector('#app-content').classList.add('password-reset-only');
    document.querySelector('#password-toggle').hidden = true;
    form.querySelector('#profile-name').value = user.display_name;
    form.querySelector('#profile-email').value = user.email;
    form.querySelector('#new-password').required = true;
    form.querySelector('#confirm-password').required = true;
    document.querySelector('#password-submit').textContent = 'Neues Passwort festlegen';
    const message = document.querySelector('#password-message');
    message.textContent = 'Dein Passwort wurde zurückgesetzt. Bitte lege jetzt ein neues persönliches Passwort fest.';
    message.classList.remove('error');
}


/**
 * Meldet einen Benutzer mit E-Mail-Adresse und Passwort an der PHP-API an.
 *
 * @param {string} email E-Mail-Adresse des Kontos.
 * @param {string} password Passwort im Klartext für diese HTTPS-Anfrage.
 * @returns {Promise<object>} Angemeldete Benutzeridentität.
 */
async function login(email, password) {
    const payload = await apiRequest('auth/login', {
        method: 'POST',
        body: { email, password }
    });
    csrfToken = payload.csrf_token;
    return payload.user;
}

/**
 * Beendet die serverseitige Sitzung und verwirft das lokale CSRF-Token.
 *
 * @returns {Promise<void>} Wird nach erfolgreicher Abmeldung abgeschlossen.
 */
async function logout() {
    await apiRequest('auth/logout', { method: 'POST' });
    csrfToken = '';
    await loadCsrfToken();
    showLoginView('Sie wurden abgemeldet.');
}

/**
 * Prüft beim Seitenaufruf, ob bereits eine gültige Anmeldung besteht.
 *
 * @returns {Promise<object|null>} Benutzer oder null bei fehlender Anmeldung.
 */
async function getCurrentUser() {
    try {
        const payload = await apiRequest('auth/me');
        return payload.user;
    } catch (error) {
        if (error.status === 401) return null;
        throw error;
    }
}


/**
 * Ändert das Passwort des angemeldeten Kontos über den geschützten API-Endpunkt.
 *
 * @param {string} currentPassword Bisheriges Passwort.
 * @param {string} newPassword Neues Passwort.
 * @returns {Promise<void>} Wird nach erfolgreicher Speicherung abgeschlossen.
 */
async function updateProfile(profile) {
    const payload = await apiRequest('auth/update-profile', {
        method: 'POST',
        body: profile
    });
    csrfToken = payload.csrf_token;
    return payload.user;
}

/**
 * Lädt und rendert ausschließlich die eigenen App-Installationen des angemeldeten Benutzers.
 * Ein Fehler in der Geräteübersicht beeinträchtigt die übrigen Kontoeinstellungen nicht.
 */
async function loadOwnMobileDevices() {
    const body = document.querySelector('#own-mobile-devices-body');
    const message = document.querySelector('#own-mobile-devices-message');
    if (!body || !message) return;
    message.textContent = 'Geräte werden geladen …';
    message.classList.remove('error');
    try {
        const devices = await fetchOwnMobileDevices();
        if (!devices.length) {
            body.innerHTML = '<tr><td colspan="5">Für dieses Konto sind derzeit keine Mobilgeräte registriert.</td></tr>';
        } else {
            body.innerHTML = devices.map((device) => {
                const platform = device.platform === 'ios' ? 'iOS' : 'Android';
                const status = device.revoked_at ? 'Widerrufen' : 'Aktiv';
                const lastSeen = device.last_seen_at ? new Date(device.last_seen_at.replace(' ', 'T') + 'Z').toLocaleString('de-DE') : 'Noch keine Aktivität';
                return `<tr>
                    <td>${escapeHtml(device.device_name)}</td>
                    <td>${platform}</td>
                    <td>${escapeHtml(device.app_version || '—')}</td>
                    <td>${escapeHtml(lastSeen)}</td>
                    <td>${device.revoked_at ? status : `<button class="button danger small" type="button" data-own-device-revoke="${escapeHtml(device.id)}">Registrierung widerrufen</button>`}</td>
                </tr>`;
            }).join('');
        }
        message.textContent = `${devices.length} registrierte Geräte gefunden.`;
    } catch (error) {
        body.innerHTML = '<tr><td colspan="5">Die Geräteliste konnte nicht geladen werden.</td></tr>';
        message.textContent = error.message;
        message.classList.add('error');
    }
}

/**
 * Verknüpft Anmelde- und Abmeldeformular und startet die Sitzungsprüfung.
 *
 * @param {Function} onAuthenticated Callback zum Start der geschützten Demooberfläche.
 * @returns {Promise<void>} Wird nach Initialisierung der Authentifizierung abgeschlossen.
 */
export async function initializeAuth(onAuthenticated) {
    const loginForm = document.querySelector('#login-form');
    const logoutButton = document.querySelector('#logout-button');
    const passwordToggle = document.querySelector('#password-toggle');
    const passwordPanel = document.querySelector('#password-panel');
    const passwordForm = document.querySelector('#password-form');

    loginForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const formData = new FormData(loginForm);
        const email = String(formData.get('email')).trim();
        const password = String(formData.get('password'));

        document.querySelector('#login-submit').disabled = true;
        document.querySelector('#login-message').textContent = 'Anmeldung wird geprüft …';

        try {
            const user = await login(email, password);
            loginForm.reset();
            showApplicationView(user);
            if (user.must_change_password) showForcedPasswordChange(user);
            else onAuthenticated(user);
        } catch (error) {
            showLoginView(error.message);
        } finally {
            document.querySelector('#login-submit').disabled = false;
        }
    });

    passwordToggle.addEventListener('click', () => {
        const openSettings = passwordPanel.hidden;

        // Kontoeinstellungen sind eine eigene Ansicht: andere Dashboard-Bereiche
        // werden ausgeblendet und über den Kopfbutton kann zurückgewechselt werden.
        passwordPanel.hidden = !openSettings;
        document.querySelector('#app-content').classList.toggle('account-settings-only', openSettings);
        passwordToggle.textContent = openSettings ? 'Dienstplan' : 'Kontoeinstellungen';

        if (openSettings) {
            // Die Geräteübersicht wird erst beim Öffnen geladen, damit die
            // Kontoeinstellungen auch bei nicht verfügbaren Gerätedaten nutzbar bleiben.
            loadOwnMobileDevices();
            passwordForm.querySelector('#profile-name').value =
                document.querySelector('#current-user').textContent;
            // Die aktuelle E-Mail-Adresse wird beim Öffnen aus der Sitzung geladen.
            getCurrentUser().then((user) => {
                if (user) passwordForm.querySelector('#profile-email').value = user.email;
            }).catch((error) => {
                document.querySelector('#password-message').textContent = error.message;
            });
        }
    });

    passwordForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const data = new FormData(passwordForm);
        const currentPassword = String(data.get('current_password'));
        const newPassword = String(data.get('new_password')).trim();
        const confirmation = String(data.get('confirm_password'));
        const message = document.querySelector('#password-message');

        if (newPassword !== confirmation) {
            message.textContent = 'Die beiden neuen Passwörter stimmen nicht überein.';
            message.classList.add('error');
            return;
        }
        if (newPassword !== '' && newPassword.length < 14) {
            message.textContent = 'Das neue Passwort muss mindestens 14 Zeichen lang sein.';
            message.classList.add('error');
            return;
        }

        const button = document.querySelector('#password-submit');
        button.disabled = true;
        try {
            const user = await updateProfile({
                current_password: currentPassword,
                email: String(data.get('email')).trim(),
                display_name: String(data.get('display_name')).trim(),
                new_password: newPassword
            });
            passwordForm.reset();
            passwordForm.querySelector('#profile-name').value = user.display_name;
            passwordForm.querySelector('#profile-email').value = user.email;
            document.querySelector('#current-user').textContent = user.display_name;
            message.textContent = 'Die Kontodaten wurden gespeichert.';
            message.classList.remove('error');
            passwordPanel.hidden = true;
            document.querySelector('#app-content').classList.remove('password-reset-only', 'account-settings-only');
            passwordToggle.textContent = 'Kontoeinstellungen';
            passwordForm.querySelector('#new-password').required = false;
            passwordForm.querySelector('#confirm-password').required = false;
            document.querySelector('#password-submit').textContent = 'Kontodaten speichern';
            if (authenticatedUser?.must_change_password) {
                user.must_change_password = false;
                authenticatedUser = user;
                onAuthenticated(user);
            }
        } catch (error) {
            message.textContent = error.message;
            message.classList.add('error');
        } finally {
            button.disabled = false;
        }
    });

    const ownDevicesBody = document.querySelector('#own-mobile-devices-body');
    if (ownDevicesBody) {
        ownDevicesBody.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-own-device-revoke]');
            if (!button) return;
            const deviceId = button.dataset.ownDeviceRevoke;
            if (!window.confirm('Diese App-Installation wirklich widerrufen? Sie wird sofort abgemeldet und kann sich mit dieser Installationskennung nicht erneut anmelden.')) return;
            button.disabled = true;
            const message = document.querySelector('#own-mobile-devices-message');
            try {
                await revokeOwnMobileDevice(deviceId);
                message.textContent = 'Die Geräte-Registrierung wurde widerrufen.';
                await loadOwnMobileDevices();
            } catch (error) {
                message.textContent = error.message;
                message.classList.add('error');
                button.disabled = false;
            }
        });
    }

    logoutButton.addEventListener('click', async () => {
        logoutButton.disabled = true;
        try {
            await logout();
        } catch (error) {
            showLoginView(error.message);
        } finally {
            logoutButton.disabled = false;
        }
    });

    try {
        await loadCsrfToken();
        const user = await getCurrentUser();
        if (user) {
            showApplicationView(user);
            if (user.must_change_password) showForcedPasswordChange(user);
            else onAuthenticated(user);
        } else {
            showLoginView();
        }
    } catch (error) {
        showLoginView(`Backend nicht erreichbar: ${error.message}`);
    }
}


/**
 * Erstellt ein neues Team ohne vorab festgelegtes Dienstplanmodell.
 * Die Teamleitung des neuen Teams wählt das Modell anschließend in der Verwaltung.
 * @param {string} name Name des neuen Teams.
 * @returns {Promise<number>} ID des neu angelegten Teams.
 */
export async function createTeam(name) {
    const payload = await apiRequest('team/create', {
        method: 'POST',
        body: { name }
    });
    return Number(payload.team_id);
}

/**
 * Lädt den Modellstatus einschließlich einer teamweiten Prüfung auf vorhandene Dienste.
 * @param {number} teamId ID des Teams.
 * @returns {Promise<{schedule_model:string,has_shifts:boolean,shift_count:number}>}
 */
export async function fetchTeamScheduleModelStatus(teamId) {
    return apiRequest(`team/schedule-model?team_id=${encodeURIComponent(teamId)}`);
}

/**
 * Speichert die Modellentscheidung der angemeldeten Teamleitung.
 * Der Server verweigert Änderungen, sobald Dienste im Team existieren.
 * @param {number} teamId ID des Teams.
 * @param {'rotation'|'pool'} scheduleModel Gewähltes Dienstplanmodell.
 * @returns {Promise<object>} Aktualisierter Modellstatus.
 */
export async function saveTeamScheduleModel(teamId, scheduleModel) {
    return apiRequest('team/schedule-model', {
        method: 'POST',
        body: { team_id: teamId, schedule_model: scheduleModel }
    });
}

/**
 * Lädt die Mitgliederliste eines Teams über den geschützten Teamleiter-Endpunkt.
 *
 * @param {number} teamId ID des ausgewählten Teams.
 * @returns {Promise<Array<object>>} Mitglieder mit ihren teambezogenen Rollen.
 */
/** Lädt die eigenen registrierten App-Installationen des angemeldeten Kontos. */
export async function fetchOwnMobileDevices() {
    const payload = await apiRequest('account/mobile-devices');
    return payload.devices;
}

/** Widerruft die Registrierung einer eigenen App-Installation teamübergreifend. */
export async function revokeOwnMobileDevice(deviceId) {
    await apiRequest(`account/mobile-devices/${encodeURIComponent(deviceId)}`, { method: 'DELETE' });
}

/** Lädt alle registrierten Geräte aktiver Mitglieder eines Teams (nur Teamleitung). */
export async function fetchTeamMobileDevices(teamId) {
    const payload = await apiRequest(`team/mobile-devices?team_id=${encodeURIComponent(teamId)}`);
    return payload.devices;
}

/** Ändert den teambezogenen Gerätestatus (sperren, entsperren oder dauerhaft widerrufen). */
export async function manageTeamMobileDevice(teamId, deviceId, action) {
    const payload = await apiRequest('team/mobile-devices/manage', {
        method: 'POST',
        body: { team_id: teamId, device_id: deviceId, action }
    });
    return payload.status;
}

export async function fetchTeamMembers(teamId) {
    const payload = await apiRequest(`team/members?team_id=${encodeURIComponent(teamId)}`);
    return payload.members;
}

/**
 * Legt über die PHP-API ein neues Mitarbeiterkonto im angegebenen Team an.
 *
 * @param {number} teamId ID des Teams.
 * @param {object} member Kontodaten einschließlich Initialpasswort und optionaler Teamleiterrolle.
 * @returns {Promise<object>} Neu angelegtes Mitglied ohne Passwortinformationen.
 */
export async function createTeamMember(teamId, member) {
    const payload = await apiRequest('team/members', {
        method: 'POST',
        body: { team_id: teamId, ...member }
    });
    return payload.member;
}


/**
 * Lädt datenschutzreduzierte Abwesenheiten für den ausgewählten Monat.
 * Abwesenheitsgründe und interne Notizen sind nicht Teil dieser Antwort.
 *
 * @param {number} teamId Team-ID.
 * @param {string} month Monat im Format YYYY-MM.
 * @returns {Promise<Array<object>>} Kalenderdaten.
 */
export async function fetchTeamAbsences(teamId, month) {
    const payload = await apiRequest(
        `team/absences?team_id=${encodeURIComponent(teamId)}&month=${encodeURIComponent(month)}`
    );
    return payload.absences;
}

/**
 * Lädt die persönliche oder teamweite Dienstplanänderungshistorie.
 * Die Berechtigung und Datentrennung werden zusätzlich serverseitig geprüft.
 */
export async function fetchScheduleChanges(teamId, view = 'mine') {
    const payload = await apiRequest(
        `team/schedule-changes?team_id=${encodeURIComponent(teamId)}&view=${encodeURIComponent(view)}`
    );
    return payload.changes;
}

/**
 * Lädt die vollständigen Angaben für die Teamleitungsverwaltung.
 *
 * @param {number} teamId Team-ID.
 * @returns {Promise<Array<object>>} Abwesenheiten einschließlich Grund und interner Notiz.
 */
export async function fetchManagedTeamAbsences(teamId) {
    const payload = await apiRequest(`team/absences/manage?team_id=${encodeURIComponent(teamId)}`);
    return payload.absences;
}

/** Legt eine neue mehrtägige Abwesenheit an. */
export async function createTeamAbsence(teamId, absence) {
    const payload = await apiRequest('team/absences', {
        method: 'POST',
        body: { team_id: teamId, ...absence }
    });
    return payload.absence_id;
}

/** Aktualisiert eine vorhandene Abwesenheit. */
export async function updateTeamAbsence(teamId, absenceId, absence) {
    await apiRequest('team/absences/update', {
        method: 'POST',
        body: { team_id: teamId, absence_id: absenceId, ...absence }
    });
}

/** Löscht eine vorhandene Abwesenheit. */
export async function deleteTeamAbsence(teamId, absenceId) {
    await apiRequest('team/absences/delete', {
        method: 'POST',
        body: { team_id: teamId, absence_id: absenceId }
    });
}

/**
 * Lädt die Dienste des gewählten Monats aus der gemeinsamen Teamdatenbank.
 *
 * @param {number} teamId ID des Teams.
 * @param {string} month Monat im Format YYYY-MM.
 * @returns {Promise<Array<object>>} Gespeicherte Dienste.
 */
export async function fetchTeamShifts(teamId, month) {
    const payload = await apiRequest(
        `team/shifts?team_id=${encodeURIComponent(teamId)}&month=${encodeURIComponent(month)}`
    );
    return payload.shifts;
}

/**
 * Speichert einen neuen Dienst über die serverseitig geschützte Team-API.
 *
 * @param {number} teamId ID des Teams.
 * @param {object} shift Dienstangaben.
 * @returns {Promise<object>} Der dauerhaft gespeicherte Dienst.
 */
export async function createTeamShift(teamId, shift) {
    const payload = await apiRequest('team/shifts', {
        method: 'POST',
        body: { team_id: teamId, ...shift }
    });
    return payload.shift;
}

/**
 * Löscht einen Dienst aus dem gemeinsamen Team-Dienstplan.
 *
 * @param {number} teamId ID des Teams.
 * @param {string|number} shiftId ID des zu löschenden Dienstes.
 * @returns {Promise<void>} Wird nach erfolgreicher Löschung abgeschlossen.
 */
export async function deleteTeamShift(teamId, shiftId) {
    await apiRequest('team/shifts/delete', {
        method: 'POST',
        body: { team_id: teamId, shift_id: shiftId }
    });
}


/**
 * Übernimmt bisherige lokale Browserdienste einmalig in die zentrale Teamdatenbank.
 *
 * @param {number} teamId ID des Teams.
 * @param {Array<object>} shifts Bisher lokal gespeicherte Dienste.
 * @returns {Promise<{imported:number,skipped:number}>} Importstatistik.
 */
export async function importLegacyTeamShifts(teamId, shifts) {
    return apiRequest('team/shifts/import', {
        method: 'POST',
        body: { team_id: teamId, shifts }
    });
}


/** Führt eine administrative Aktion an einem Teammitglied aus. */
export async function manageTeamMember(teamId, memberId, action, extra = {}) {
    await apiRequest('team/members/manage', {
        method: 'POST',
        body: { team_id: teamId, member_id: memberId, action, ...extra }
    });
}

/** Ordnet noch nicht verknüpfte Demo-Dienste aktiven Teamkonten zu. */
export async function assignLegacyTeamShifts(teamId) {
    return apiRequest('team/shifts/assign-legacy', {
        method: 'POST',
        body: { team_id: teamId }
    });
}


/**
 * Stellt einen offenen Dienst im Pool des ausgewählten Teams bereit.
 * Die PHP-API setzt dafür die fest vereinbarten Dienst- und Ablösezeiten.
 * @param {number} teamId Team-ID.
 * @param {{date:string,typeCode:string}} shift Datum und Dienstkürzel.
 * @returns {Promise<object>} Neu angelegter offener Pooldienst.
 */
export async function createPoolShift(teamId, shift) {
    const payload = await apiRequest('team/pool-shifts', {
        method: 'POST',
        body: { team_id: teamId, ...shift }
    });
    return payload.shift;
}

/**
 * Weist einen offenen Pooldienst durch die Teamleitung einem Teammitglied zu.
 * @param {number} teamId Team-ID.
 * @param {string|number} shiftId ID des offenen Dienstes.
 * @param {string|number} memberId Zielkonto.
 * @returns {Promise<object>} Ergebnis der Zuweisung.
 */
export async function assignPoolShift(teamId, shiftId, memberId) {
    const payload = await apiRequest('team/pool-shifts/assign', {
        method: 'POST',
        body: { team_id: teamId, shift_id: shiftId, member_id: memberId }
    });
    return payload.assignment;
}

/**
 * Hebt eine bestehende Mitarbeiterzuordnung auf; der Pooldienst wird wieder offen.
 * @param {number} teamId ID des Teams.
 * @param {string|number} shiftId ID des Pooldienstes.
 * @returns {Promise<object>} Ergebnis der Freigabe.
 */
export async function releasePoolShift(teamId, shiftId) {
    const payload = await apiRequest('team/pool-shifts/release', {
        method: 'POST',
        body: { team_id: teamId, shift_id: shiftId }
    });
    return payload.release;
}

/**
 * Übernimmt einen offenen Pooldienst für den angemeldeten Mitarbeiter.
 * @param {number} teamId Team-ID.
 * @param {string|number} shiftId ID des offenen Dienstes.
 * @returns {Promise<object>} Ergebnis der erfolgreichen Zuteilung.
 */
export async function claimPoolShift(teamId, shiftId) {
    const payload = await apiRequest('team/pool-shifts/claim', {
        method: 'POST',
        body: { team_id: teamId, shift_id: shiftId }
    });
    return payload.claim;
}

/**
 * Erzeugt einen vollständigen Jahres-Poolplan mit zunächst unbesetzten Diensten.
 * @param {number} teamId ID des Poolteams.
 * @param {number} year Kalenderjahr.
 * @returns {Promise<object>} Ergebnis mit Anzahl der erzeugten offenen Dienste.
 */
export async function generateTeamPoolYear(teamId, year) {
    return apiRequest('team/pool/generate-year', {
        method: 'POST',
        body: { team_id: teamId, year }
    });
}

/** Lädt fehlgeschlagene oder noch ausstehende ntfy-Nachrichten für die Teamleitung. */
export async function fetchNtfyNotifications(teamId) {
    const payload = await apiRequest(`team/ntfy-notifications?team_id=${encodeURIComponent(teamId)}`);
    return payload.notifications;
}

/** Stößt den Versand einer einzelnen fehlgeschlagenen ntfy-Nachricht erneut an. */
export async function retryNtfyNotification(teamId, notificationId) {
    const payload = await apiRequest('team/ntfy-notifications/retry', {
        method: 'POST',
        body: { team_id: teamId, notification_id: notificationId }
    });
    return payload.result;
}

/** Lädt die offenen Frei-Anträge der Teamleitung oder eigene Anträge des Mitarbeiters. */
export async function fetchFreeRequests(teamId) {
    return apiRequest(`team/free-requests?team_id=${encodeURIComponent(teamId)}`);
}

/** Stellt einen Frei-Antrag für einen eigenen Dienst. */
export async function createFreeRequest(teamId, shiftId) {
    return apiRequest('team/free-requests', {
        method: 'POST',
        body: { team_id: teamId, shift_id: shiftId }
    });
}

/** Entscheidet einen offenen Frei-Antrag über die Teamleiter-API. */
export async function decideFreeRequest(teamId, requestId, decision) {
    const payload = await apiRequest('team/free-requests/decision', {
        method: 'POST',
        body: { team_id: teamId, request_id: requestId, decision }
    });
    return payload.decision;
}

/** Lädt persönliche Tauschangebote bzw. die offene Umsetzungsliste der Teamleitung. */
export async function fetchShiftSwaps(teamId) {
    return apiRequest(`team/shift-swaps?team_id=${encodeURIComponent(teamId)}`);
}

/** Bietet einen eigenen Dienst zum Tausch gegen einen konkreten Dienst eines Kollegen an. */
export async function createShiftSwap(teamId, offeredShiftId, recipientShiftId) {
    const payload = await apiRequest('team/shift-swaps', {
        method: 'POST',
        body: { team_id: teamId, offered_shift_id: offeredShiftId, recipient_shift_id: recipientShiftId }
    });
    return payload.offer;
}

/** Empfänger nimmt ein Tauschangebot an oder lehnt es ab. */
export async function respondShiftSwap(teamId, offerId, decision) {
    const payload = await apiRequest('team/shift-swaps/respond', {
        method: 'POST',
        body: { team_id: teamId, offer_id: offerId, decision }
    });
    return payload.offer;
}

/** Teamleitung übernimmt einen von beiden Beschäftigten angenommenen Tausch in den Dienstplan. */
export async function applyShiftSwap(teamId, offerId) {
    const payload = await apiRequest('team/shift-swaps/apply', {
        method: 'POST',
        body: { team_id: teamId, offer_id: offerId }
    });
    return payload.offer;
}

/** Lädt den Freigabestatus eines einzelnen Teammonats. */
export async function fetchMonthPlanStatus(teamId, month) {
    const payload = await apiRequest(
        `team/plan-status?team_id=${encodeURIComponent(teamId)}&month=${encodeURIComponent(month)}`
    );
    return payload.plan_status;
}

/** Setzt den Freigabestatus eines Teammonats (Teamleitung). */
export async function updateMonthPlanStatus(teamId, month, status) {
    const payload = await apiRequest('team/plan-status', {
        method: 'POST',
        body: { team_id: teamId, month, status }
    });
    return payload.plan_status;
}

/** Lädt die Sicherungshistorie eines Teams und Kalenderjahres. */
export async function fetchPlanBackups(teamId, year) {
    const payload = await apiRequest(
        `team/plan-backups?team_id=${encodeURIComponent(teamId)}&year=${encodeURIComponent(year)}`
    );
    return payload.backups;
}

/** Sichert alle noch nicht identisch gesicherten fertigen Monate des gewählten Jahres. */
export async function createPlanBackups(teamId, year) {
    return apiRequest('team/plan-backups', {
        method: 'POST',
        body: { team_id: teamId, year }
    });
}

/** Stellt eine oder mehrere ausdrücklich ausgewählte Sicherungsversionen atomar wieder her. */
export async function restorePlanBackups(teamId, backupIds) {
    const payload = await apiRequest('team/plan-backups/restore', {
        method: 'POST',
        body: { team_id: teamId, backup_ids: backupIds }
    });
    return payload.restored;
}


/**
 * Lädt die zentrale Historie der Vertragssollstunden eines Teams.
 * @param {number} teamId Team-ID.
 * @returns {Promise<Array<object>>} Zeitlich gestaffelte Sollstundenwerte.
 */
export async function fetchTeamContractHours(teamId) {
    const payload = await apiRequest(`team/contract-hours?team_id=${encodeURIComponent(teamId)}`);
    return payload.entries;
}

/**
 * Speichert eine zentrale Sollstundenänderung ab dem gewählten Monat.
 * Die Werte werden als ganzzahlige Hundertstelstunden übertragen, nicht als Fließkommazahlen.
 * @param {number} teamId Team-ID.
 * @param {object} entry Mitarbeiter, Gültigkeitsmonat und genau eine Stundenbasis.
 * @returns {Promise<object>} Gespeicherter Historieneintrag.
 */
export async function saveTeamContractHours(teamId, entry) {
    const payload = await apiRequest('team/contract-hours', {
        method: 'POST',
        body: { team_id: teamId, ...entry }
    });
    return payload.entry;
}

/** Lädt die teamweit gespeicherten Vergütungseinstellungen. */
export async function fetchTeamSettings(teamId) {
    const payload = await apiRequest(`team/settings?team_id=${encodeURIComponent(teamId)}`);
    return payload.settings;
}

/** Speichert den Anrechnungsanteil für Bereitschaftsdienste (nur Teamleitung). */
export async function saveTeamSettings(teamId, settings) {
    const payload = await apiRequest('team/settings', {
        method: 'POST',
        body: { team_id: teamId, ...settings }
    });
    return payload.settings;
}
