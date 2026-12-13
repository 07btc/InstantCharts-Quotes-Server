# AmiBroker ← MySQL (InstantCharts) — Technical Documentation

Complete description of the integration built on this machine: Binance USD-M futures
1-minute bars stored in MySQL and consumed by AmiBroker through the ODBC data plug-in.

![BTCUSDT 1-minute chart in AmiBroker](instantcharts-amibroker.png)

---

## 1. Goal

AmiBroker must display the same market data that the InstantCharts quote server already
publishes for TradeStation, and it must read it **from our own MySQL database** — not
from a third-party feed. The original request was to connect AmiBroker to "ICQuote
server over the eSignal protocol"; that route was investigated and rejected (see §3).

The implemented solution is:

```
Binance REST (fapi/v1/klines, 1m)
        |
        v
ab_mysql_bars.php  ──►  MySQL  instantcharts.binance_ft_1m
        |                        |
        |                        └──► view  ab_bars  (SYMBOL, DATE, OPEN, HIGH, LOW, CLOSE, VOLUME, OPENINT)
        |                                     |
        |                                     v
        |                          ODBC DSN "abinstantcharts" (32-bit, MySQL Connector/ODBC 8.0.42)
        |                                     |
        v                                     v
   rows updated every minute            AmiBroker 6.93 (32-bit), ODBC data plug-in
```

---

## 2. Environment discovered

| Item | Value |
|---|---|
| AmiBroker | 6.93.0, **DEMO** (trial), 32-bit, `C:\Program Files (x86)\AmiBroker` |
| AmiBroker log | `broker.log`, `esignal.log` in the install directory |
| Data plug-ins present | `eSignal.dll`, `ODBC.dll`, `ODBCA.dll`, `DDE.dll`, `IB.dll`, `IQFeed.dll`, … |
| MySQL | 8.4.11, `127.0.0.1:3306`, database `instantcharts` (`root` / `gthdsq`) |
| PHP | 8.5.13 CLI, `C:\server\php\php.exe`, `mysqli` + `pdo_mysql` enabled |
| InstantCharts | Windows service `InstantChartsQuotes` ("InstantCharts Quote Server"), Python wrapper + PHP child, DBC listener on `0.0.0.0:2189` |
| TradeStation | Omega Research ProSuite 2000i, GlobalServer DBC sub-server points to `10.10.50.197:2189` |
| Existing tables | `binance_ft` (93 rows, live snapshot), `binance_spot`, `site_visits` |

---

## 3. Why the eSignal plug-in route was rejected

`AmiBroker\Plugins\eSignal.dll` is not a generic eSignal-compatible client; it is a thin
wrapper around **`dbcapi.dll`** (eSignal API build 12/09/2009) inside the AmiBroker folder.

Evidence collected from the binary and logs:

- imports `dbcapi.dll` and reports `This plug-in requires DBCAPI.DLL build %d or greater`;
- handshake headers in `dbcapi.dll`: `DBCQSHdr0300`, `DBCQSHdr0200`;
- server roles inside the library: `TickServer`, `HistoryServer`, `NewsServer`, `DepthServer`;
- error string `Error: Requesting Server IP to a non-CM server` — the plug-in expects an
  eSignal **Connection Manager**, not a plain DBC quote server;
- `DbcOpenConnection(pHostName, pUserName, pPassword, iConnectionType, dwFlags)` has
  **no port argument** — the port comes from the eSignal connection-manager handshake;
- `esignal.log` contains only `DbcCleanup called` / `DbcOpenConnection Called`, never a
  successful session.

The local server, in contrast, speaks the **legacy DBC/Winros 4.1** dialect used by
TradeStation: 172-byte handshake `DBCQSHdr0140`, vendor string
`Winros: 4.1 (Build 79) 09/16/98`, `CD AB` packets, price scale 1/10000.

A direct probe of `dbcapi.dll` (32-bit P/Invoke, `DbcInitialize` + `DbcOpenConnection` against
`10.10.50.197`) produced no session — consistent with the protocol/version mismatch.

Conclusion: pointing the eSignal plug-in at InstantCharts cannot work without implementing
an eSignal Connection-Manager endpoint (reverse engineering, high risk) — so AmiBroker is fed
from MySQL through ODBC instead. DDE was explicitly declined by the customer.

---

## 4. What was installed (and why)

### 4.1 MySQL Connector/ODBC 8.0.42 (32-bit)

AmiBroker is a 32-bit process, so only a 32-bit ODBC driver is usable by it. Download source:
`https://cdn.mysql.com//Downloads/Connector-ODBC/8.0/mysql-connector-odbc-8.0.42-win32.msi`
(10 539 008 bytes).

First install attempt failed with MSI exit code **1603**. The verbose log
(`/l*v`) showed the real cause:

```
This application requires Visual Studio 2019 x86 Redistributable.
Action ended ... LaunchConditions. Return value 3.
```

The machine had only the **x64** VC++ 2022 runtime. Fix:

1. install `vc_redist.x86.exe` (`https://aka.ms/vs/17/release/vc_redist.x86.exe`,
   silent `/install /quiet /norestart`, exit 0, version v14.44.35211.00);
2. re-run the MSI silently — exit 0.

Resulting registry entries (32-bit view):

```
HKLM\SOFTWARE\WOW6432Node\ODBC\ODBCINST.INI\ODBC Drivers
    MySQL ODBC 8.0 ANSI Driver      = Installed
    MySQL ODBC 8.0 Unicode Driver   = Installed
```

### 4.2 System DSN `abinstantcharts`

Created in the 32-bit registry branch (`HKLM\SOFTWARE\WOW6432Node\ODBC\ODBC.INI`), so the
32-bit ODBC administrator (`C:\Windows\SysWOW64\odbcad32.exe`) and AmiBroker both see it:

```
[abinstantcharts]
Driver      = C:\Program Files (x86)\MySQL\Connector ODBC 8.0\myodbc8w.dll
Server      = 127.0.0.1
Port        = 3306
User        = root
Password    = gthdsq
Database    = instantcharts
SSLMode     = DISABLED
Charset     = utf8mb4
```

The same values are reproducible from `dsn.reg` in this folder.

Verification (32-bit PowerShell, `System.Data.Odbc`):

```
connected: Open
BTCUSDT bars=2881  12/11/2026 9:16:00 PM .. 12/13/2026 9:16:00 PM
BTCUSDT 12/13/2026 9:16:00 PM O=47941.3 H=47941.3 L=47930.7 C=47930.7 V=5.827
```

---

## 5. Database schema

### 5.1 Table `instantcharts.binance_ft_1m`

```sql
CREATE TABLE binance_ft_1m (
    symbol VARCHAR(16) NOT NULL,
    ts     DATETIME NOT NULL,          -- UTC, minute open time
    open   DECIMAL(18,8) NOT NULL,
    high   DECIMAL(18,8) NOT NULL,
    low    DECIMAL(18,8) NOT NULL,
    close  DECIMAL(18,8) NOT NULL,
    volume DECIMAL(28,8) NOT NULL DEFAULT 0,
    trades INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (symbol, ts),
    KEY idx_ts (ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

`PRIMARY KEY (symbol, ts)` makes the loader idempotent: every insert is an upsert.

### 5.2 View `instantcharts.ab_bars`

```sql
CREATE OR REPLACE VIEW ab_bars AS
SELECT symbol AS SYMBOL, ts AS DATE, open AS OPEN, high AS HIGH,
       low AS LOW, close AS CLOSE, volume AS VOLUME, 0 AS OPENINT
FROM binance_ft_1m;
```

**Column aliases must stay uppercase.** AmiBroker's ODBC plug-in looks the fields up
case-sensitively; with `Date` instead of `DATE` it fails with
`Field 'DATE' is not found in the recordset`.

### 5.3 Why a separate table

`binance_ft` holds exactly one row per symbol — the *current* quote (last, 24h OHLC, best
bid/ask, totals). It has no history, so it cannot produce a chart. `binance_ft_1m` holds
minute bars; `ab_bars` exposes them in AmiBroker's shape.

---

## 6. Loader: `ab_mysql_bars.php`

Pure PHP 8 CLI, no Composer dependencies, uses `mysqli` and `file_get_contents` over TLS
(Binance certificates are not verified because of a local TLS interception; REST access works
from PHP while `curl`/WinHTTP fail on this host).

### 6.1 Commands

```powershell
php ab_mysql_bars.php init
php ab_mysql_bars.php backfill --days=30
php ab_mysql_bars.php backfill --days=7 --symbols=BTCUSDT,ETHUSDT
php ab_mysql_bars.php update
php ab_mysql_bars.php status
```

| Command | Behaviour |
|---|---|
| `init` | creates `binance_ft_1m` and view `ab_bars` (`IF NOT EXISTS` / `CREATE OR REPLACE`) |
| `backfill` | walks back `--days` (default 30) for every symbol from `binance_ft`, paging 1500 klines per request; also fixes gaps |
| `update` | fetches the last ~10 minutes for every symbol (or `--symbols=`); run once a minute |
| `status` | prints total bars, symbol count, first/last timestamp, top-5 symbols by bar count |

### 6.2 Implementation notes

- Endpoint: `https://fapi.binance.com/fapi/v1/klines?symbol=…&interval=1m&startTime=…&limit=1500`.
- Timestamps are converted to UTC (`gmdate`) and written to `DATETIME`.
- Pagination advances by `last_open_time + 60 s` and stops when the newest *closed* candle is
  reached; a short page is **not** treated as end-of-data (that early-exit was a bug, fixed).
- Throttling: 80–120 ms between requests; on HTTP error the symbol is retried after 1.5 s.
- 30 days ≈ 43 200 bars per symbol × 93 symbols ≈ 4 million rows; upsert keeps it safe to
  re-run at any time.

---

## 7. AmiBroker configuration

`File → Database Settings`

1. **Data source:** `ODBC` (`ODBC.dll` plug-in).
2. **Configure** — two supported modes.

### Mode A — custom SQL query (currently in use)

- Database / DSN: `abinstantcharts`
- User: `root`, Password: `gthdsq`
- SQL:

```sql
SELECT SYMBOL, DATE, OPEN, HIGH, LOW, CLOSE, VOLUME, OPENINT
FROM ab_bars WHERE SYMBOL='{SYMBOL}' ORDER BY DATE DESC
```

- Symbol list:

```sql
SELECT DISTINCT SYMBOL FROM ab_bars ORDER BY SYMBOL
```

**`ORDER BY DATE DESC` is mandatory here.** The plug-in validates the date order and, in this
mode, expects newest-first rows; with `ASC` it aborts with
`Date order invalid. Records should be sorted in DESCENDING date order.`

### Mode B — table + fields (no SQL)

- Table: `ab_bars`
- Fields: `SYMBOL`, `DATE`, `OPEN`, `HIGH`, `LOW`, `CLOSE`, `VOLUME`, `OPENINT`

Here the plug-in builds its own `ORDER BY DATE ASC`; the opposite error
(`Data should be sorted in ASCENDING date/time order…`) means the wrong mode is selected.

### Symbols

The database keeps its own symbol list; the ODBC plug-in cannot create symbols. Bulk import:

`File → Import ASCII…` → `symbols.txt` (93 tickers, header
`$FORMAT Ticker`, `$NOQUOTES 1`, `$AUTOADD 1`).

`$NOQUOTES 1` creates the symbols without writing any bars, `$AUTOADD 1` adds unknown tickers
automatically. A single symbol can also be typed directly into the symbol box (AmiBroker
offers "Type or Select existing or new symbol").

### Refresh

Toolbar **Refresh** → **"Refresh everything (including symbol tree and ticker bar)"**.
Plain "Refresh charts only" does not reload the symbol list.

Intraday: `Database Settings → Intraday settings` → base interval **1 minute**.

---

## 8. Error catalogue (all seen on this machine)

| AmiBroker message | Cause | Fix |
|---|---|---|
| `Field 'DATE' is not found in the recordset` (SQL: `… WHERE Symbol='AA'…`) | view returned `Date`, plug-in compares case-sensitively | uppercase aliases in the view; `SYMBOL`, `DATE`, … |
| `Date order invalid. Records should be sorted in DESCENDING date order.` | SQL mode with `ORDER BY DATE ASC` | `ORDER BY DATE DESC` |
| `Data should be sorted in ASCENDING date/time order…` | table mode, but a custom SQL was supplied | clear SQL, use Table + fields |
| `[ODBC Driver Manager] Data source name not found` | DSN created in the 64-bit panel | recreate via `C:\Windows\SysWOW64\odbcad32.exe` |
| MSI exit code `1603` during driver install | missing **x86** VC++ 2019 runtime | install `vc_redist.x86.exe` first |
| Empty chart for an existing symbol | no bars for that ticker yet | `backfill --days=30 --symbols=<TICKER>` |
| Plug-in queries `AA`, `AAPL`, … | default database symbols, our tickers absent | import `symbols.txt` |

---

## 9. Keeping data fresh

Bars must be appended continuously; otherwise AmiBroker shows data frozen at the last
backfill. One Task Scheduler job per minute:

```powershell
schtasks /Create /TN "AB-MySQL-1m" /SC MINUTE /MO 1 /RU SYSTEM ^
  /TR "\"C:\server\php\php.exe\" \"C:\ic\instantcharts_programs\amibroker\ab_mysql_bars.php\" update"
```

Notes:

- `/RU SYSTEM` requires an elevated shell; for a non-elevated account use `/RU %USERNAME% /RP *`
  (password prompt) and keep the machine logged on, or run the task with "Run whether user is
  logged on or not".
- 93 requests per minute is well inside Binance weight limits (klines weight 1–2, budget 2400/min).
- AmiBroker itself does not poll: the user (or an AmiBroker schedule / AFL
  `RequestTimedRefresh`) triggers `Refresh`.

---

## 10. Diagnostics

```powershell
# 1. data state
php C:\ic\instantcharts_programs\amibroker\ab_mysql_bars.php status

# 2. DSN reachable from a 32-bit process
C:\Windows\SysWOW64\WindowsPowerShell\v1.0\powershell.exe -NoProfile -Command ^
  "$c=New-Object System.Data.Odbc.OdbcConnection('DSN=abinstantcharts;UID=root;PWD=gthdsq');$c.Open();'OK';$c.Close()"

# 3. is AmiBroker actually querying the view?
php C:\ic\instantcharts_programs\amibroker\watch.php

# 4. raw SQL check
C:\server\mysql\bin\mysql.exe -u root -pgthdsq -e ^
  "SELECT COUNT(*),MIN(DATE),MAX(DATE) FROM instantcharts.ab_bars;"
```

`watch.php` polls `information_schema.processlist` for statements containing `ab_bars`
(15–30 minute window) and prints timestamp, connection id, host, database and SQL text.
Each query from AmiBroker appears there, including the exact sort direction — that is how the
`ASC`/`DESC` and field-case issues were diagnosed.

---

## 11. Current state (snapshot at hand-over)

| Metric | Value |
|---|---|
| Bars in `binance_ft_1m` | ~381 000 and growing (backfill running) |
| Symbols with data | 11 of 93 (backfill order is alphabetical) |
| Range | 2026-11-13 21:21 UTC … 2026-12-13 22:11 UTC |
| Table + indexes size | ~43 MB |
| Symbols in `symbols.txt` | 93 |
| Full 30-day backfill | ≈ 4 million bars, ≈ 0.5–1 h at the current throttle |

---

## 12. Files

| Path | Purpose |
|---|---|
| `C:\ic\instantcharts_programs\amibroker\ab_mysql_bars.php` | loader / scheduler entry point |
| `C:\ic\instantcharts_programs\amibroker\symbols.txt` | 93 tickers for ASCII symbol import |
| `C:\ic\instantcharts_programs\amibroker\watch.php` | live SQL monitor for ODBC debugging |
| `C:\ic\instantcharts_programs\amibroker\dsn.reg` | DSN definition (reinstall / another machine) |
| `C:\ic\instantcharts_programs\amibroker\README.md` | this document |

---

## 13. Limitations and operational notes

1. **ODBC is pull, not push.** No ticks, no streaming: the chart updates on `Refresh`.
   If real-time streaming becomes a requirement, the options are a DDE bridge (declined by the
   customer), an AmiBroker ADK plug-in in C++, or implementing the eSignal CM protocol.
2. **Time zone.** Bars are stored in UTC. AmiBroker's intraday settings and the local chart
   time zone must match the intended display (Europe/Simferopol, UTC+3, on this host).
3. **Symbol naming.** AmiBroker tickers must equal MySQL `SYMBOL` values exactly
   (`BTCUSDT`, not `BTC/USDT` or `BTCUSDT.P`).
4. **Licence.** AmiBroker is installed as `6.93.0 DEMO`; the trial works for 30 days from
   installation, after that the real-time data plug-ins require a Professional/Ultimate licence.
5. **View case.** Do not "beautify" the aliases — `DATE`, `SYMBOL` etc. must stay uppercase,
   otherwise the plug-in stops finding fields.
6. **One writer.** `binance_ft_1m` is written only by `ab_mysql_bars.php`; do not run two
   backfills concurrently against different symbol subsets of the same minute range unless you
   accept extra upserts (harmless but slower).
7. **`binance_ft` untouched.** The InstantCharts service keeps writing the live snapshot; the
   AmiBroker bridge does not modify it.

---

## 14. Next steps

1. Finish the 30-day backfill (running in background) or top up individual symbols on demand.
2. Import `symbols.txt` in AmiBroker and run `Refresh everything`.
3. Register the per-minute `update` task.
4. Optionally extend the loader: other intervals (5m/15m/1h) by aggregating `binance_ft_1m`,
   or a `--days=` larger history for daily bars.
