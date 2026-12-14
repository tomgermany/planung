-- Ergänzt published_at und rekonstruiert den ersten Veröffentlichungszeitpunkt in bestehenden MySQL-/MariaDB-Datenbanken.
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
       AND CAST(a.metadata_json AS CHAR) LIKE '%"to"%fertig%'),
    m.updated_at
)
WHERE m.published_at IS NULL
  AND (m.status = 'fertig' OR EXISTS (
      SELECT 1 FROM audit_events a
      WHERE a.team_id = m.team_id
        AND a.object_type = 'month_plan'
        AND a.object_id = m.month_key
        AND a.event_type = 'month_plan.status_changed'
        AND CAST(a.metadata_json AS CHAR) LIKE '%"to"%fertig%'
  ));
