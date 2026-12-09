@echo off
setlocal
cd /d "%~dp0"
if not defined JAVA_HOME (
  echo FEHLER: JAVA_HOME ist nicht gesetzt. Bitte JDK 21 installieren.
  pause
  exit /b 1
)
if not exist "input\planung.json" (
  echo FEHLER: input\planung.json fehlt. Bitte zuerst den JSON-Export herunterladen.
  pause
  exit /b 1
)
set SECONDS=120
if not "%~1"=="" set SECONDS=%~1
call mvn -q clean package
if errorlevel 1 (
  echo FEHLER: Maven-Build fehlgeschlagen.
  pause
  exit /b 1
)
java -jar target\local-optimizer-1.0.0.jar --seconds=%SECONDS% %2
if errorlevel 1 (
  echo FEHLER: Optimierung fehlgeschlagen.
  pause
  exit /b 1
)
echo Fertig. Bitte output\report.md, output\plan.csv und output\import.sql pruefen.
pause
