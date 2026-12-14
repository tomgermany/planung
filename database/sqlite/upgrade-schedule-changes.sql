-- Upgrade für eine bestehende SQLite-Datenbank.
-- Vorher ein vollständiges Backup erstellen. Dieses Skript genau einmal ausführen.
-- SQLite unterstützt hier keine portable ADD COLUMN IF NOT EXISTS-Syntax.
ALTER TABLE monthly_plan_statuses ADD COLUMN published_at TEXT NULL;

CREATE TABLE IF NOT EXISTS schedule_changes (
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
CREATE INDEX IF NOT EXISTS idx_schedule_changes_team_time ON schedule_changes (team_id, changed_at);
CREATE INDEX IF NOT EXISTS idx_schedule_changes_team_month ON schedule_changes (team_id, month_key);

CREATE TABLE IF NOT EXISTS schedule_change_recipients (
    change_id INTEGER NOT NULL,
    employee_user_id INTEGER NOT NULL,
    PRIMARY KEY (change_id, employee_user_id),
    FOREIGN KEY (change_id) REFERENCES schedule_changes (id) ON DELETE CASCADE,
    FOREIGN KEY (employee_user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_schedule_change_recipients_employee
    ON schedule_change_recipients (employee_user_id, change_id);
