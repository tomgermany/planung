-- TEST-/ENTWICKLUNGSSKRIPT – NICHT für produktive Datenbanken verwenden!
-- Vollständiger Reset der Dienstplandaten aller Teams mit schedule_model = 'rotation'.
--
-- VORHER database/preview-reset-rotation.sql ausführen und die Team-IDs
-- sowie Datensatzanzahlen kontrollieren. Dieses Skript löscht unmittelbar.
--
-- Entfernt werden:
--   * Dienste (shifts)
--   * Frei-Anträge (free_requests)
--   * Tauschangebote (shift_swap_offers)
--   * Monatsstatus (monthly_plan_statuses)
--   * zugehörige Dienstplan-Audit-Ereignisse (audit_events)
--
-- Erhalten bleiben Benutzer, Teams, Rollen, Mitgliedschaften/Farben,
-- Vertragssollstunden, Abwesenheiten, Teameinstellungen und Pool-Team-Daten.
-- Es werden alle Zeiträume gelöscht, nicht nur das Kalenderjahr 2027.
--
-- Die Auswahl erfolgt bei jedem DELETE über teams.schedule_model = 'rotation'.
-- Abwesenheits- und sonstige Audit-Ereignisse bleiben erhalten.

START TRANSACTION;

DELETE fr FROM free_requests fr
INNER JOIN teams t ON t.id = fr.team_id
WHERE t.schedule_model = 'rotation';

DELETE so FROM shift_swap_offers so
INNER JOIN teams t ON t.id = so.team_id
WHERE t.schedule_model = 'rotation';

DELETE s FROM shifts s
INNER JOIN teams t ON t.id = s.team_id
WHERE t.schedule_model = 'rotation';

DELETE mps FROM monthly_plan_statuses mps
INNER JOIN teams t ON t.id = mps.team_id
WHERE t.schedule_model = 'rotation';

-- Dienstplan-Audit entfernen; andere Audit-Kategorien ausdrücklich behalten.
DELETE ae FROM audit_events ae
INNER JOIN teams t ON t.id = ae.team_id
WHERE t.schedule_model = 'rotation'
  AND (
      ae.object_type IN ('shift', 'free_request', 'shift_swap', 'month_plan')
      OR ae.event_type LIKE 'rotation.%'
      OR ae.event_type LIKE 'shift.%'
      OR ae.event_type LIKE 'free_request.%'
      OR ae.event_type LIKE 'shift_swap.%'
      OR ae.event_type LIKE 'month_plan.%'
  );

COMMIT;

-- Nachkontrolle: alle fünf Werte müssen 0 sein.
SELECT t.id AS team_id, t.name AS team_name,
       (SELECT COUNT(*) FROM shifts s WHERE s.team_id = t.id) AS verbleibende_dienste,
       (SELECT COUNT(*) FROM free_requests fr WHERE fr.team_id = t.id) AS verbleibende_frei_antraege,
       (SELECT COUNT(*) FROM shift_swap_offers so WHERE so.team_id = t.id) AS verbleibende_tauschangebote,
       (SELECT COUNT(*) FROM monthly_plan_statuses mps WHERE mps.team_id = t.id) AS verbleibende_monatsstatus,
       (SELECT COUNT(*) FROM audit_events ae
        WHERE ae.team_id = t.id
          AND (
              ae.object_type IN ('shift', 'free_request', 'shift_swap', 'month_plan')
              OR ae.event_type LIKE 'rotation.%'
              OR ae.event_type LIKE 'shift.%'
              OR ae.event_type LIKE 'free_request.%'
              OR ae.event_type LIKE 'shift_swap.%'
              OR ae.event_type LIKE 'month_plan.%'
          )) AS verbleibende_dienstplan_audit_eintraege
FROM teams t
WHERE t.schedule_model = 'rotation'
ORDER BY t.id;
