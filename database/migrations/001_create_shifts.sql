-- Migration 001: Teambezogene Dienstzeiten dauerhaft speichern.
-- Über phpMyAdmin einmalig in der bereits verwendeten Anwendungsdatenbank ausführen.

CREATE TABLE shifts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    team_id BIGINT UNSIGNED NOT NULL,
    employee_id VARCHAR(40) NOT NULL,
    date_value DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    type_code VARCHAR(5) NULL,
    type_name VARCHAR(60) NULL,
    note VARCHAR(80) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_shifts_team_date (team_id, date_value, start_time),
    KEY idx_shifts_employee_date (team_id, employee_id, date_value),
    CONSTRAINT fk_shifts_team FOREIGN KEY (team_id) REFERENCES teams (id),
    CONSTRAINT fk_shifts_creator FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
