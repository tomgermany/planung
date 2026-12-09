@echo off
setlocal
cd /d "%~dp0"

if not defined JAVA_HOME (
    echo FEHLER: JAVA_HOME ist nicht gesetzt. Bitte JDK 21 installieren und JAVA_HOME konfigurieren.
    pause
    exit /b 1
)

if not exist "input\planung.json" (
    echo FEHLER: input\planung.json wurde nicht gefunden.
    echo Lege dort den JSON-Export aus der PHP-Anwendung ab.
    pause
    exit /b 1
)

call mvn -q clean package
if errorlevel 1 (
    echo FEHLER: Maven-Build fehlgeschlagen.
    pause
    exit /b 1
)

if not exist "output" mkdir "output"
"%JAVA_HOME%\bin\java.exe" -jar "target\local-optimizer.jar" "input\planung.json" "output"
if errorlevel 1 (
    echo FEHLER: Die lokale Optimierung wurde nicht erfolgreich abgeschlossen.
    pause
    exit /b 1
)

echo.
echo Fertig. Bitte Ergebnisbericht und SQL-Datei pruefen, bevor etwas importiert wird.
pause
