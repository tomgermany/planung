-- Upgrade für bestehende MySQL-/MariaDB-Datenbanken.
-- Vorher ein vollständiges Backup erstellen. Einmalig auf der Working-Model-Datenbank ausführen.
-- published_at bleibt beim Zurücksetzen auf Bearbeitung erhalten.

SET @published_at_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'monthly_plan_statuses'
      AND column_name = 'published_at'
);
SET @published_at_sql = IF(
    @published_at_exists = 0,
    'ALTER TABLE monthly_plan_statuses ADD COLUMN published_at DATETIME NULL AFTER status',
    'SELECT 1'
);
PREPARE published_at_stmt FROM @published_at_sql;
EXECUTE published_at_stmt;
DEALLOCATE PREPARE published_at_stmt;

-- Bereits veröffentlichte oder zwischenzeitlich wieder geöffnete Monate erkennen.
-- Die vorhandenen Status-Auditereignisse liefern den ersten bekannten Veröffentlichungszeitpunkt.
UPDATE monthly_plan_statuses m
SET published_at = COALESCE(
    (SELECT MIN(a.occurred_at)
     FROM audit_events a
     WHERE a.team_id = m.team_id
       AND a.object_type = 'month_plan'
       AND a.object_id = m.month_key
       AND a.event_type = 'month_plan.status_changed'
       AND CAST(a.metadata_json AS CHAR) LIKE '%"to":"fertig"%'),
    m.updated_at
)
WHERE m.published_at IS NULL
  AND (m.status = 'fertig' OR EXISTS (
      SELECT 1 FROM audit_events a
      WHERE a.team_id = m.team_id
        AND a.object_type = 'month_plan'
        AND a.object_id = m.month_key
        AND a.event_type = 'month_plan.status_changed'
        AND CAST(a.metadata_json AS CHAR) LIKE '%"to":"fertig"%'
  ));

CREATE TABLE IF NOT EXISTS schedule_changes (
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

CREATE TABLE IF NOT EXISTS schedule_change_recipients (
    change_id BIGINT UNSIGNED NOT NULL,
    employee_user_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (change_id, employee_user_id),
    KEY idx_schedule_change_recipients_employee (employee_user_id, change_id),
    CONSTRAINT fk_schedule_change_recipient_change FOREIGN KEY (change_id) REFERENCES schedule_changes (id) ON DELETE CASCADE,
    CONSTRAINT fk_schedule_change_recipient_employee FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
