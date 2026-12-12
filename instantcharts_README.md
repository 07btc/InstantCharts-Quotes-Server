# InstantCharts quotes server

Binance USD-M Futures quotes for TradeStation: delivered through InstantCharts
Server DBC, stored in MySQL.

- project: `C:\www\instantcharts` (also the Apache DocumentRoot)
- entry point: `instantcharts_quotes.php`
- Windows service: `InstantChartsQuotes`, display name `InstantCharts Quote Server`
- DBC port: `2189`
- database and table: `instantcharts.binance_ft`
- site: only `index.php` is served, everything else is denied over HTTP

The service is the only writer of futures quotes. Do not start a second copy:
a MySQL named lock `quotes_ws:instantcharts:binance_ft` prevents duplicate writers.

## Data flow

```
Binance WebSocket / REST
        |
        v
PHP service (instantcharts_quotes.php)
        |
        +--> MySQL instantcharts.binance_ft
        +--> InstantCharts Server DBC :2189
                 |
                 v
        TradeStation (GlobalServer)
```

## Quote table

`instantcharts.binance_ft`, one row per symbol:

| Column | Meaning |
|---|---|
| `symbol` | Binance futures symbol, e.g. `BTCUSDT` |
| `last` | last price |
| `o`, `h`, `l` | open, high, low of the 24h window |
| `n` | trade count |
| `v` | volume 24h |
| `b`, `a` | best bid, best ask |
| `bids`, `asks` | book totals |
| `total` | quote volume |
| `date` | last update, UTC |
| `frozen` | 1 when the symbol is not updated |

Timestamps are written in UTC. Any age calculation must compare against
`UTC_TIMESTAMP()`, not `NOW()`: the MySQL server runs in local time and the
difference is the time zone offset.

## Wire format

Quotes are published as CDAB packets:

- header `CD AB`, then lengths at offset 8 and 24, symbol length at offset 36
- DBC handshake reply: 172 bytes, `DBCQSHdr0140` at 0, `172` at 16,
  vendor string `Winros: 4.1 (Build 79) 09/16/98` at 20, `4` at 52, `2` at 56
- quote flags `0x80201FFE` (last), `0x40001FFE` (bid), `0x20021FFE` (ask)
- status packet from `instantcharts_217e6e85\message_status.bin`, name is set by
  `QUOTES_STATUS_NAME` in the configuration and may be any length
- price scale is 1/10000

## Price scale

TradeStation expects integers with a 1/10000 scale, so `BTCUSDT 47118.80` is sent
as `471188000`. `tick_size` is the instrument price step, not a DBC multiplier.
If a symbol shows a wrong price, check the scale first.

## Configuration

`instantcharts_config.php`:

| Constant | Meaning |
|---|---|
| `MYSQL_IP`, `MYSQL_USER`, `MYSQL_PASS` | database access |
| `QUOTES_DB`, `QUOTES_TABLE` | database and table |
| `QUOTES_EXCHANGE` | exchange, `binance` by default |
| `QUOTES_STATUS_NAME` | name inside the DBC status packet |
| `TELEGRAM_API_KEY`, `TELEGRAM_ID_ADMIN`, `TELEGRAM_ID_GROUP` | watchdog target |
| `TELEGRAM_REPORT_INTERVAL` | heartbeat period in seconds, `0` disables |

Exchange settings load from `_<exchange>.php` files in the project root. Only
`_binance.php` has `implemented => true`, the rest are stubs.

## Windows service

- name `InstantChartsQuotes`, display name `InstantCharts Quote Server`
- runs as LocalSystem, automatic start
- parent process: `python.exe instantcharts_service.py run`
- child process: `php.exe instantcharts_quotes.php duration=0`
- restarts PHP after a crash, stops it on service stop
- logs: `instantcharts_12c297ea\07btc_com_service.log`, `07btc_com_quotes.log`

Manage:

```powershell
Get-Service InstantChartsQuotes
Restart-Service InstantChartsQuotes
```

## TradeStation setup

GlobalServer connects to the DBC port of this machine. Two rules:

1. use the LAN address of this machine (`YOUR_LAN_IP`), never `127.0.0.1`:
   with a loopback address GlobalServer takes its local branch and drops the
   connection;
2. the vendor package `Signal For Windows` (`C:\Program Files (x86)\DBC`) must
   stay installed, it registers the DBC vendor in GlobalServer.

Keys are written automatically by the service on every start:

```
HKCU\Software\Omega Research\Server\DBC SubServer.Signal
HKCU\Software\Omega Research\Server\DBC Online SubServer.DBC Online
    HOST_ADDRESS    = <LAN IPv4>
    CONNECTION_TYPE = REMOTE
    PORT            = 2189
HKCU\Software\Omega Research\Server\Server_Installed
    ServerList = DBC SubServer,ORMD SubServer
HKCU\Software\Omega Research\Server\Main
    WorkOffline = No
```

If GlobalServer complains about the registry, grant write access:

```
HKLM\SOFTWARE\WOW6432Node\Omega Research   -> Users: FullControl
C:\Program Files (x86)\Omega Research      -> Users: Modify
```

`C:\Program Files (x86)\Omega Research\Server\DBC\NDS` must exist, otherwise the
DBC subserver does not start and the mode never becomes real-time.

## Monitoring

Only `index.php` is public. `quotes.php`, `workers.php` and `api.php` are in the
project and blocked by `httpd.conf` (403). To enable them, remove their names
from the deny rule and reload Apache.

Local checks:

```powershell
php C:\www\instantcharts\instantcharts_quotes.php status
Get-NetTCPConnection -State Listen -LocalPort 2189
Get-Content C:\www\instantcharts\instantcharts_12c297ea\07btc_com_clients.json
```

`status` prints `status`, `running`, `symbols`, `last_quote`, `age_sec`,
`max_age`, `clients`, `client_ips`, `message`.

Healthy output:

```
status: OK
running: yes
symbols: 93
age_sec: 7
clients: 1
```

Rules:

- `age_sec` above 15 means the writer is not updating the table;
- `clients: 0` means no DBC client is connected;
- `running: no` means the process is not alive, check the service log.

## Telegram alerts

`instantcharts_quotes_watch.php` checks freshness and sends messages:

```
php instantcharts_quotes_watch.php --dry-run
php instantcharts_quotes_watch.php --test
```

| Message | When |
|---|---|
| `QUOTES STOPPED` | quotes older than `--age` (30 s), no DB, empty table |
| `QUOTES RESTORED` | first successful check after an alert |
| `QUOTES OK` | heartbeat every `TELEGRAM_REPORT_INTERVAL` seconds |

Text templates live in `instantcharts_messages.php`.

## Code bundle

All functions are compiled into a single file `instantcharts_<hash>.php`:

- source files are archived in `C:\server\private\bundle_src\<timestamp>\`
- builder: `C:\server\bin\build_bundle.php`
- function names are replaced with `q` + 7 hash characters
- comments and whitespace are stripped

Rebuild:

```powershell
php C:\server\bin\build_bundle.php C:\www\instantcharts C:\server\private\bundle_src\<timestamp>
```

The name is the first 8 characters of sha1 of the bundle content, so a rebuild
produces the same file name while the code is unchanged.

## Project layout

- `index.php` - public page, the only file served over HTTP
- `quotes.php`, `workers.php`, `api.php` - additional pages, blocked over HTTP
- `instantcharts_quotes.php` - service entry point, CLI options and run modes
- `instantcharts_quotes_watch.php` - freshness watchdog with Telegram alerts
- `instantcharts_service.py` - Windows service wrapper
- `instantcharts_config.php` - settings
- `instantcharts_messages.php` - alert text templates
- `instantcharts_4e37afd9.php` - bootstrap, loads config and bundle
- `instantcharts_<hash>.php` - code bundle
- `_<exchange>.php` - exchange endpoint definitions
- `install_modules\` - httpd.conf, php.ini, my.ini, nginx configs, site pages
- `instantcharts_217e6e85\` - binary DBC templates
- `instantcharts_12c297ea\` - logs and client state
- `instantcharts_xpo\` - price history
- `instantcharts.sql` - database dump

## Diagnostics

| Symptom | Check |
|---|---|
| no quotes in the table | `php ... status`, service log, `online` state of Binance |
| `status: no active quotes` | writer not running or the table was emptied |
| `clients: 0` | GlobalServer not running or points to the wrong address |
| GlobalServer "install vendor software" | `Signal For Windows` is missing |
| GlobalServer "cannot update system registry" | registry and folder permissions |
| mode stays delayed | `...\Server\DBC\NDS` directory missing |
| site returns 403 | this is intended, only `index.php` is public |
| site returns 500 | `C:\server\logs\apache-error.log` |
