-- SQLite schema for a NEW, empty database.
-- Keep this schema in sync with database/schema.sql (MySQL/MariaDB).
-- Date/time values are stored as ISO-8601-compatible TEXT fields.
-- SQLite foreign-key enforcement is enabled by Database::connect().
-- Updated-at timestamps are maintained by application writes, not MySQL's ON UPDATE clause.

CREATE TABLE teams (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    schedule_model TEXT NOT NULL DEFAULT 'pending',
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_teams_schedule_model CHECK (schedule_model IN ('pending', 'rotation', 'pool'))

);

CREATE TABLE login_rate_limits (

    bucket_type TEXT NOT NULL,
    identifier_hash TEXT NOT NULL,
    window_started_at TEXT NOT NULL,
    attempt_count INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_type, identifier_hash),
    CONSTRAINT chk_login_rate_limits_bucket CHECK (bucket_type IN ('ip', 'account_ip', 'account', 'refresh_ip', 'refresh_token', 'password_account', 'password_ip'))

);

CREATE TABLE users (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    password_hash TEXT NOT NULL,
    display_name TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    must_change_password INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_users_email UNIQUE (email)
);

CREATE TABLE team_settings (

    team_id INTEGER NOT NULL,
    night_shift_credit_percent NUMERIC NOT NULL DEFAULT 12.50,
    updated_by INTEGER NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id),
    CONSTRAINT chk_team_settings_night_credit CHECK (night_shift_credit_percent >= 0 AND night_shift_credit_percent <= 100),
    CONSTRAINT fk_team_settings_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_settings_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL

);

CREATE TABLE team_memberships (

    team_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    calendar_color TEXT NOT NULL DEFAULT '#3971B9',
    joined_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, user_id),
    CONSTRAINT fk_membership_team FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_membership_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE

);

CREATE TABLE user_roles (

    user_id INTEGER NOT NULL,
    team_id INTEGER NOT NULL,
    role_key TEXT NOT NULL,
    assigned_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, team_id, role_key),
    CONSTRAINT chk_user_roles_role CHECK (role_key IN ('employee', 'team_lead')),
    CONSTRAINT fk_role_membership FOREIGN KEY (team_id, user_id)
        REFERENCES team_memberships (team_id, user_id)
        ON DELETE CASCADE

);

CREATE TABLE audit_events (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team_id INTEGER NULL,
    actor_user_id INTEGER NULL,
    actor_display_name TEXT NULL,
    actor_email TEXT NULL,
    event_type TEXT NOT NULL,
    object_type TEXT NULL,
    object_id TEXT NULL,
    subject_display_name TEXT NULL,
    subject_email TEXT NULL,
    occurred_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    metadata_json TEXT NULL,
    CONSTRAINT fk_audit_team FOREIGN KEY (team_id) REFERENCES teams (id)

);

CREATE TABLE employee_contract_hours (

    team_id INTEGER NOT NULL,
    employee_user_id INTEGER NOT NULL,
    effective_month TEXT NOT NULL,
    weekly_hundredths INTEGER NULL,
    monthly_hundredths INTEGER NULL,
    updated_by INTEGER NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, employee_user_id, effective_month),
    CONSTRAINT chk_contract_hours_one_basis CHECK (
        (weekly_hundredths IS NOT NULL AND monthly_hundredths IS NULL)
        OR (weekly_hundredths IS NULL AND monthly_hundredths IS NOT NULL)
    ),
    CONSTRAINT chk_contract_hours_weekly CHECK (weekly_hundredths IS NULL OR weekly_hundredths BETWEEN 1 AND 10000),
    CONSTRAINT chk_contract_hours_monthly CHECK (monthly_hundredths IS NULL OR monthly_hundredths BETWEEN 1 AND 30000),
    CONSTRAINT fk_contract_hours_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_hours_employee FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_hours_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL

);

CREATE TABLE shifts (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team_id INTEGER NOT NULL,
    employee_id TEXT NOT NULL,
    employee_user_id INTEGER NULL,
    is_pool_open INTEGER NOT NULL DEFAULT 0,
    date_value TEXT NOT NULL,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    type_code TEXT NULL,
    type_name TEXT NULL,
    note TEXT NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_shifts_employee_user FOREIGN KEY (employee_user_id) REFERENCES users (id),
    CONSTRAINT fk_shifts_team FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_shifts_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL

);

CREATE TABLE IF NOT EXISTS monthly_plan_statuses (

    team_id INTEGER NOT NULL,
    month_key TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'entwurf',
    published_at TEXT NULL,
    updated_by INTEGER NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, month_key),
    CONSTRAINT chk_monthly_plan_status_value CHECK (status IN ('entwurf', 'bearbeitung', 'fertig')),
    CONSTRAINT fk_monthly_plan_status_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_monthly_plan_status_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL

);

-- Fachliche Änderungshistorie veröffentlichter Dienstpläne.
CREATE TABLE schedule_changes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team_id INTEGER NOT NULL,
    month_key TEXT NOT NULL,
    shift_id INTEGER NULL,
    change_type TEXT NOT NULL CHECK (change_type IN ('created', 'deleted', 'assignment_changed')),
    old_values_json TEXT NULL,
    new_values_json TEXT NULL,
    changed_by INTEGER NULL,
    changed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
);
CREATE INDEX idx_schedule_changes_team_time ON schedule_changes (team_id, changed_at);
CREATE INDEX idx_schedule_changes_team_month ON schedule_changes (team_id, month_key);

CREATE TABLE schedule_change_recipients (
    change_id INTEGER NOT NULL,
    employee_user_id INTEGER NOT NULL,
    PRIMARY KEY (change_id, employee_user_id),
    FOREIGN KEY (change_id) REFERENCES schedule_changes (id) ON DELETE CASCADE,
    FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX idx_schedule_change_recipients_employee ON schedule_change_recipients (employee_user_id, change_id);

CREATE TABLE ntfy_notifications (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team_id INTEGER NOT NULL,
    notification_type TEXT NOT NULL,
    message TEXT NULL,
    status TEXT NOT NULL DEFAULT 'ausstehend',
    attempts INTEGER NOT NULL DEFAULT 0,
    last_error TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at TEXT,
    CONSTRAINT chk_ntfy_status CHECK (status IN ('ausstehend','fehlgeschlagen','versendet')),
    CONSTRAINT fk_ntfy_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE

);

CREATE TABLE free_requests (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team_id INTEGER NOT NULL,
    shift_id INTEGER NOT NULL,
    employee_user_id INTEGER NULL,
    employee_display_name TEXT NOT NULL,
    employee_email TEXT NOT NULL,
    shift_date TEXT NOT NULL,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    type_code TEXT NULL,
    type_name TEXT NULL,
    status TEXT NOT NULL DEFAULT 'offen',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_free_requests_status CHECK (status IN ('offen','genehmigt','abgelehnt')),
    CONSTRAINT fk_free_requests_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_free_requests_employee FOREIGN KEY (employee_user_id) REFERENCES users(id) ON DELETE SET NULL

);

CREATE TABLE shift_swap_offers (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team_id INTEGER NOT NULL,
    offered_by_user_id INTEGER NULL,
    recipient_user_id INTEGER NULL,
    offered_shift_id INTEGER NOT NULL,
    recipient_shift_id INTEGER NOT NULL,
    offered_employee_name TEXT NOT NULL,
    recipient_employee_name TEXT NOT NULL,
    offered_date TEXT NOT NULL,
    offered_start TEXT NOT NULL,
    offered_end TEXT NOT NULL,
    offered_type_code TEXT NULL,
    recipient_date TEXT NOT NULL,
    recipient_start TEXT NOT NULL,
    recipient_end TEXT NOT NULL,
    recipient_type_code TEXT NULL,
    status TEXT NOT NULL DEFAULT 'offen',
    applied_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_shift_swap_status CHECK (status IN ('offen','angenommen','abgelehnt','umgesetzt')),
    CONSTRAINT fk_shift_swap_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_shift_swap_sender FOREIGN KEY (offered_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_shift_swap_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_shift_swap_applied_by FOREIGN KEY (applied_by) REFERENCES users(id) ON DELETE SET NULL

);

CREATE TABLE team_absences (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team_id INTEGER NOT NULL,
    employee_user_id INTEGER NOT NULL,
    start_date TEXT NOT NULL,
    end_date TEXT NOT NULL,
    absence_type TEXT NOT NULL,
    absence_category TEXT NOT NULL DEFAULT 'sonstiges',
    absence_status TEXT NOT NULL DEFAULT 'fest',
    internal_note TEXT NULL,
    created_by INTEGER NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_team_absences_period CHECK (end_date >= start_date),
    CONSTRAINT chk_team_absences_category CHECK (absence_category IN ('urlaub','fortbildung','freizeit','sonstiges')),
    CONSTRAINT chk_team_absences_status CHECK (absence_status IN ('fest','vorlaeufig')),
    CONSTRAINT fk_team_absences_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_absences_employee FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_absences_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_team_absences_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL

);

CREATE TABLE rotation_slots (

    team_id INTEGER NOT NULL,
    slot_no INTEGER NOT NULL,
    employee_user_id INTEGER NOT NULL,
    updated_by INTEGER NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, slot_no),
    CONSTRAINT uq_rotation_slot_employee UNIQUE (team_id, employee_user_id),
    CONSTRAINT chk_rotation_slot_no CHECK (slot_no BETWEEN 1 AND 6),
    CONSTRAINT fk_rotation_slot_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_rotation_slot_employee FOREIGN KEY (employee_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_rotation_slot_actor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL

);

CREATE TABLE year_plan_runs (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team_id INTEGER NOT NULL,
    plan_year INTEGER NOT NULL,
    created_by INTEGER NULL,
    status TEXT NOT NULL DEFAULT 'vorschau',
    options_json TEXT NULL,
    report_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_year_plan_runs_status CHECK (status IN ('vorschau','uebernommen','verworfen')),
    CONSTRAINT fk_year_plan_runs_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_year_plan_runs_actor FOREIGN KEY (created_by) REFERENCES users(id)

);

-- Secondary indexes.
CREATE INDEX idx_login_rate_limits_window ON login_rate_limits (window_started_at);
CREATE INDEX idx_audit_team_time ON audit_events (team_id, occurred_at);
CREATE INDEX idx_contract_hours_effective ON employee_contract_hours (team_id, effective_month);
CREATE INDEX idx_shifts_team_date ON shifts (team_id, date_value, start_time);
CREATE INDEX idx_shifts_employee_date ON shifts (team_id, employee_id, date_value);
CREATE INDEX idx_shifts_user_date ON shifts (team_id, employee_user_id, date_value);
CREATE INDEX idx_monthly_plan_status_updated_by ON monthly_plan_statuses (updated_by);
CREATE INDEX idx_ntfy_team_status_created ON ntfy_notifications (team_id, status, created_at);
CREATE INDEX idx_free_requests_team_status_date ON free_requests (team_id,status,shift_date);
CREATE INDEX idx_free_requests_employee_status ON free_requests (team_id,employee_user_id,status);
CREATE INDEX idx_shift_swap_recipient ON shift_swap_offers (team_id,recipient_user_id,status);
CREATE INDEX idx_shift_swap_sender ON shift_swap_offers (team_id,offered_by_user_id,status);
CREATE INDEX idx_shift_swap_team_status ON shift_swap_offers (team_id,status,created_at);
CREATE INDEX idx_team_absences_period ON team_absences (team_id, start_date, end_date);
CREATE INDEX idx_team_absences_employee_period ON team_absences (team_id, employee_user_id, start_date, end_date);
CREATE INDEX idx_year_plan_runs_team_year ON year_plan_runs (team_id, plan_year, created_at);


-- Keep MySQL's ON UPDATE CURRENT_TIMESTAMP behavior for SQLite tables.
CREATE TRIGGER IF NOT EXISTS trg_login_rate_limits_updated_at
AFTER UPDATE ON login_rate_limits
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE login_rate_limits SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_users_updated_at
AFTER UPDATE ON users
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE users SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_team_settings_updated_at
AFTER UPDATE ON team_settings
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE team_settings SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_employee_contract_hours_updated_at
AFTER UPDATE ON employee_contract_hours
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE employee_contract_hours SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_shifts_updated_at
AFTER UPDATE ON shifts
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE shifts SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_monthly_plan_statuses_updated_at
AFTER UPDATE ON monthly_plan_statuses
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE monthly_plan_statuses SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_ntfy_notifications_updated_at
AFTER UPDATE ON ntfy_notifications
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE ntfy_notifications SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_free_requests_updated_at
AFTER UPDATE ON free_requests
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE free_requests SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_shift_swap_offers_updated_at
AFTER UPDATE ON shift_swap_offers
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE shift_swap_offers SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_team_absences_updated_at
AFTER UPDATE ON team_absences
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE team_absences SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;

CREATE TRIGGER IF NOT EXISTS trg_rotation_slots_updated_at
AFTER UPDATE ON rotation_slots
FOR EACH ROW
WHEN NEW.updated_at = OLD.updated_at
BEGIN
    UPDATE rotation_slots SET updated_at = CURRENT_TIMESTAMP WHERE rowid = NEW.rowid;
END;


-- Native App-Anmeldungen: Eine Zeile je App-Installation.
-- Die Installationskennung dient nur zur Wiedererkennung, niemals als Authentifizierungsnachweis.
CREATE TABLE mobile_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    installation_id TEXT NOT NULL,
    platform TEXT NOT NULL,
    device_name TEXT NOT NULL DEFAULT 'Unbekanntes Gerät',
    app_version TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at TEXT NULL,
    revoked_at TEXT NULL,
    revoked_reason TEXT NULL,
    CONSTRAINT uq_mobile_devices_installation UNIQUE (user_id, installation_id),
    CONSTRAINT chk_mobile_devices_platform CHECK (platform IN ('android', 'ios')),
    CONSTRAINT fk_mobile_devices_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE mobile_refresh_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL,
    token_family TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TEXT NOT NULL,
    family_expires_at TEXT NOT NULL,
    used_at TEXT NULL,
    revoked_at TEXT NULL,
    CONSTRAINT uq_mobile_refresh_token_hash UNIQUE (token_hash),
    CONSTRAINT fk_mobile_refresh_device FOREIGN KEY (device_id) REFERENCES mobile_devices (id) ON DELETE CASCADE
);

CREATE TABLE mobile_access_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    device_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL,
    token_family TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TEXT NOT NULL,
    revoked_at TEXT NULL,
    CONSTRAINT uq_mobile_access_token_hash UNIQUE (token_hash),
    CONSTRAINT fk_mobile_access_device FOREIGN KEY (device_id) REFERENCES mobile_devices (id) ON DELETE CASCADE
);

CREATE INDEX idx_mobile_devices_user_status
    ON mobile_devices (user_id, revoked_at, last_seen_at);
CREATE INDEX idx_mobile_refresh_device_family
    ON mobile_refresh_tokens (device_id, token_family);
CREATE INDEX idx_mobile_refresh_expiry
    ON mobile_refresh_tokens (expires_at);
CREATE INDEX idx_mobile_refresh_family_expiry
    ON mobile_refresh_tokens (family_expires_at);
CREATE INDEX idx_mobile_access_device_family
    ON mobile_access_tokens (device_id, token_family);
CREATE INDEX idx_mobile_access_expiry
    ON mobile_access_tokens (expires_at);


-- Intervallsteuerung für leichte, request-basierte Wartungsaufgaben.
CREATE TABLE app_maintenance_state (
    task_key TEXT PRIMARY KEY,
    last_run_at TEXT NULL
);
INSERT INTO app_maintenance_state (task_key, last_run_at)
VALUES ('mobile_token_cleanup', NULL);


-- Teambezogene Sperren für registrierte App-Geräte; Audit-Historie liegt in audit_events.
CREATE TABLE mobile_device_team_restrictions (
    team_id INTEGER NOT NULL,
    device_id INTEGER NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('blocked','revoked')),
    created_by INTEGER NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, device_id),
    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    FOREIGN KEY (device_id) REFERENCES mobile_devices(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX idx_mobile_device_team_status ON mobile_device_team_restrictions(team_id, status);
