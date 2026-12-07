-- READ-ONLY VORSCHAU für reset-rotation-all.sql
-- Zeigt ausschließlich Teams mit schedule_model = 'rotation'.
-- Dieses Skript löscht keine Daten.

SELECT id AS team_id, name AS team_name, schedule_model
FROM teams
WHERE schedule_model = 'rotation'
ORDER BY id;

SELECT t.id AS team_id, t.name AS team_name, 'shifts' AS tabelle, COUNT(*) AS datensaetze
FROM teams t LEFT JOIN shifts s ON s.team_id = t.id
WHERE t.schedule_model = 'rotation'
GROUP BY t.id, t.name
UNION ALL
SELECT t.id, t.name, 'free_requests', COUNT(fr.id)
FROM teams t LEFT JOIN free_requests fr ON fr.team_id = t.id
WHERE t.schedule_model = 'rotation'
GROUP BY t.id, t.name
UNION ALL
SELECT t.id, t.name, 'shift_swap_offers', COUNT(so.id)
FROM teams t LEFT JOIN shift_swap_offers so ON so.team_id = t.id
WHERE t.schedule_model = 'rotation'
GROUP BY t.id, t.name
UNION ALL
SELECT t.id, t.name, 'monthly_plan_statuses', COUNT(mps.team_id)
FROM teams t LEFT JOIN monthly_plan_statuses mps ON mps.team_id = t.id
WHERE t.schedule_model = 'rotation'
GROUP BY t.id, t.name
UNION ALL
SELECT t.id, t.name, 'audit_events (Dienstplan)', COUNT(ae.id)
FROM teams t LEFT JOIN audit_events ae
    ON ae.team_id = t.id
   AND (
       ae.object_type IN ('shift', 'free_request', 'shift_swap', 'month_plan')
       OR ae.event_type LIKE 'rotation.%'
       OR ae.event_type LIKE 'shift.%'
       OR ae.event_type LIKE 'free_request.%'
       OR ae.event_type LIKE 'shift_swap.%'
       OR ae.event_type LIKE 'month_plan.%'
   )
WHERE t.schedule_model = 'rotation'
GROUP BY t.id, t.name
ORDER BY team_id, tabelle;
