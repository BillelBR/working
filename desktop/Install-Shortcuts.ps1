# Puts "Attendance" on the desktop and in the Start menu. Run through desktop\install.bat.
param([switch]$Autostart)
$root = Split-Path -Parent $PSScriptRoot
$exe = Join-Path $root 'Attendance.exe'
if (-not (Test-Path $exe)) { Write-Error 'Attendance.exe was not built.'; exit 1 }
$shell = New-Object -ComObject WScript.Shell
$name = 'Attendance platform.lnk'
foreach ($dir in @([Environment]::GetFolderPath('Desktop'), (Join-Path ([Environment]::GetFolderPath('Programs')) ''))) {
  $lnk = $shell.CreateShortcut((Join-Path $dir $name))
  $lnk.TargetPath = $exe
  $lnk.WorkingDirectory = $root
  $lnk.IconLocation = $exe
  $lnk.Description = 'Attendance platform'
  $lnk.Save()
  Write-Host ('Shortcut: ' + (Join-Path $dir $name))
}
if ($Autostart) {
  Set-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run' -Name 'AttendancePlatform' -Value ('"' + $exe + '" --minimized')
  Write-Host 'The platform will start with Windows.'
}
