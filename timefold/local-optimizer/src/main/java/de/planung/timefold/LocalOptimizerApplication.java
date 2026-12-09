package de.planung.timefold;

import com.fasterxml.jackson.databind.JsonNode;
import com.fasterxml.jackson.databind.ObjectMapper;

import java.nio.file.Files;
import java.nio.file.Path;

/**
 * Einstiegspunkt für den lokalen Timefold-Optimierer.
 *
 * In diesem ersten Projektschritt prüfen wir nur, ob die Kommandozeile,
 * Java-Laufzeit und JSON-Verarbeitung funktionieren. Die eigentliche
 * Dienstplanoptimierung und der SQL-Export folgen, sobald das verbindliche
 * Exportformat aus der PHP-Anwendung feststeht.
 */
public final class LocalOptimizerApplication {

    private LocalOptimizerApplication() {
        // Verhindert, dass diese reine Startklasse instanziiert wird.
    }

    public static void main(String[] args) throws Exception {
        if (args.length < 2) {
            System.err.println("Aufruf: java -jar local-optimizer.jar <eingabe.json> <ausgabeverzeichnis>");
            System.exit(2);
        }

        Path inputFile = Path.of(args[0]);
        Path outputDirectory = Path.of(args[1]);

        if (!Files.isRegularFile(inputFile)) {
            throw new IllegalArgumentException("Eingabedatei nicht gefunden: " + inputFile);
        }

        Files.createDirectories(outputDirectory);

        ObjectMapper mapper = new ObjectMapper();
        JsonNode input = mapper.readTree(inputFile.toFile());

        if (input == null || !input.isObject()) {
            throw new IllegalArgumentException("Die Eingabedatei muss ein JSON-Objekt enthalten.");
        }

        System.out.println("JSON-Datei erfolgreich gelesen: " + inputFile.toAbsolutePath());
        System.out.println("Vorhandene oberste JSON-Felder:");
        input.fieldNames().forEachRemaining(name -> System.out.println(" - " + name));

        System.out.println();
        System.out.println("Die Timefold-Optimierungslogik ist noch nicht aktiviert.");
        System.out.println("Bitte noch keine Ergebnisdatei importieren. Das Exportformat und");
        System.out.println("die fachlichen Constraints werden im nächsten Entwicklungsschritt ergänzt.");
    }
}
