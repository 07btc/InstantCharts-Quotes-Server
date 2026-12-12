@echo off
setlocal
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0instantcharts_start.ps1" %*
endlocal
