# instantcharts_xpo - price history

Daily one-minute futures history stored next to the project.

## Layout

```
instantcharts_xpo\
├── 240000\ 2024
│   ├── 2401\ 20240101_ft_1m.xpo ... 20240131_ft_1m.xpo
│   └── ...
├── 250000\ 2025
└── 260000\ 2026
```

Path pattern: `<YY>0000\<YYMM>\<YYYYMMDD>_ft_1m.xpo`

- first level: year (240000 = 2024, 250000 = 2025, 260000 = 2026)
- second level: month (`2401` = January 2024)
- file: one trading day, suffix `_ft_1m` = futures, 1-minute bars

## Volume

| Year | Files | Size | Period |
|---|---:|---:|---|
| 2024 | 367 | 116.5 MB | 2024-01-01 .. 2024-12-31 |
| 2025 | 365 | 193.7 MB | 2025-01-01 .. 2025-12-31 |
| 2026 | 343 | 240.5 MB | 2026-01-01 .. 2026-12-09 |

Total: 1075 files, 550.8 MB, 36 month directories.
File size: 303 KB minimum, 525 KB average, 810 KB maximum.

## Format

Binary, proprietary container. Each file starts with a gzip-like signature
(`1f 8b 08 ...`) followed by the ASCII marker:

```
OmEgArEaSeArChExPoRtFoRmAt5.1
```

That is `Omega Research Search Export Format 5.1`. Despite the gzip signature,
the data is **not** a valid gzip stream: standard unpackers fail (`invalid
distance too far back`, and the gzip CRC field contains the text `OmEg`). Use a
tool that understands this format, or read it as raw binary.

Inside a file: a header with the symbol table (names such as `BTCUSDT`,
`AAVEUSDT`, `0GUSDT`, `2ZUSDT`), then per-symbol 1-minute bars. The 2026-12-09
file contains 177 symbols.

Inspect a file without special tools:

```powershell
$b = [System.IO.File]::ReadAllBytes('C:\www\instantcharts\instantcharts_xpo\260000\2612\20261209_ft_1m.xpo')
[System.Text.Encoding]::ASCII.GetString($b[10..40])
[System.Text.Encoding]::ASCII.GetString($b) -split "`0" | Select-String 'USDT' | Select-Object -First 5
```

## Relation to the service

The quote service does not read or write this directory: no reference to `xpo`
exists in the PHP or Python code. It is external data, kept for history and for
export into other software.

The service writes only the current quotes into MySQL `instantcharts.binance_ft`
and the InstantCharts Server stream on port 2189.

## Maintenance

- grows by roughly 0.25 GB per year;
- directory is inside the project root, which is closed to HTTP by Apache
  (`Require all denied`), so the history is not downloadable from the site;
- if it is copied or archived, keep the year/month structure: tools that read the
  format rely on the path and the `YYYYMMDD_ft_1m.xpo` file name.
