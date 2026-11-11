@echo off
rem Removes the shortcuts and the start-with-Windows entry. The platform and its data are not touched.
setlocal
cd /d "%~dp0.."
Attendance.exe --stop
powershell -NoProfile -ExecutionPolicy Bypass -Command "Remove-Item ([Environment]::GetFolderPath('Desktop') + '\Attendance platform.lnk') -ErrorAction SilentlyContinue; Remove-Item ([Environment]::GetFolderPath('Programs') + '\Attendance platform.lnk') -ErrorAction SilentlyContinue; Remove-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run' -Name 'AttendancePlatform' -ErrorAction SilentlyContinue"
echo Removed.
pause
