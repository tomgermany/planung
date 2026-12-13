# Microsoft SQL Server – derzeit nicht unterstützt

Die Anwendung unterstützt aktuell MySQL/MariaDB und SQLite. Microsoft SQL Server ist weder als PDO-Treiber noch als vollständiger SQL-Dialekt implementiert oder getestet.

Deshalb liegen hier bewusst noch keine scheinbar ausführbaren `schema.sql`- oder Reset-Skripte. Eine leere oder nur teilweise übersetzte SQL-Datei wäre gefährlich, weil sie eine nicht vorhandene Kompatibilität vortäuschen könnte.

Wenn SQL-Server-Unterstützung umgesetzt wird, müssen Schema, Reset-Skripte, Transaktionsverhalten, Datentypen, Indizes, Constraints und Integrationstests gemeinsam erstellt und geprüft werden.
