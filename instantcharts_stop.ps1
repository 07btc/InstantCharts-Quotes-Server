<#
.SYNOPSIS
    Stops the quotes service (and removes it with -Remove).
#>
[CmdletBinding()]
param(
    [string]$Service = 'InstantChartsQuotes',
    [string]$Python  = 'C:\server\python\python.exe',
    [string]$Project = 'C:\www\instantcharts',
    [int]$Port       = 2189,
    [switch]$Remove
)

$ErrorActionPreference = 'Continue'

if (Get-Service $Service -ErrorAction SilentlyContinue) {
    if ((Get-Service $Service).Status -eq 'Running') {
        Write-Host "Stopping service $Service..."
        Stop-Service $Service -Force
        (Get-Service $Service).WaitForStatus('Stopped', [TimeSpan]::FromSeconds(30))
    } else {
        Write-Host "Service $Service is already stopped" -ForegroundColor Yellow
    }
} else {
    Write-Host 'Service is not installed' -ForegroundColor Yellow
}

if ($Remove) {
    if (Test-Path "$Project\instantcharts_service.py") {
        & $Python "$Project\instantcharts_service.py" uninstall | Out-Null
        Write-Host "Service $Service removed" -ForegroundColor Yellow
    }
}

Start-Sleep -Seconds 1
if (Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue) {
    Write-Host "WARNING: port $Port is still listening" -ForegroundColor Red
    exit 1
}
Write-Host "Port $Port is free - service stopped" -ForegroundColor Green
exit 0
