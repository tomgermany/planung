-- Ergänzt published_at und rekonstruiert den ersten Veröffentlichungszeitpunkt in einer bestehenden SQLite-Datenbank.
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
       AND CAST(a.metadata_json AS TEXT) LIKE '%"to"%fertig%'),
    m.updated_at
)
WHERE m.published_at IS NULL
  AND (m.status = 'fertig' OR EXISTS (
      SELECT 1 FROM audit_events a
      WHERE a.team_id = m.team_id
        AND a.object_type = 'month_plan'
        AND a.object_id = m.month_key
        AND a.event_type = 'month_plan.status_changed'
        AND CAST(a.metadata_json AS TEXT) LIKE '%"to"%fertig%'
  ));
