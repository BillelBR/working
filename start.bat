@echo off
rem Starts the platform on this computer with PHP's built-in server (no Apache needed).
rem Before the first start: open the XAMPP control panel and start MySQL.
rem Then open http://localhost:8080 in the browser. Employees' phones use the address of this computer, e.g. http://192.168.1.10:8080

setlocal
set PHP=C:\xampp\php\php.exe
if not exist "%PHP%" (
  echo PHP was not found at %PHP%. Edit start.bat and write the right path.
  pause
  exit /b 1
)
cd /d "%~dp0"
set PORT=8080

echo.
echo  Attendance platform
echo  -------------------
echo  This computer:   http://localhost:%PORT%
for /f "tokens=2 delims=:" %%a in ('ipconfig ^| findstr /c:"IPv4"') do echo  On the network: http://%%a:%PORT%   ^(spaces to be ignored^)
echo.
echo  Keep this window open. Close it to stop the platform.
echo.
start "Attendance worker" /min "%PHP%" bin\worker.php
"%PHP%" -S 0.0.0.0:%PORT% -t public public\index.php
