-- Upgrade für eine bestehende SQLite-Datenbank.
-- Vorher ein vollständiges Backup erstellen. Dieses Skript genau einmal ausführen.
-- SQLite unterstützt hier keine portable ADD COLUMN IF NOT EXISTS-Syntax.
ALTER TABLE monthly_plan_statuses ADD COLUMN published_at TEXT NULL;

-- Bereits veröffentlichte oder zwischenzeitlich wieder geöffnete Monate erkennen.
UPDATE monthly_plan_statuses AS m
SET published_at = COALESCE(
    (SELECT MIN(a.occurred_at)
     FROM audit_events a
     WHERE a.team_id = m.team_id
       AND a.object_type = 'month_plan'
       AND a.object_id = m.month_key
       AND a.event_type = 'month_plan.status_changed'
       AND CAST(a.metadata_json AS TEXT) LIKE '%"to":"fertig"%'),
    m.updated_at
)
WHERE m.published_at IS NULL
  AND (m.status = 'fertig' OR EXISTS (
      SELECT 1 FROM audit_events a
      WHERE a.team_id = m.team_id
        AND a.object_type = 'month_plan'
        AND a.object_id = m.month_key
        AND a.event_type = 'month_plan.status_changed'
        AND CAST(a.metadata_json AS TEXT) LIKE '%"to":"fertig"%'
  ));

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
