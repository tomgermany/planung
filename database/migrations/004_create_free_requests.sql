-- Tabelle für Frei-Anträge zu konkreten Diensten; einmalig nach Datenbanksicherung ausführen.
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
