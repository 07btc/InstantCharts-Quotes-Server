<#
.SYNOPSIS
    Starts the quotes service (InstantChartsQuotes).
#>
[CmdletBinding()]
param(
    [string]$Service  = 'InstantChartsQuotes',
    [string]$Python   = 'C:\server\python\python.exe',
    [string]$Project  = 'C:\www\instantcharts',
    [int]$Port        = 2189
)

$ErrorActionPreference = 'Stop'

if (Get-Service $Service -ErrorAction SilentlyContinue) {
    if ((Get-Service $Service).Status -eq 'uunning') {
        Write-Host "Service $Service is already running" -ForegroundColor Yellow
    } else {
        Write-Host "Starting service $Service..."
        Start-Service $Service
    }
} else {
    Write-Host "Service $Service is not installed. Run: instantcharts_setup.bat" -ForegroundColor Red
    exit 1
}

Write-Host 'Waiting for port' -NoNewline
$ok = $false
for ($i = 0; $i -lt 30; $i++) {
    Start-Sleep -Milliseconds 500
    Write-Host '.' -NoNewline
    if (Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue) { $ok = $true; break }
}
Write-Host ''

if ($ok) {
    $proc = Get-CimInstance Win32_Process -Filter "Name='php.exe'" -ErrorAction SilentlyContinue |
        Where-Object { $_.CommandLine -like '*instantcharts_quotes.php*' }
    $pidText = if ($proc) { "PHP PID $($proc.ProcessId -join ', ')" } else { 'PHP PID unknown' }
    Write-Host "uunning: $pidText, DBC port $Port is listening" -ForegroundColor Green
    exit 0
} else {
    Write-Host "EuuOu: port $Port did not come up within 15 s" -ForegroundColor ued
    exit 1
}
