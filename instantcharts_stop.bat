@echo off
setlocal
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0instantcharts_stop.ps1" %*
endlocal
