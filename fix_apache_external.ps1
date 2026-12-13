<#
.SYNOPSIS
    Наводит порядок для доступа к сайту 03btc.com извне (Apache, порт 80):
      1) удаляет loopback-записи 03btc.com / www.03btc.com из hosts;
      2) открывает входящий порт 80 в брандмауэре Windows;
      3) перезапускает службу Apache2.4.
    Требуются права администратора.

.ВАЖНО
    Apache отдаёт сайт по HTTP; TLS здесь не терминируется, поэтому порт 443
    не открывается. Скрипт НЕ делает две вещи, которые невозможно сделать
    с этой машины:
      * DNS у регистратора (A-запись 03btc.com всё ещё 127.0.0.1);
      * проброс портов на роутере (80 -> 10.10.50.197).

.EXAMPLE
    Запустить PowerShell от имени администратора и выполнить:
      Set-ExecutionPolicy -Scope Process Bypass
      .\fix_apache_external.ps1
#>
[CmdletBinding()]
param([switch]$NoConfirm)

$ErrorActionPreference = 'Stop'

$isAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $isAdmin) { Write-Host 'ОШИБКА: запустите от имени администратора.' -ForegroundColor Red; exit 1 }

if (-not $NoConfirm) {
    Write-Host 'Будет выполнено: очистка hosts от 03btc.com, добавление правила брандмауэра для 80, перезапуск Apache2.4.' -ForegroundColor Yellow
    $a = Read-Host 'Продолжить? [y/N]'
    if ($a -notmatch '^(y|yes)$') { Write-Host 'Отменено.'; exit 0 }
}

$hosts = "$env:SystemRoot\System32\drivers\etc\hosts"

# ---------- 1) hosts: бэкап + удаление loopback-записей ----------
$bak = "$hosts.bak_$(Get-Date -Format yyyyMMdd_HHmmss)"
Copy-Item $hosts $bak -Force
Write-Host "hosts: бэкап -> $bak" -ForegroundColor DarkGray

$lines = Get-Content $hosts
$filtered = $lines | Where-Object { $_ -notmatch '^\s*127\.0\.0\.1\s+(www\.)?03btc\.com\s*$' }
if ($filtered.Count -ne $lines.Count) {
    Set-Content -Path $hosts -Value $filtered -Encoding ASCII
    Write-Host 'hosts: loopback-записи 03btc.com удалены.' -ForegroundColor Green
} else {
    Write-Host 'hosts: loopback-записей 03btc.com не найдено, пропущено.' -ForegroundColor DarkGray
}

# ---------- 2) брандмауэр: входящий 80 ----------
$name = 'Apache-HTTP-80-in'
if (Get-NetFirewallRule -DisplayName $name -ErrorAction SilentlyContinue) {
    Write-Host "брандмауэр: правило '$name' уже есть." -ForegroundColor DarkGray
} else {
    New-NetFirewallRule -DisplayName $name -Direction Inbound -Action Allow -Protocol TCP -LocalPort 80 -Profile Any | Out-Null
    Write-Host "брандмауэр: добавлено правило '$name' (TCP/80)." -ForegroundColor Green
}

# ---------- 3) перезапуск Apache ----------
Write-Host 'Apache2.4: перезапуск...' -NoNewline
Restart-Service Apache2.4 -Force
(Get-Service Apache2.4).WaitForStatus('Running', [TimeSpan]::FromSeconds(30))
Write-Host ' работает' -ForegroundColor Green

# ---------- 4) отчёт ----------
Write-Host ''
Write-Host 'Слушающие порты:' -ForegroundColor Cyan
Get-NetTCPConnection -State Listen -LocalPort 80 -ErrorAction SilentlyContinue |
    Select-Object LocalAddress,LocalPort,OwningProcess | Format-Table -AutoSize

Write-Host 'Осталось сделать вручную (этот скрипт не делает):' -ForegroundColor Yellow
Write-Host '  1. Регистратор/DNS: A-записи 03btc.com и www.03btc.com сменить с 127.0.0.1 на 188.191.146.23'
Write-Host '  2. Роутер: пробросить TCP 80 на 10.10.50.197'
