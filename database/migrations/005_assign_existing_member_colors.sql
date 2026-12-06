-- Vergibt für bereits vorhandene Teammitglieder unterscheidbare Kalenderfarben.
-- Individuell gespeicherte Farben bleiben unverändert; nur der gemeinsame Standardwert wird ersetzt.
UPDATE team_memberships
SET calendar_color = CASE MOD(user_id, 8)
    WHEN 0 THEN '#3971B9'
    WHEN 1 THEN '#26856B'
    WHEN 2 THEN '#9A6B18'
    WHEN 3 THEN '#8055A3'
    WHEN 4 THEN '#B65C32'
    WHEN 5 THEN '#547A34'
    WHEN 6 THEN '#A04468'
    ELSE '#4D697D'
END
WHERE calendar_color IS NULL OR UPPER(calendar_color) = '#3971B9';
