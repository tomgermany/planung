-- TEST-/ENTWICKLUNGSSKRIPT – NICHT für produktive Datenbanken verwenden!
-- Vollständiger Reset der Dienstplandaten aller Teams mit schedule_model = 'rotation'.
--
-- Entfernt werden:
--   * Dienste (shifts)
--   * Frei-Anträge (free_requests)
--   * Tauschangebote (shift_swap_offers)
--   * Monatsfreigaben/-status (monthly_plan_statuses)
--   * zugehörige Dienstplan-Audit-Ereignisse (audit_events)
--
-- Erhalten bleiben insbesondere:
--   * Teams, Benutzerkonten, Teammitgliedschaften, Rollen und Kalenderfarben
--   * Vertragliche Sollstunden samt Historie
--   * Abwesenheiten (team_absences)
--   * Teameinstellungen (team_settings)
--   * Pool-Dienstpläne und deren Daten
--   * Audit-Ereignisse zu Abwesenheiten, Mitarbeitern und sonstigen Teamdaten
--
-- Es werden alle Datumsbereiche gelöscht, nicht nur das Kalenderjahr 2027.
-- Vorher unbedingt ein Backup erstellen und in phpMyAdmin die richtige TEST-Datenbank auswählen.
-- Zuerst die Vorschau prüfen. Die Löschung beginnt erst mit START TRANSACTION.
--
-- Audit-Abgrenzung:
-- Gelöscht werden Audit-Einträge mit passenden Dienstplan-Objekttypen bzw.
-- Ereignispräfixen. Andere Audit-Einträge der Rotationsteams bleiben erhalten.

-- 1. Vorschau: betroffene Rotationsteams
SELECT id AS team_id, name AS team_name, schedule_model
FROM teams
WHERE schedule_model = 'rotation'
ORDER BY id;

-- 2. Vorschau: Anzahl der zu löschenden Datensätze je Tabelle
SELECT t.id AS team_id, t.name AS team_name, 'shifts' AS tabelle, COUNT(*) AS datensaetze
FROM teams t
LEFT JOIN shifts s ON s.team_id = t.id
WHERE t.schedule_model = 'rotation'
GROUP BY t.id, t.name

UNION ALL

SELECT t.id, t.name, 'free_requests', COUNT(fr.id)
FROM teams t
LEFT JOIN free_requests fr ON fr.team_id = t.id
WHERE t.schedule_model = 'rotation'
GROUP BY t.id, t.name

UNION ALL

SELECT t.id, t.name, 'shift_swap_offers', COUNT(so.id)
FROM teams t
LEFT JOIN shift_swap_offers so ON so.team_id = t.id
WHERE t.schedule_model = 'rotation'
GROUP BY t.id, t.name

UNION ALL

SELECT t.id, t.name, 'monthly_plan_statuses', COUNT(mps.team_id)
FROM teams t
LEFT JOIN monthly_plan_statuses mps ON mps.team_id = t.id
WHERE t.schedule_model = 'rotation'
GROUP BY t.id, t.name

UNION ALL

SELECT t.id, t.name, 'audit_events (Dienstplan)', COUNT(ae.id)
FROM teams t
LEFT JOIN audit_events ae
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

-- 3. Löschung innerhalb einer Transaktion
START TRANSACTION;

-- Zuerst abhängige Anträge und Tauschangebote entfernen.
DELETE fr
FROM free_requests fr
INNER JOIN teams t ON t.id = fr.team_id
WHERE t.schedule_model = 'rotation';

DELETE so
FROM shift_swap_offers so
INNER JOIN teams t ON t.id = so.team_id
WHERE t.schedule_model = 'rotation';

-- Danach die eigentlichen Dienste und gespeicherten Monatsstatus entfernen.
DELETE s
FROM shifts s
INNER JOIN teams t ON t.id = s.team_id
WHERE t.schedule_model = 'rotation';

DELETE mps
FROM monthly_plan_statuses mps
INNER JOIN teams t ON t.id = mps.team_id
WHERE t.schedule_model = 'rotation';

-- Nur Audit-Einträge löschen, die zum Rotationsdienstplan gehören.
-- Abwesenheits-, Mitarbeiter- und sonstige Team-Audit-Einträge bleiben bestehen.
DELETE ae
FROM audit_events ae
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

-- 4. Kontrolle: Diese Zähler müssen für alle Rotationsteams 0 ergeben.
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
