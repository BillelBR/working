@echo off
rem Installs the desktop application: builds Attendance.exe if needed, then puts an icon on the desktop and in the Start menu.
rem   install.bat              icon on the desktop and in the Start menu
rem   install.bat autostart    the same, and the platform also starts with Windows (recommended on the computer that serves the others)
setlocal
cd /d "%~dp0.."
if not exist Attendance.exe call desktop\build.bat
if not exist Attendance.exe exit /b 1
if /i "%~1"=="autostart" (
  powershell -NoProfile -ExecutionPolicy Bypass -File "desktop\Install-Shortcuts.ps1" -Autostart
) else (
  powershell -NoProfile -ExecutionPolicy Bypass -File "desktop\Install-Shortcuts.ps1"
)
echo.
echo Done. Double-click "Attendance platform" on the desktop.
pause
