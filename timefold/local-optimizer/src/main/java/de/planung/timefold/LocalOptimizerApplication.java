package de.planung.timefold;

import ai.timefold.solver.core.api.domain.entity.PlanningEntity;
import ai.timefold.solver.core.api.domain.lookup.PlanningId;
import ai.timefold.solver.core.api.domain.solution.PlanningEntityCollectionProperty;
import ai.timefold.solver.core.api.domain.solution.PlanningScore;
import ai.timefold.solver.core.api.domain.solution.PlanningSolution;
import ai.timefold.solver.core.api.domain.solution.ProblemFactCollectionProperty;
import ai.timefold.solver.core.api.domain.valuerange.ValueRangeProvider;
import ai.timefold.solver.core.api.domain.variable.PlanningVariable;
import ai.timefold.solver.core.api.score.buildin.hardsoftlong.HardSoftLongScore;
import ai.timefold.solver.core.api.score.stream.Constraint;
import ai.timefold.solver.core.api.score.stream.ConstraintFactory;
import ai.timefold.solver.core.api.score.stream.ConstraintProvider;
import ai.timefold.solver.core.api.score.stream.ConstraintCollectors;
import ai.timefold.solver.core.api.score.stream.Joiners;
import ai.timefold.solver.core.api.solver.Solver;
import ai.timefold.solver.core.api.solver.SolverFactory;
import ai.timefold.solver.core.config.solver.SolverConfig;
import com.fasterxml.jackson.databind.JsonNode;
import com.fasterxml.jackson.databind.ObjectMapper;

import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.time.Duration;
import java.time.LocalDate;
import java.time.LocalDateTime;
import java.time.LocalTime;
import java.time.temporal.ChronoUnit;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.HashMap;
import java.util.List;
import java.util.Map;

/**
 * Lokaler Jahresdienstplan-Optimierer. Keine Datenbankverbindung, kein SaaS,
 * kein automatischer SQL-Import. Die Anwendung liest nur eine JSON-Datei.
 */
public final class LocalOptimizerApplication {
    private static final ObjectMapper JSON = new ObjectMapper();
    private static final String[][] MATRIX = {
            {"ND-WE", "FD-WE", "ND", "FD", "SD", "SD-WE"},
            {"FD-WE", "ND", "FD", "SD", "SD-WE", "ND-WE"},
            {"ND", "FD", "SD", "SD-WE", "ND-WE", "FD-WE"},
            {"FD", "SD", "SD-WE", "ND-WE", "FD-WE", "ND"},
            {"SD", "SD-WE", "ND-WE", "FD-WE", "ND", "FD"},
            {"SD-WE", "ND-WE", "FD-WE", "ND", "FD", "SD"}
    };
    private static final LocalDate ANCHOR = LocalDate.of(2026, 12, 28);

    private LocalOptimizerApplication() { }

    public static void main(String[] args) {
        try {
            Path input = Path.of("input", "planung.json");
            int seconds = 120;
            boolean includeProvisional = false;
            for (String arg : args) {
                if (arg.startsWith("--input=")) input = Path.of(arg.substring(8));
                else if (arg.startsWith("--seconds=")) seconds = Math.max(30, Integer.parseInt(arg.substring(10)));
                else if (arg.equals("--include-provisional")) includeProvisional = true;
            }
            if (!Files.isRegularFile(input)) throw new IllegalArgumentException("Eingabedatei fehlt: " + input.toAbsolutePath());
            InputData data = readInput(JSON.readTree(Files.readString(input, StandardCharsets.UTF_8)));
            if (data.employees.size() != 6) throw new IllegalArgumentException("Es werden genau sechs Rotationsmitglieder benötigt.");

            if (data.existingShiftCount > 0) {
                System.out.println("HINWEIS: Im Zieljahr sind bereits " + data.existingShiftCount
                        + " Dienste gespeichert. Die SQL-Ausgabe überschreibt keine vorhandenen Dienste.");
            }
            int perPhase = Math.max(5, seconds / 6);
            Roster best = null;
            int bestOffset = 0;
            for (int offset = 0; offset < 6; offset++) {
                Roster problem = createRoster(data, offset, includeProvisional);
                Solver<Roster> solver = SolverFactory.<Roster>create(new SolverConfig()
                        .withSolutionClass(Roster.class)
                        .withEntityClasses(ShiftBlock.class)
                        .withConstraintProviderClass(RosterConstraintProvider.class)
                        .withTerminationSpentLimit(Duration.ofSeconds(perPhase))
                        .withRandomSeed(20261209L + offset)).buildSolver();
                Roster solved = solver.solve(problem);
                System.out.println("Startphase " + (offset + 1) + "/6: " + solved.getScore());
                if (best == null || solved.getScore().compareTo(best.getScore()) > 0) {
                    best = solved;
                    bestOffset = offset;
                }
            }
            if (best == null) throw new IllegalStateException("Kein Ergebnis vom Solver erhalten.");
            Path output = Path.of("output");
            Files.createDirectories(output);
            writeOutputs(best, data, bestOffset, includeProvisional, output);
            System.out.println("Fertig. Startphase " + (bestOffset + 1) + ", Score " + best.getScore());
            System.out.println("Bitte report.md, plan.csv und import.sql vor dem Import prüfen.");
        } catch (Exception e) {
            System.err.println("Timefold-Fehler: " + e.getMessage());
            e.printStackTrace(System.err);
            System.exit(1);
        }
    }

    private static InputData readInput(JsonNode root) {
        if (root == null || !root.isObject()) throw new IllegalArgumentException("JSON-Wurzel muss ein Objekt sein.");
        InputData data = new InputData(requiredInt(root, "team_id"), requiredInt(root, "plan_year"));
        if (data.year < 2027 || data.year > 2035) throw new IllegalArgumentException("Planungsjahr außerhalb 2027–2035.");
        data.exportedBy = requiredInt(root, "exported_by");
        data.existingShiftCount = root.path("existing_shift_count").asInt(0);
        data.nightCreditPercent = root.path("night_shift_credit_percent").asDouble(12.5);
        data.restVariant = root.path("rest_variant").asText("current");
        if (!data.restVariant.equals("current") && !data.restVariant.equals("hours_24_48"))
            throw new IllegalArgumentException("Unbekannte Ruhezeitvariante: " + data.restVariant);
        for (JsonNode n : root.path("employees")) {
            Employee e = new Employee(requiredInt(n, "id"), requiredText(n, "display_name"), n.path("contract_weight").asLong(0));
            if (e.contractWeight <= 0) throw new IllegalArgumentException("Vertragsumfang fehlt: " + e.name);
            data.employees.add(e);
        }
        for (JsonNode n : root.path("absences")) {
            data.absences.add(new Absence(requiredInt(n, "employee_id"),
                    LocalDate.parse(requiredText(n, "start_date")),
                    LocalDate.parse(requiredText(n, "end_date")), requiredText(n, "status")));
        }
        for (JsonNode n : root.path("prior_shifts")) {
            LocalDate date = LocalDate.parse(requiredText(n, "date"));
            LocalTime start = LocalTime.parse(requiredText(n, "start_time"));
            LocalTime end = LocalTime.parse(requiredText(n, "end_time"));
            LocalDateTime startAt = date.atTime(start);
            LocalDateTime endAt = date.atTime(end);
            if (!endAt.isAfter(startAt)) endAt = endAt.plusDays(1);
            data.priorShifts.add(new PriorShift(requiredInt(n, "employee_id"), startAt, endAt,
                    requiredText(n, "type_code")));
        }
        if (data.employees.stream().map(Employee::getId).distinct().count() != 6)
            throw new IllegalArgumentException("Mitarbeiter-IDs sind nicht eindeutig.");
        return data;
    }

    private static int requiredInt(JsonNode n, String key) {
        if (!n.hasNonNull(key) || !n.get(key).canConvertToInt()) throw new IllegalArgumentException("Ungültiges Pflichtfeld: " + key);
        return n.get(key).asInt();
    }
    private static String requiredText(JsonNode n, String key) {
        if (!n.hasNonNull(key) || n.get(key).asText().isBlank()) throw new IllegalArgumentException("Ungültiges Pflichtfeld: " + key);
        return n.get(key).asText();
    }

    private static Roster createRoster(InputData data, int offset, boolean includeProvisional) {
        Roster roster = new Roster();
        roster.teamId = data.teamId; roster.year = data.year; roster.exportedBy = data.exportedBy;
        roster.nightCreditPercent = data.nightCreditPercent; roster.includeProvisional = includeProvisional;
        roster.restVariant = data.restVariant;
        roster.employees = data.employees; roster.absences = data.absences; roster.priorShifts = data.priorShifts;
        LocalDate first = LocalDate.of(data.year, 1, 1), last = LocalDate.of(data.year, 12, 31);
        LocalDate monday = first.minusDays(first.getDayOfWeek().getValue() - 1L);
        LocalDate lastMonday = last.minusDays(last.getDayOfWeek().getValue() - 1L);
        long totalContract = data.employees.stream().mapToLong(Employee::getContractWeight).sum();
        long workload = 0, weekend = 0, credits = 0;
        long totalWeekendWeeks = ChronoUnit.WEEKS.between(monday, lastMonday) + 1;
        Map<String, Long> families = new HashMap<>();

        for (LocalDate week = monday; !week.isAfter(lastMonday); week = week.plusWeeks(1)) {
            int weekIndex = (int) ChronoUnit.WEEKS.between(ANCHOR, week);
            String[] row = MATRIX[Math.floorMod(weekIndex + offset, 6)];
            for (int slot = 0; slot < row.length; slot++) {
                String code = row[slot];
                boolean isWeekend = code.endsWith("-WE");
                int firstDay = isWeekend ? 5 : 1, finalDay = isWeekend ? 7 : 4;
                List<ShiftDay> allDays = new ArrayList<>();
                for (int dow = firstDay; dow <= finalDay; dow++) {
                    LocalDate date = week.plusDays(dow - 1L);
                    String start = code.startsWith("FD") ? "06:00" : code.startsWith("SD") ? "14:00" : "22:00";
                    String end = code.startsWith("FD") ? "14:00" : code.startsWith("SD") ? "22:00" : "06:00";
                    boolean inYear = date.getYear() == data.year;
                    allDays.add(new ShiftDay(date, LocalTime.parse(start), LocalTime.parse(end), code, name(code), inYear));
                    if (inYear) {
                        workload++;
                        if (isWeekend) weekend++;
                        credits += code.startsWith("ND") ? Math.round(1000 * data.nightCreditPercent / 100.0) : 1000;
                        families.merge(family(code), 1L, Long::sum);
                    }
                }
                // Keine Blöcke außerhalb des Zieljahres planen; Vorjahresdienste kommen als feste Fakten hinein.
                if (allDays.stream().noneMatch(ShiftDay::inYear)) continue;
                int cycleId = Math.floorDiv(weekIndex, 6);
                LocalDate cycleEnd = ANCHOR.plusWeeks((long) (cycleId + 1) * 6).minusDays(1);
                boolean completeCycle = !cycleEnd.isAfter(last);
                String parentId = week + "|" + code;
                if (isWeekend) {
                    roster.blocks.add(new ShiftBlock(parentId, parentId, week, code, allDays,
                            data.employees.get(slot), data.absences, data.nightCreditPercent,
                            includeProvisional, cycleId, completeCycle, data.restVariant));
                } else {
                    // Werktagsblöcke sind ausschließlich in zwei Hälften teilbar (Mo/Di und Mi/Do).
                    List<ShiftDay> firstHalf = new ArrayList<>(allDays.subList(0, 2));
                    List<ShiftDay> secondHalf = new ArrayList<>(allDays.subList(2, 4));
                    if (firstHalf.stream().anyMatch(ShiftDay::inYear)) {
                        roster.blocks.add(new ShiftBlock(parentId + "|A", parentId, week, code,
                                firstHalf, data.employees.get(slot), data.absences, data.nightCreditPercent,
                                includeProvisional, cycleId, completeCycle, data.restVariant));
                    }
                    if (secondHalf.stream().anyMatch(ShiftDay::inYear)) {
                        roster.blocks.add(new ShiftBlock(parentId + "|B", parentId, week, code,
                                secondHalf, data.employees.get(slot), data.absences, data.nightCreditPercent,
                                includeProvisional, cycleId, completeCycle, data.restVariant));
                    }
                }
            }
        }
        for (Employee e : roster.employees) {
            e.targetWorkloadMilli = target(workload, e.contractWeight, totalContract);
            // Pro Wochenende gibt es drei zu besetzende Dienste; die Zahl der gearbeiteten Wochenenden
            // wird proportional zu diesen 3 × Wochenenddiensten verteilt.
            e.targetWeekendMilli = target(totalWeekendWeeks * 3, e.contractWeight, totalContract);
            e.targetCreditMilli = target(credits, e.contractWeight, totalContract);
            e.targetFdMilli = target(families.getOrDefault("FD", 0L), e.contractWeight, totalContract);
            e.targetSdMilli = target(families.getOrDefault("SD", 0L), e.contractWeight, totalContract);
            e.targetNdMilli = target(families.getOrDefault("ND", 0L), e.contractWeight, totalContract);
        }
        return roster;
    }
    private static long target(long total, long share, long all) {
        return all == 0 ? 0 : Math.round((double) total * 1000.0 * share / all);
    }
    private static String family(String code) { return code.startsWith("FD") ? "FD" : code.startsWith("SD") ? "SD" : "ND"; }
    private static String name(String code) {
        return switch (code) {
            case "FD" -> "Frühdienst"; case "SD" -> "Spätdienst"; case "ND" -> "Nachtdienst";
            case "FD-WE" -> "Frühdienst Wochenende"; case "SD-WE" -> "Spätdienst Wochenende";
            case "ND-WE" -> "Nachtdienst Wochenende"; default -> throw new IllegalArgumentException("Unbekannter Dienst: " + code);
        };
    }

    private static void writeOutputs(Roster roster, InputData data, int offset, boolean includeProvisional, Path out) throws IOException {
        long totalWeekendWeeks = roster.blocks.stream().filter(b -> b.getWeekendUnits() > 0)
                .map(b -> b.weekMonday).distinct().count();
        List<AssignedShift> shifts = new ArrayList<>();
        for (ShiftBlock block : roster.blocks) {
            if (block.getAssignedEmployee() == null) continue;
            for (ShiftDay day : block.days) if (day.inYear) shifts.add(new AssignedShift(day, block.getAssignedEmployee()));
        }
        shifts.sort(Comparator.comparing((AssignedShift s) -> s.day.date).thenComparing(s -> s.day.start));
        StringBuilder csv = new StringBuilder("Datum;Beginn;Ende;Dienst;Mitarbeiter-ID;Mitarbeiter;Dienstname\n");
        StringBuilder sql = new StringBuilder();
        sql.append("-- Timefold-Testimport; vor dem Import report.md und plan.csv prüfen.\n")
           .append("-- Nur INSERTs; keine vorhandenen Dienste werden gelöscht oder aktualisiert.\n")
           .append("-- Bereits vorhandene Team/Datum/Beginn/Dienstcode-Kombinationen werden übersprungen.\n")
           .append("START TRANSACTION;\n\n");
        for (AssignedShift s : shifts) {
            csv.append(s.day.date).append(';').append(s.day.start).append(';').append(s.day.end).append(';')
                    .append(s.day.code).append(';').append(s.employee.id).append(';')
                    .append(csv(s.employee.name)).append(';').append(csv(s.day.name)).append('\n');
            sql.append("INSERT INTO shifts (team_id, employee_id, employee_user_id, is_pool_open, date_value, start_time, end_time, type_code, type_name, note, created_by)\n")
               .append("SELECT ").append(roster.teamId).append(", '").append(s.employee.id).append("', ")
               .append(s.employee.id).append(", 0, '").append(s.day.date).append("', '").append(s.day.start)
               .append(":00', '").append(s.day.end).append(":00', '").append(s.day.code).append("', '")
               .append(sql(s.day.name)).append("', 'Timefold-Lokal', ").append(roster.exportedBy).append("\n")
               .append("WHERE NOT EXISTS (SELECT 1 FROM shifts WHERE team_id = ").append(roster.teamId)
               .append(" AND date_value = '").append(s.day.date).append("' AND start_time = '").append(s.day.start)
               .append(":00' AND type_code = '").append(s.day.code).append("' AND is_pool_open = 0);\n\n");
        }
        sql.append("COMMIT;\n");
        Files.writeString(out.resolve("plan.csv"), csv, StandardCharsets.UTF_8);
        Files.writeString(out.resolve("import.sql"), sql, StandardCharsets.UTF_8);

        StringBuilder report = new StringBuilder("# Timefold-Jahresplanung ").append(roster.year).append("\n\n")
                .append("- Team-ID: ").append(roster.teamId).append("\n")
                .append("- Startphase: ").append(offset + 1).append(" von 6\n")
                .append("- Ruhezeitvariante: ").append(roster.restVariant).append("\n")
                .append("- Score: ").append(roster.getScore()).append("\n")
                .append("- Dienste im Zieljahr: ").append(shifts.size()).append("\n")
                .append("- Bereits vorhandene Dienste beim Export: ").append(data.existingShiftCount).append("\n")
                .append("- Vorläufige Abwesenheiten als harte Sperre: ").append(includeProvisional ? "ja" : "nein").append("\n\n")
                .append("| Mitarbeiter | Vertrag | Dienste | FD | SD | ND | gearbeitete Wochenenden | freie Wochenenden | Ziel Dienste |\n")
                .append("|---|---:|---:|---:|---:|---:|---:|---:|---:|\n");
        for (Employee e : roster.employees) {
            long all = 0, fd = 0, sd = 0, nd = 0, we = 0;
            java.util.Set<LocalDate> workedWeekendWeeks = new java.util.HashSet<>();
            for (ShiftBlock b : roster.blocks) if (b.getAssignedEmployee() == e) {
                all += b.getWorkloadUnits();
                if (b.code.startsWith("FD")) fd += b.getWorkloadUnits();
                if (b.code.startsWith("SD")) sd += b.getWorkloadUnits();
                if (b.code.startsWith("ND")) nd += b.getWorkloadUnits();
                if (b.code.endsWith("-WE")) { we += b.getWorkloadUnits(); if (b.getWeekendUnits() > 0) workedWeekendWeeks.add(b.weekMonday); }
            }
            report.append("| ").append(e.name).append(" | ").append(String.format("%.2f", e.contractWeight / 1200.0)).append(" h/Woche | ").append(all)
                    .append(" | ").append(fd).append(" | ").append(sd).append(" | ").append(nd)
                    .append(" | ").append(workedWeekendWeeks.size()).append(" | ").append(Math.max(0, totalWeekendWeeks - workedWeekendWeeks.size()))
                    .append(" | ").append(String.format("%.1f", e.targetWorkloadMilli / 1000.0)).append(" |\n");
        }
        long fixed = roster.blocks.stream().filter(ShiftBlock::hasFixedAbsenceConflict).count();
        long provisional = roster.blocks.stream().filter(ShiftBlock::hasProvisionalAbsenceConflict).count();
        long rest = 0;
        long sameDay = 0;
        for (int i = 0; i < roster.blocks.size(); i++) for (int j = i + 1; j < roster.blocks.size(); j++) {
            ShiftBlock a = roster.blocks.get(i), b = roster.blocks.get(j);
            if (a.getAssignedEmployee() != null && a.getAssignedEmployee() == b.getAssignedEmployee()) {
                if (a.hasSameCalendarDay(b)) sameDay++;
                if (a.hasRestConflict(b)) rest++;
            }
        }
        for (ShiftBlock block : roster.blocks) for (PriorShift prior : roster.priorShifts) {
            if (block.hasRestConflict(prior)) rest++;
        }
        report.append("\n## Konflikte\n\n")
                .append("- Blöcke mit fester Abwesenheit: **").append(fixed).append("**\n")
                .append("- Blöcke mit vorläufiger Abwesenheit: **").append(provisional).append("**\n")
                .append("- Konfliktpaare mit zu kurzer Ruhezeit: **").append(rest).append("**\n")
                .append("- Mehrfachbelegungen am selben Kalendertag: **").append(sameDay).append("**\n\n")
                .append("## Hinweise\n\n")
                .append("- Dienstbelastung zählt tatsächliche Diensttage; Nachtdienste zählen voll.\n")
                .append("- Mindestens zwei freie Wochenenden je vollständigem Sechs-Wochen-Zyklus werden als starkes Optimierungsziel berücksichtigt.\n")
                .append("- Nachtgutschrift wirkt nur auf die nachrangige Stundenkonto-Bewertung.\n")
                .append("- Feste Abwesenheiten sind harte Einschränkungen. Ruhezeitverletzungen folgen als zweites Optimierungsziel nach der Vertragsbelastung und werden ausgewiesen.\n")
                .append("- SQL fügt nur fehlende Kombinationen ein; es löscht oder aktualisiert keine Zeile.\n")
                .append("- Vorjahresdienste der letzten drei Tage werden nur als Ruhezeit-Kontext berücksichtigt.\n")
                .append("- Der Export enthält keine E-Mail-Adressen, Passwörter, Abwesenheitsgründe oder internen Notizen.\n");
        Files.writeString(out.resolve("report.md"), report, StandardCharsets.UTF_8);
        JSON.writerWithDefaultPrettyPrinter().writeValue(out.resolve("result.json").toFile(),
                Map.of("team_id", roster.teamId, "plan_year", roster.year, "start_phase", offset + 1,
                        "score", roster.getScore().toString(), "rest_variant", roster.restVariant, "assigned_shifts", shifts.size(),
                        "fixed_absence_conflicts", fixed, "rest_conflict_pairs", rest,
                        "same_day_conflict_pairs", sameDay));
    }
    private static String csv(String value) { return "\"" + value.replace("\"", "\"\"") + "\""; }
    private static String sql(String value) { return value.replace("'", "''"); }

    private record AssignedShift(ShiftDay day, Employee employee) { }
    private static final class InputData {
        final int teamId, year;
        int exportedBy, existingShiftCount;
        double nightCreditPercent;
        String restVariant = "current";
        final List<Employee> employees = new ArrayList<>();
        final List<Absence> absences = new ArrayList<>();
        final List<PriorShift> priorShifts = new ArrayList<>();
        InputData(int teamId, int year) { this.teamId = teamId; this.year = year; }
    }
    public record Absence(int employeeId, LocalDate startDate, LocalDate endDate, String status) { }
    public record PriorShift(int employeeId, LocalDateTime startAt, LocalDateTime endAt, String code) { }
    public record ShiftDay(LocalDate date, LocalTime start, LocalTime end, String code, String name, boolean inYear) {
        LocalDateTime startAt() { return date.atTime(start); }
        LocalDateTime endAt() {
            LocalDateTime value = date.atTime(end);
            return end.isBefore(start) ? value.plusDays(1) : value;
        }
    }
    public static class Employee {
        final int id; final String name; final long contractWeight;
        long targetWorkloadMilli, targetWeekendMilli, targetCreditMilli, targetFdMilli, targetSdMilli, targetNdMilli;
        Employee(int id, String name, long contractWeight) { this.id = id; this.name = name; this.contractWeight = contractWeight; }
        public int getId() { return id; } public String getName() { return name; }
        public long getContractWeight() { return contractWeight; }
        public long getTargetWorkloadMilli() { return targetWorkloadMilli; }
        public long getTargetWeekendMilli() { return targetWeekendMilli; }
        public long getTargetCreditMilli() { return targetCreditMilli; }
        public long getTargetFdMilli() { return targetFdMilli; }
        public long getTargetSdMilli() { return targetSdMilli; }
        public long getTargetNdMilli() { return targetNdMilli; }
    }

    @PlanningSolution
    public static class Roster {
        int teamId, year, exportedBy; double nightCreditPercent; boolean includeProvisional; String restVariant = "current";
        List<Employee> employees = new ArrayList<>(); List<Absence> absences = new ArrayList<>();
        List<PriorShift> priorShifts = new ArrayList<>();
        List<ShiftBlock> blocks = new ArrayList<>(); HardSoftLongScore score;
        @ProblemFactCollectionProperty @ValueRangeProvider(id = "employeeRange")
        public List<Employee> getEmployees() { return employees; }
        public void setEmployees(List<Employee> value) { employees = value; }
        @ProblemFactCollectionProperty public List<Absence> getAbsences() { return absences; }
        public void setAbsences(List<Absence> value) { absences = value; }
        @ProblemFactCollectionProperty public List<PriorShift> getPriorShifts() { return priorShifts; }
        public void setPriorShifts(List<PriorShift> value) { priorShifts = value; }
        @PlanningEntityCollectionProperty public List<ShiftBlock> getBlocks() { return blocks; }
        public void setBlocks(List<ShiftBlock> value) { blocks = value; }
        @PlanningScore public HardSoftLongScore getScore() { return score; }
        public void setScore(HardSoftLongScore value) { score = value; }
    }

    @PlanningEntity
    public static class ShiftBlock {
        String id; String parentBlockId; LocalDate weekMonday; String code; List<ShiftDay> days;
        List<Absence> absences; double nightPercent; boolean includeProvisional;
        int cycleId; boolean completeCycle; String restVariant; Employee assignedEmployee;
        public ShiftBlock() { }
        ShiftBlock(String id, String parentBlockId, LocalDate weekMonday, String code, List<ShiftDay> days,
                   Employee employee, List<Absence> absences, double nightPercent, boolean includeProvisional,
                   int cycleId, boolean completeCycle, String restVariant) {
            this.id=id; this.parentBlockId=parentBlockId; this.weekMonday=weekMonday; this.code=code; this.days=days;
            this.assignedEmployee=employee; this.absences=absences; this.nightPercent=nightPercent;
            this.includeProvisional=includeProvisional; this.cycleId=cycleId; this.completeCycle=completeCycle;
            this.restVariant=restVariant;
        }
        @PlanningId public String getId() { return id; }
        @PlanningVariable(valueRangeProviderRefs = "employeeRange")
        public Employee getAssignedEmployee() { return assignedEmployee; }
        public void setAssignedEmployee(Employee value) { assignedEmployee=value; }
        public long getWorkloadUnits() { return days.stream().filter(ShiftDay::inYear).count(); }
        public long getWeekendUnits() { return code.endsWith("-WE") ? getWorkloadUnits() : 0; }
        public int getCycleId() { return cycleId; }
        public int getAssignedEmployeeId() { return assignedEmployee == null ? -1 : assignedEmployee.id; }
        public LocalDate getWeekMonday() { return weekMonday; }
        public String getParentBlockId() { return parentBlockId; }
        public long getCreditUnits() {
            return code.startsWith("ND") ? Math.round(getWorkloadUnits() * 1000 * nightPercent / 100.0) : getWorkloadUnits() * 1000;
        }
        public String family() { return LocalOptimizerApplication.family(code); }
        boolean hasFixedAbsenceConflict() { return hasAbsence("fest"); }
        boolean hasProvisionalAbsenceConflict() { return hasAbsence("vorlaeufig"); }
        private boolean hasAbsence(String status) {
            if (assignedEmployee == null) return false;
            for (Absence absence : absences) {
                if (absence.employeeId() != assignedEmployee.id || !absence.status().equals(status)) continue;
                for (ShiftDay day : days) {
                    if (!day.inYear()) continue;
                    LocalDate shiftEnd = day.code().startsWith("ND") ? day.date().plusDays(1) : day.date();
                    if (!day.date().isAfter(absence.endDate()) && !shiftEnd.isBefore(absence.startDate())) return true;
                }
            }
            return false;
        }
        boolean hasPreferredRecoveryShortfall(ShiftBlock other) {
            if (parentBlockId.equals(other.parentBlockId)) return false;
            if (assignedEmployee == null || assignedEmployee != other.assignedEmployee) return false;
            List<DayWithBlock> all = new ArrayList<>();
            for (ShiftDay day : days) all.add(new DayWithBlock(day, this));
            for (ShiftDay day : other.days) all.add(new DayWithBlock(day, other));
            all.sort(Comparator.comparing(x -> x.day.startAt()));
            for (int i=1; i<all.size(); i++) {
                DayWithBlock prev=all.get(i-1), next=all.get(i);
                if (prev.block == next.block || prev.day.code().startsWith("ND")) continue;
                long fullFreeDays = ChronoUnit.DAYS.between(prev.day.endAt().toLocalDate(), next.day.startAt().toLocalDate()) - 1;
                if (fullFreeDays == 1) return true;
            }
            return false;
        }
        boolean hasPreferredRecoveryShortfall(PriorShift prior) {
            if (assignedEmployee == null || assignedEmployee.id != prior.employeeId()) return false;
            if (prior.code().startsWith("ND")) return false;
            for (ShiftDay day : days) {
                if (day.startAt().isBefore(prior.endAt())) continue;
                long freeDays = ChronoUnit.DAYS.between(prior.endAt().toLocalDate(), day.startAt().toLocalDate()) - 1;
                return freeDays == 1;
            }
            return false;
        }
        boolean hasSameCalendarDay(ShiftBlock other) {
            if (assignedEmployee == null || assignedEmployee != other.assignedEmployee) return false;
            for (ShiftDay day : days) for (ShiftDay otherDay : other.days) {
                if (day.inYear() && otherDay.inYear() && day.date().equals(otherDay.date())) return true;
            }
            return false;
        }
        boolean hasRestConflict(PriorShift prior) {
            if (assignedEmployee == null || assignedEmployee.id != prior.employeeId()) return false;
            for (ShiftDay day : days) {
                if (day.startAt().isBefore(prior.endAt())) {
                    if (day.endAt().isAfter(prior.startAt())) return true;
                    continue;
                }
                if (restVariant.equals("hours_24_48")) {
                    long gap = ChronoUnit.MINUTES.between(prior.endAt(), day.startAt());
                    long required = prior.code().startsWith("ND") ? 48 * 60L : 24 * 60L;
                    return gap < required;
                }
                long fullFreeDays = ChronoUnit.DAYS.between(prior.endAt().toLocalDate(), day.startAt().toLocalDate()) - 1;
                long requiredFreeDays = prior.code().startsWith("ND") ? 2 : 1;
                return fullFreeDays < requiredFreeDays;
            }
            return false;
        }
        boolean hasRestConflict(ShiftBlock other) {
            if (parentBlockId.equals(other.parentBlockId)) return false;
            if (assignedEmployee == null || assignedEmployee != other.assignedEmployee) return false;
            List<DayWithBlock> all = new ArrayList<>();
            for (ShiftDay day : days) all.add(new DayWithBlock(day, this));
            for (ShiftDay day : other.days) all.add(new DayWithBlock(day, other));
            all.sort(Comparator.comparing(x -> x.day.startAt()));
            for (int i=1; i<all.size(); i++) {
                DayWithBlock prev=all.get(i-1), next=all.get(i);
                if (prev.block == next.block) continue;
                long gap=ChronoUnit.MINUTES.between(prev.day.endAt(), next.day.startAt());
                if (restVariant.equals("hours_24_48")) {
                    long required=prev.day.code().startsWith("ND") ? 48*60L : 24*60L;
                    if (gap < required) return true;
                } else {
                    long fullFreeDays = ChronoUnit.DAYS.between(prev.day.endAt().toLocalDate(), next.day.startAt().toLocalDate()) - 1;
                    long requiredFreeDays = prev.day.code().startsWith("ND") ? 2 : 1;
                    if (fullFreeDays < requiredFreeDays) return true;
                }
            }
            return false;
        }
        private record DayWithBlock(ShiftDay day, ShiftBlock block) { }
    }

    public static class RosterConstraintProvider implements ConstraintProvider {
        @Override public Constraint[] defineConstraints(ConstraintFactory f) {
            return new Constraint[] { fixedAbsence(f), provisionalAbsenceHard(f), provisionalAbsenceSoft(f),
                    sameCalendarDay(f), rest(f), restPriorShifts(f),
                    minimumFreeWeekends(f), preferredRecovery(f), preferredRecoveryPriorShifts(f), splitWeekdayBlock(f), workload(f), weekend(f), family(f,"FD",Employee::getTargetFdMilli),
                    family(f,"SD",Employee::getTargetSdMilli), family(f,"ND",Employee::getTargetNdMilli),
                    creditedHours(f) };
        }
        private Constraint fixedAbsence(ConstraintFactory f) {
            return f.forEach(ShiftBlock.class).filter(ShiftBlock::hasFixedAbsenceConflict)
                    .penalize(HardSoftLongScore.ONE_HARD).asConstraint("Feste Abwesenheit");
        }
        private Constraint provisionalAbsenceHard(ConstraintFactory f) {
            return f.forEach(ShiftBlock.class).filter(b -> b.includeProvisional && b.hasProvisionalAbsenceConflict())
                    .penalize(HardSoftLongScore.ONE_HARD).asConstraint("Vorläufige Abwesenheit (hart)");
        }
        private Constraint provisionalAbsenceSoft(ConstraintFactory f) {
            return f.forEach(ShiftBlock.class).filter(b -> !b.includeProvisional && b.hasProvisionalAbsenceConflict())
                    .penalize(HardSoftLongScore.ofSoft(100)).asConstraint("Vorläufige Abwesenheit (weich)");
        }
        private Constraint sameCalendarDay(ConstraintFactory f) {
            // Eine Person darf an einem Kalendertag höchstens einen Dienstblock übernehmen.
            // Diese Regel ist hart: Eine gute Stundenverteilung kann sie niemals aufwiegen.
            return f.forEachUniquePair(ShiftBlock.class, Joiners.equal(ShiftBlock::getAssignedEmployee),
                            Joiners.filtering((a, b) -> a.getAssignedEmployee() != null && a.hasSameCalendarDay(b)))
                    .penalize(HardSoftLongScore.ONE_HARD)
                    .asConstraint("Höchstens ein Dienst pro Kalendertag");
        }
        private Constraint rest(ConstraintFactory f) {
            return f.forEachUniquePair(ShiftBlock.class, Joiners.equal(ShiftBlock::getAssignedEmployee),
                            Joiners.filtering((a,b) -> a.getAssignedEmployee()!=null && a.hasRestConflict(b)))
                    .penalize(HardSoftLongScore.ONE_HARD)
                    .asConstraint("Mindest-Ruhezeit");
        }
        private Constraint restPriorShifts(ConstraintFactory f) {
            return f.forEach(ShiftBlock.class)
                    .join(PriorShift.class, Joiners.equal(ShiftBlock::getAssignedEmployeeId, PriorShift::employeeId))
                    .filter((block, prior) -> block.hasRestConflict(prior))
                    .penalize(HardSoftLongScore.ofSoft(1_000_000_000L))
                    .asConstraint("Ruhezeit nach Vorjahresdienst");
        }
        private Constraint preferredRecoveryPriorShifts(ConstraintFactory f) {
            return f.forEach(ShiftBlock.class)
                    .join(PriorShift.class, Joiners.equal(ShiftBlock::getAssignedEmployeeId, PriorShift::employeeId))
                    .filter((block, prior) -> block.hasPreferredRecoveryShortfall(prior))
                    .penalize(HardSoftLongScore.ofSoft(10_000_000L))
                    .asConstraint("Erholung nach Vorjahresdienst bevorzugen");
        }
        private Constraint minimumFreeWeekends(ConstraintFactory f) {
            return f.forEach(ShiftBlock.class)
                    .filter(b -> b.completeCycle && b.getWeekendUnits() > 0 && b.getAssignedEmployee() != null)
                    .groupBy(ShiftBlock::getAssignedEmployee, ShiftBlock::getCycleId,
                            ConstraintCollectors.countDistinct(ShiftBlock::getWeekMonday))
                    .filter((employee, cycle, workedWeekends) -> workedWeekends > 4)
                    .penalizeLong(HardSoftLongScore.ofSoft(1_000_000L), (employee, cycle, workedWeekends) -> workedWeekends - 4)
                    .asConstraint("Mindestens zwei freie Wochenenden je Sechs-Wochen-Zyklus");
        }
        private Constraint preferredRecovery(ConstraintFactory f) {
            return f.forEachUniquePair(ShiftBlock.class, Joiners.equal(ShiftBlock::getAssignedEmployee),
                            Joiners.filtering((a, b) -> a.getAssignedEmployee() != null
                                    && a.hasPreferredRecoveryShortfall(b)))
                    .penalize(HardSoftLongScore.ofSoft(10_000_000L))
                    .asConstraint("Zwei freie Tage nach Früh oder Spät bevorzugen");
        }
        private Constraint splitWeekdayBlock(ConstraintFactory f) {
            return f.forEachUniquePair(ShiftBlock.class, Joiners.equal(ShiftBlock::getParentBlockId))
                    .filter((a, b) -> a.getAssignedEmployee() != null && b.getAssignedEmployee() != null
                            && a.getAssignedEmployee() != b.getAssignedEmployee())
                    .penalize(HardSoftLongScore.ofSoft(500L))
                    .asConstraint("Werktagsblock möglichst zusammenhalten");
        }
        private Constraint workload(ConstraintFactory f) {
            return f.forEach(ShiftBlock.class).filter(b -> b.getAssignedEmployee()!=null && b.getWorkloadUnits()>0)
                    .groupBy(ShiftBlock::getAssignedEmployee, ConstraintCollectors.sumLong(ShiftBlock::getWorkloadUnits))
                    .penalizeLong(HardSoftLongScore.ofSoft(1_000_000_000_000L),
                            (e,actual) -> Math.abs(actual*1000L-e.targetWorkloadMilli))
                    .asConstraint("Belastung nach Vertragsumfang");
        }
        private Constraint weekend(ConstraintFactory f) {
            return f.forEach(ShiftBlock.class).filter(b -> b.getAssignedEmployee()!=null && b.getWeekendUnits()>0)
                    .groupBy(ShiftBlock::getAssignedEmployee, ConstraintCollectors.countDistinct(ShiftBlock::getWeekMonday))
                    .penalizeLong(HardSoftLongScore.ofSoft(10_000L),
                            (e,actual) -> Math.abs(actual*1000L-e.targetWeekendMilli))
                    .asConstraint("Verteilung vollständig freier Wochenenden");
        }
        private Constraint family(ConstraintFactory f, String family, java.util.function.ToLongFunction<Employee> target) {
            return f.forEach(ShiftBlock.class).filter(b -> b.getAssignedEmployee()!=null && b.family().equals(family) && b.getWorkloadUnits()>0)
                    .groupBy(ShiftBlock::getAssignedEmployee, ConstraintCollectors.sumLong(ShiftBlock::getWorkloadUnits))
                    .penalizeLong(HardSoftLongScore.ofSoft(1_000L),
                            (e,actual) -> Math.abs(actual*1000L-target.applyAsLong(e)))
                    .asConstraint("Verteilung " + family);
        }
        private Constraint creditedHours(ConstraintFactory f) {
            return f.forEach(ShiftBlock.class).filter(b -> b.getAssignedEmployee()!=null && b.getWorkloadUnits()>0)
                    .groupBy(ShiftBlock::getAssignedEmployee, ConstraintCollectors.sumLong(ShiftBlock::getCreditUnits))
                    .penalizeLong(HardSoftLongScore.ONE_SOFT,
                            (e,actual) -> Math.abs(actual*1000L-e.targetCreditMilli))
                    .asConstraint("Angerechnete Stunden");
        }
    }
}
