@echo off
rem Builds Attendance.exe (the desktop launcher) with the C# compiler that comes with Windows. Nothing to install.
setlocal
cd /d "%~dp0.."
set CSC=%WINDIR%\Microsoft.NET\Framework64\v4.0.30319\csc.exe
if not exist "%CSC%" set CSC=%WINDIR%\Microsoft.NET\Framework\v4.0.30319\csc.exe
if not exist "%CSC%" (
  echo The C# compiler of Windows was not found. Install the ".NET Framework 4.x" feature of Windows.
  pause
  exit /b 1
)
powershell -NoProfile -ExecutionPolicy Bypass -File "desktop\make-icon.ps1"
if errorlevel 1 exit /b 1
"%CSC%" /nologo /codepage:65001 /target:winexe /optimize+ /win32icon:desktop\app.ico /out:Attendance.exe /r:System.Windows.Forms.dll /r:System.Drawing.dll desktop\Launcher.cs
if errorlevel 1 (
  echo Build failed.
  pause
  exit /b 1
)
echo Built: %CD%\Attendance.exe
