# Running

Short guide: how to start, stop and check the service.
Installation: `instantcharts_install.md`.

## Start

```
instantcharts_start.bat
```

or:

```powershell
Start-Service InstantChartsQuotes
```

Expected: service `Running`, port `2189` listening within a few seconds.

## Stop

```
instantcharts_stop.bat
```

```powershell
Stop-Service InstantChartsQuotes
```

## Restart

```powershell
Restart-Service InstantChartsQuotes -Force
```

## State

```powershell
Get-Service InstantChartsQuotes
netstat -ano | findstr :2189
php C:\www\instantcharts\instantcharts_quotes.php status
```

`status` fields: `status`, `running`, `symbols`, `last_quote`, `age_sec`,
`max_age`, `clients`, `client_ips`, `message`.

## Snapshot of current quotes

```powershell
php C:\www\instantcharts\instantcharts_quotes.php action=snapshot format=json symbols=BTCUSDT,ETHUSDT
```

Formats: `json`, `csv`, `html`.

## Logs

```powershell
Get-Content C:\www\instantcharts\instantcharts_12c297ea\07btc_com_service.log -Tail 30
Get-Content C:\www\instantcharts\instantcharts_12c297ea\07btc_com_quotes.log -Tail 30
```

## Run without the service (debug)

```powershell
php C:\www\instantcharts\instantcharts_quotes.php duration=30 debug=1
python C:\www\instantcharts\instantcharts_service.py console
```

Stop this mode with `Ctrl+C`.

## Autostart

The service starts automatically with Windows (`StartMode: Auto`).
Disable if needed:

```powershell
Set-Service InstantChartsQuotes -StartupType Manual
```

## If it does not start

1. `Get-Service InstantChartsQuotes` - is it `Running`?
2. Log `07btc_com_service.log` - PHP exit codes and restart attempts.
3. `php ... status` - database reachable? `message` explains lock or DB errors.
4. `netstat -ano | findstr :2189` - port busy by an old process?
5. Run in console mode to see the error directly.
