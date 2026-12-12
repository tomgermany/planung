-- SQLite schema for a NEW, empty database.
-- Keep this schema in sync with database/schema.sql (MySQL/MariaDB).
-- Date/time values are stored in ISO-8601-compatible TEXT fields.
-- SQLite serializes writers; foreign-key enforcement is enabled by Database::connect().
-- Updated-at timestamps are maintained by application writes, not MySQL's ON UPDATE clause.

CREATE TABLE teams (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name VARCHAR(120) NOT NULL,
    schedule_model VARCHAR(20) NOT NULL DEFAULT 'pending',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_teams_schedule_model CHECK (schedule_model IN ('pending', 'rotation', 'pool'))

);

CREATE TABLE login_rate_limits (

    bucket_type VARCHAR(16) NOT NULL,
    identifier_hash CHAR(64) NOT NULL,
    window_started_at TEXT NOT NULL,
    attempt_count SMALLINTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_type, identifier_hash),
    CONSTRAINT chk_login_rate_limits_bucket CHECK (bucket_type IN ('ip', 'account_ip'))

);

CREATE TABLE users (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    display_name VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_users_email UNIQUE (email)
);

CREATE TABLE team_settings (

    team_id INTEGER NOT NULL,
    night_shift_credit_percent DECIMAL(5,2) NOT NULL DEFAULT 12.50,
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
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    calendar_color CHAR(7) NOT NULL DEFAULT '#3971B9',
    joined_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, user_id),
    CONSTRAINT fk_membership_team FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_membership_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE

);

CREATE TABLE user_roles (

    user_id INTEGER NOT NULL,
    team_id INTEGER NOT NULL,
    role_key VARCHAR(40) NOT NULL,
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
    actor_display_name VARCHAR(120) NULL,
    actor_email VARCHAR(254) NULL,
    event_type VARCHAR(80) NOT NULL,
    object_type VARCHAR(80) NULL,
    object_id VARCHAR(80) NULL,
    subject_display_name VARCHAR(120) NULL,
    subject_email VARCHAR(254) NULL,
    occurred_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    metadata_json JSON NULL,
    CONSTRAINT fk_audit_team FOREIGN KEY (team_id) REFERENCES teams (id)

);

CREATE TABLE employee_contract_hours (

    team_id INTEGER NOT NULL,
    employee_user_id INTEGER NOT NULL,
    effective_month CHAR(7) NOT NULL,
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
    employee_id VARCHAR(40) NOT NULL,
    employee_user_id INTEGER NULL,
    is_pool_open TINYINT(1) NOT NULL DEFAULT 0,
    date_value DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    type_code VARCHAR(5) NULL,
    type_name VARCHAR(60) NULL,
    note VARCHAR(80) NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_shifts_employee_user FOREIGN KEY (employee_user_id) REFERENCES users (id),
    CONSTRAINT fk_shifts_team FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_shifts_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL

);

CREATE TABLE IF NOT EXISTS monthly_plan_statuses (

    team_id INTEGER NOT NULL,
    month_key CHAR(7) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'entwurf',
    updated_by INTEGER NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, month_key),
    CONSTRAINT chk_monthly_plan_status_value CHECK (status IN ('entwurf', 'bearbeitung', 'fertig')),
    CONSTRAINT fk_monthly_plan_status_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_monthly_plan_status_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL

);

CREATE TABLE ntfy_notifications (

    id INTEGER PRIMARY KEY AUTOINCREMENT,
    team_id INTEGER NOT NULL,
    notification_type VARCHAR(30) NOT NULL,
    message TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'ausstehend',
    attempts SMALLINTEGER NOT NULL DEFAULT 0,
    last_error VARCHAR(120) NULL,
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
    employee_display_name VARCHAR(120) NOT NULL,
    employee_email VARCHAR(254) NOT NULL,
    shift_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    type_code VARCHAR(5) NULL,
    type_name VARCHAR(60) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'offen',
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
    offered_employee_name VARCHAR(120) NOT NULL,
    recipient_employee_name VARCHAR(120) NOT NULL,
    offered_date DATE NOT NULL,
    offered_start TIME NOT NULL,
    offered_end TIME NOT NULL,
    offered_type_code VARCHAR(5) NULL,
    recipient_date DATE NOT NULL,
    recipient_start TIME NOT NULL,
    recipient_end TIME NOT NULL,
    recipient_type_code VARCHAR(5) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'offen',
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
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    absence_type VARCHAR(120) NOT NULL,
    absence_category VARCHAR(30) NOT NULL DEFAULT 'sonstiges',
    absence_status VARCHAR(20) NOT NULL DEFAULT 'fest',
    internal_note VARCHAR(500) NULL,
    created_by INTEGER NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_team_absences_period CHECK (end_date >= start_date),
    CONSTRAINT chk_team_absences_category CHECK (absence_category IN ('urlaub','fortbildung','elternzeit','sonstiges')),
    CONSTRAINT chk_team_absences_status CHECK (absence_status IN ('fest','vorlaeufig')),
    CONSTRAINT fk_team_absences_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_absences_employee FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_absences_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_team_absences_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL

);

CREATE TABLE rotation_slots (

    team_id INTEGER NOT NULL,
    slot_no TINYINTEGER NOT NULL,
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
    plan_year SMALLINTEGER NOT NULL,
    created_by INTEGER NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'vorschau',
    options_json JSON NULL,
    report_json JSON NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_year_plan_runs_status CHECK (status IN ('vorschau','uebernommen','verworfen')),
    CONSTRAINT fk_year_plan_runs_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_year_plan_runs_actor FOREIGN KEY (created_by) REFERENCES users(id)

);

-- Secondary indexes (the MySQL KEY declarations are represented as standalone indexes).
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
