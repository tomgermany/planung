-- MySQL 8.0+ / kompatibles MariaDB
-- Kanonischer Speicherort: database/mysql-mariadb/schema.sql
-- Die Datei database/schema.sql bleibt vorerst als Kompatibilitätspfad bestehen.
-- Vollständiges Datenbankschema für eine NEUE, leere Datenbank.
-- Dieses Skript legt die Tabellen in ihrem aktuellen endgültigen Stand an.
-- Für bestehende Datenbanken ist es nicht als Upgrade-Skript gedacht.
-- Dienstzeiten werden derzeit serverseitig verarbeitet; clientseitige Verschlüsselung ist noch offen.

CREATE TABLE teams (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    schedule_model VARCHAR(20) NOT NULL DEFAULT 'pending',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT chk_teams_schedule_model CHECK (schedule_model IN ('pending', 'rotation', 'pool'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fehlversuche bei der Anmeldung: Es werden nur gehashte Kennungen gespeichert,
-- niemals Klartext-IP-Adressen oder E-Mail-Adressen. Zähler laufen nach 15 Minuten ab.
CREATE TABLE login_rate_limits (
    bucket_type VARCHAR(16) NOT NULL,
    identifier_hash CHAR(64) NOT NULL,
    window_started_at DATETIME NOT NULL,
    attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket_type, identifier_hash),
    KEY idx_login_rate_limits_window (window_started_at),
    CONSTRAINT chk_login_rate_limits_bucket CHECK (bucket_type IN ('ip', 'account_ip', 'account', 'refresh_ip', 'refresh_token', 'password_account', 'password_ip'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    display_name VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Teamweite Vergütungsregeln: Bereitschaftsdienst wird anteilig auf Sollstunden angerechnet.
CREATE TABLE team_settings (
    team_id BIGINT UNSIGNED NOT NULL,
    night_shift_credit_percent DECIMAL(5,2) NOT NULL DEFAULT 12.50,
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id),
    CONSTRAINT chk_team_settings_night_credit CHECK (night_shift_credit_percent >= 0 AND night_shift_credit_percent <= 100),
    CONSTRAINT fk_team_settings_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_settings_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE team_memberships (
    team_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    calendar_color CHAR(7) NOT NULL DEFAULT '#3971B9',
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, user_id),
    CONSTRAINT fk_membership_team FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_membership_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_roles (
    user_id BIGINT UNSIGNED NOT NULL,
    team_id BIGINT UNSIGNED NOT NULL,
    role_key VARCHAR(40) NOT NULL,
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, team_id, role_key),
    CONSTRAINT chk_user_roles_role CHECK (role_key IN ('employee', 'team_lead')),
    CONSTRAINT fk_role_membership FOREIGN KEY (team_id, user_id)
        REFERENCES team_memberships (team_id, user_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit-Ereignisse enthalten Identitäts-Schnappschüsse, damit sie Kontolöschungen überstehen.
-- Eine unabhängige, manipulationsgeschützte Sicherung ist noch separat umzusetzen.
CREATE TABLE audit_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    actor_display_name VARCHAR(120) NULL,
    actor_email VARCHAR(254) NULL,
    event_type VARCHAR(80) NOT NULL,
    object_type VARCHAR(80) NULL,
    object_id VARCHAR(80) NULL,
    subject_display_name VARCHAR(120) NULL,
    subject_email VARCHAR(254) NULL,
    occurred_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    metadata_json JSON NULL,
    PRIMARY KEY (id),
    KEY idx_audit_team_time (team_id, occurred_at),
    CONSTRAINT fk_audit_team FOREIGN KEY (team_id) REFERENCES teams (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Zeitlich gestaffelte Vertragssollstunden je Mitarbeiter und Team.
-- Hundertstelstunden verhindern Float-Rundungen: 20,00 h/Woche bleiben exakt 2000.
-- Entweder Wochenstunden oder ein abweichendes festes Monatssoll wird hinterlegt.
CREATE TABLE employee_contract_hours (
    team_id BIGINT UNSIGNED NOT NULL,
    employee_user_id BIGINT UNSIGNED NOT NULL,
    effective_month CHAR(7) NOT NULL,
    weekly_hundredths INT UNSIGNED NULL,
    monthly_hundredths INT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, employee_user_id, effective_month),
    KEY idx_contract_hours_effective (team_id, effective_month),
    CONSTRAINT chk_contract_hours_one_basis CHECK (
        (weekly_hundredths IS NOT NULL AND monthly_hundredths IS NULL)
        OR (weekly_hundredths IS NULL AND monthly_hundredths IS NOT NULL)
    ),
    CONSTRAINT chk_contract_hours_weekly CHECK (weekly_hundredths IS NULL OR weekly_hundredths BETWEEN 1 AND 10000),
    CONSTRAINT chk_contract_hours_monthly CHECK (monthly_hundredths IS NULL OR monthly_hundredths BETWEEN 1 AND 30000),
    CONSTRAINT fk_contract_hours_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_hours_employee FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_hours_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Teambezogene Dienstzeiten für den gemeinsamen Dienstplan.
-- Neue Dienste werden über employee_user_id echten Benutzerkonten zugeordnet.
-- employee_id bleibt als Legacy-Feld für bereits vorhandene Demodienste erhalten.
CREATE TABLE shifts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    employee_id VARCHAR(40) NOT NULL,
    employee_user_id BIGINT UNSIGNED NULL,
    is_pool_open TINYINT(1) NOT NULL DEFAULT 0,
    date_value DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    type_code VARCHAR(5) NULL,
    type_name VARCHAR(60) NULL,
    note VARCHAR(80) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_shifts_team_date (team_id, date_value, start_time),
    KEY idx_shifts_employee_date (team_id, employee_id, date_value),
    KEY idx_shifts_user_date (team_id, employee_user_id, date_value),
    CONSTRAINT fk_shifts_employee_user FOREIGN KEY (employee_user_id) REFERENCES users (id),
    CONSTRAINT fk_shifts_team FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_shifts_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Monatsbezogener Freigabestatus des Dienstplans.
-- Fehlende Zeilen werden in der Anwendung als "entwurf" behandelt.
CREATE TABLE IF NOT EXISTS monthly_plan_statuses (
    team_id BIGINT UNSIGNED NOT NULL,
    month_key CHAR(7) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'entwurf',
    published_at DATETIME NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, month_key),
    KEY idx_monthly_plan_status_updated_by (updated_by),
    CONSTRAINT chk_monthly_plan_status_value CHECK (status IN ('entwurf', 'bearbeitung', 'fertig')),
    CONSTRAINT fk_monthly_plan_status_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_monthly_plan_status_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Fachliche Änderungshistorie veröffentlichter Dienstpläne.
-- Dienst-Schnappschüsse bleiben auch nach dem Löschen des eigentlichen Dienstes erhalten.
CREATE TABLE schedule_changes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    month_key CHAR(7) NOT NULL,
    shift_id BIGINT UNSIGNED NULL,
    change_type VARCHAR(30) NOT NULL,
    old_values_json JSON NULL,
    new_values_json JSON NULL,
    changed_by BIGINT UNSIGNED NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_schedule_changes_team_time (team_id, changed_at),
    KEY idx_schedule_changes_team_month (team_id, month_key),
    CONSTRAINT chk_schedule_change_type CHECK (change_type IN ('created', 'deleted', 'assignment_changed')),
    CONSTRAINT fk_schedule_changes_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_schedule_changes_actor FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE schedule_change_recipients (
    change_id BIGINT UNSIGNED NOT NULL,
    employee_user_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (change_id, employee_user_id),
    KEY idx_schedule_change_recipients_employee (employee_user_id, change_id),
    CONSTRAINT fk_schedule_change_recipient_change FOREIGN KEY (change_id) REFERENCES schedule_changes (id) ON DELETE CASCADE,
    CONSTRAINT fk_schedule_change_recipient_employee FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Datensparsame Versandwarteschlange für ntfy.
-- Erfolgreich versendete Nachrichtentexte werden unmittelbar gelöscht; nur der Status bleibt erhalten.
CREATE TABLE ntfy_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    notification_type VARCHAR(30) NOT NULL,
    message TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'ausstehend',
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(120) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    KEY idx_ntfy_team_status_created (team_id, status, created_at),
    CONSTRAINT chk_ntfy_status CHECK (status IN ('ausstehend','fehlgeschlagen','versendet')),
    CONSTRAINT fk_ntfy_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Offene Frei-Anträge zu konkreten Diensten; Dienstangaben werden als Snapshot gespeichert.
CREATE TABLE free_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    shift_id BIGINT UNSIGNED NOT NULL,
    employee_user_id BIGINT UNSIGNED NULL,
    employee_display_name VARCHAR(120) NOT NULL,
    employee_email VARCHAR(254) NOT NULL,
    shift_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    type_code VARCHAR(5) NULL,
    type_name VARCHAR(60) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'offen',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_free_requests_team_status_date (team_id,status,shift_date),
    KEY idx_free_requests_employee_status (team_id,employee_user_id,status),
    CONSTRAINT chk_free_requests_status CHECK (status IN ('offen','genehmigt','abgelehnt')),
    CONSTRAINT fk_free_requests_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_free_requests_employee FOREIGN KEY (employee_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Zentrale Ablage für Tauschangebote zwischen zwei konkreten Diensten.
-- Status: offen -> angenommen/abgelehnt; angenommen -> umgesetzt durch Teamleitung.
CREATE TABLE shift_swap_offers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    offered_by_user_id BIGINT UNSIGNED NULL,
    recipient_user_id BIGINT UNSIGNED NULL,
    offered_shift_id BIGINT UNSIGNED NOT NULL,
    recipient_shift_id BIGINT UNSIGNED NOT NULL,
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
    applied_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_shift_swap_recipient (team_id,recipient_user_id,status),
    KEY idx_shift_swap_sender (team_id,offered_by_user_id,status),
    KEY idx_shift_swap_team_status (team_id,status,created_at),
    CONSTRAINT chk_shift_swap_status CHECK (status IN ('offen','angenommen','abgelehnt','umgesetzt')),
    CONSTRAINT fk_shift_swap_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_shift_swap_sender FOREIGN KEY (offered_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_shift_swap_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_shift_swap_applied_by FOREIGN KEY (applied_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Mehrtägige Abwesenheiten je Team und Mitarbeiter.
-- Grund und interne Notiz werden ausschließlich in der Teamleitungsverwaltung ausgegeben.
CREATE TABLE team_absences (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    employee_user_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    absence_type VARCHAR(120) NOT NULL,
    absence_category VARCHAR(30) NOT NULL DEFAULT 'sonstiges',
    absence_status VARCHAR(20) NOT NULL DEFAULT 'fest',
    internal_note VARCHAR(500) NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_team_absences_period (team_id, start_date, end_date),
    KEY idx_team_absences_employee_period (team_id, employee_user_id, start_date, end_date),
    CONSTRAINT chk_team_absences_period CHECK (end_date >= start_date),
    CONSTRAINT chk_team_absences_category CHECK (absence_category IN ('urlaub','fortbildung','freizeit','sonstiges')),
    CONSTRAINT chk_team_absences_status CHECK (absence_status IN ('fest','vorlaeufig')),
    CONSTRAINT fk_team_absences_team FOREIGN KEY (team_id) REFERENCES teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_absences_employee FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_absences_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_team_absences_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Konfigurierbare Rotationsplätze: keine fest codierten Mitarbeiternamen mehr.
CREATE TABLE rotation_slots (
    team_id BIGINT UNSIGNED NOT NULL,
    slot_no TINYINT UNSIGNED NOT NULL,
    employee_user_id BIGINT UNSIGNED NOT NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, slot_no),
    UNIQUE KEY uq_rotation_slot_employee (team_id, employee_user_id),
    CONSTRAINT chk_rotation_slot_no CHECK (slot_no BETWEEN 1 AND 6),
    CONSTRAINT fk_rotation_slot_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_rotation_slot_employee FOREIGN KEY (employee_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_rotation_slot_actor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jahresplanungsvorschläge werden versioniert abgelegt, ohne sie mit dem aktiven Dienstplan zu vermischen.
CREATE TABLE year_plan_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    plan_year SMALLINT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'vorschau',
    options_json JSON NULL,
    report_json JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_year_plan_runs_team_year (team_id, plan_year, created_at),
    CONSTRAINT chk_year_plan_runs_status CHECK (status IN ('vorschau','uebernommen','verworfen')),
    CONSTRAINT fk_year_plan_runs_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_year_plan_runs_actor FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Native App-Anmeldungen: Eine Zeile je App-Installation.
-- Die Installationskennung dient nur zur Wiedererkennung, niemals als Authentifizierungsnachweis.
CREATE TABLE mobile_devices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    installation_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    platform VARCHAR(10) NOT NULL,
    device_name VARCHAR(80) NOT NULL DEFAULT 'Unbekanntes Gerät',
    app_version VARCHAR(30) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NULL,
    revoked_at DATETIME NULL,
    revoked_reason VARCHAR(40) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_devices_installation (user_id, installation_id),
    KEY idx_mobile_devices_user_status (user_id, revoked_at, last_seen_at),
    CONSTRAINT chk_mobile_devices_platform CHECK (platform IN ('android', 'ios')),
    CONSTRAINT fk_mobile_devices_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Refresh-Tokens werden gehasht gespeichert. Verbrauchte Datensätze bleiben bis zum
-- Ablauf der Token-Familie erhalten, damit Replay-Versuche erkannt werden können.
CREATE TABLE mobile_refresh_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_family CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    family_expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    revoked_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_refresh_token_hash (token_hash),
    KEY idx_mobile_refresh_device_family (device_id, token_family),
    KEY idx_mobile_refresh_expiry (expires_at),
    KEY idx_mobile_refresh_family_expiry (family_expires_at),
    CONSTRAINT fk_mobile_refresh_device FOREIGN KEY (device_id) REFERENCES mobile_devices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kurzlebige Zugriffstokens werden ebenfalls nur gehasht gespeichert.
-- Die Familienkennung erlaubt es, bei Refresh-Replay alle Tokens einer Anmeldung zu sperren.
CREATE TABLE mobile_access_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    device_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_family CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mobile_access_token_hash (token_hash),
    KEY idx_mobile_access_device_family (device_id, token_family),
    KEY idx_mobile_access_expiry (expires_at),
    CONSTRAINT fk_mobile_access_device FOREIGN KEY (device_id) REFERENCES mobile_devices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Intervallsteuerung für leichte, request-basierte Wartungsaufgaben.
CREATE TABLE app_maintenance_state (
    task_key VARCHAR(100) NOT NULL,
    last_run_at DATETIME NULL,
    PRIMARY KEY (task_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO app_maintenance_state (task_key, last_run_at) VALUES ('mobile_token_cleanup', NULL);


-- Teambezogene Sperren für registrierte App-Geräte.
-- Ein Widerruf durch die Teamleitung gilt nur für dieses Team; die Audit-Historie
-- wird unabhängig davon in audit_events dauerhaft nachvollziehbar gehalten.
CREATE TABLE mobile_device_team_restrictions (
    team_id BIGINT UNSIGNED NOT NULL,
    device_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(12) NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, device_id),
    KEY idx_mobile_device_team_status (team_id, status),
    CONSTRAINT chk_mobile_device_team_status CHECK (status IN ('blocked','revoked')),
    CONSTRAINT fk_mobile_device_team_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_mobile_device_team_device FOREIGN KEY (device_id) REFERENCES mobile_devices(id) ON DELETE CASCADE,
    CONSTRAINT fk_mobile_device_team_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_mobile_device_team_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
