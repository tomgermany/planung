# Dienstplanung

Webanwendung zur teamweiten Dienstplanung. JavaScript im Browser, PHP als Backend, MySQL als Datenbank. Node.js wird auf dem Webserver nicht vorausgesetzt.

## Projektstatus

Architektur- und Prototyping-Stadium. Siehe `docs/anforderungskonzept.md`, `docs/sicherheitsarchitektur.md` und `docs/technische-architektur.md`.

**Wichtig:** Bis zur vollständigen Umsetzung und Prüfung der Schlüsselverwaltung und Sicherheitsmaßnahmen ausschließlich synthetische Testdaten verwenden. Der Prototyp ist nicht für echte Mitarbeiter- oder Dienstplandaten freigegeben.

## Entwicklungsgrundsätze

- `main` bleibt stabil; neue Arbeiten erfolgen in Branches und Pull Requests.
- Jede Funktion erhält einen ausführlichen deutschen Kommentar.
- Fachliche Berechnungen werden getrennt von der Darstellung implementiert und getestet.
- Keine selbst entwickelten kryptografischen Verfahren.
