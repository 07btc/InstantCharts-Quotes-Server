# InstantCharts Quotes Server

> Bring market data from any source — **Binance**, Bybit, OKX and more — into
> **TradeStation** (GlobalServer) over the native DBC protocol, stored in MySQL.

![License](https://img.shields.io/badge/license-PolyForm--Noncommercial%201.0.0-blue)
![Platform](https://img.shields.io/badge/platform-Windows%2010%2B-lightgrey)
![PHP](https://img.shields.io/badge/PHP-8.5-777bb4)

InstantCharts Quotes Server is a bridge: it takes quotes from any source — an
exchange, a scraper, a database — and re-publishes them as DBC packets on port
`2189`, the wire format TradeStation's GlobalServer natively understands.
**Binance** is the flagship example and works out of the box; other exchanges
plug in through `_<exchange>.php`. It runs as a Windows service and installs
with a single script.

---

## Features

- **Binance out of the box** — live USD-M futures quotes for 90+ symbols: last,
  24h OHLC, best bid/ask, volume and trade count.
- **Any data source** — wire in Bybit, OKX, Coinbase, Kraken, KuCoin and more
  through pluggable `_<exchange>.php` endpoints.
- **DBC wire protocol** — speaks the legacy CDAB/DBC format so GlobalServer
  connects to it like a native vendor feed (no plugins, no converters).
- **Persistent storage** — all quotes land in a MySQL table for audit,
  monitoring and export.
- **Runs as a Windows service** — automatic start, crash-restart, clean
  shutdown; installed by `instantcharts_setup.bat`.
- **Self-monitoring** — CLI `status` command plus an optional Telegram
  watchdog (`QUOTES STOPPED` / `QUOTES RESTORED` / `QUOTES OK`).
- **Single-file installer** — downloads and unpacks MySQL, Apache, PHP and
  Python, then registers and starts everything.

## How it works

```
Any data source (Binance, exchange, feed, database)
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

Quotes flow from the configured source into a PHP service process, which writes
the current quote for each symbol into MySQL and simultaneously publishes CDAB
packets to a DBC stream on port `2189`. TradeStation's GlobalServer connects to
that port over the LAN and treats the feed as a normal vendor data source.

## Quick start

1. Clone this repository onto a Windows 10+ machine.
2. Run `instantcharts_setup.bat` as Administrator and pick **install**.
3. Point GlobalServer's DBC subserver at `YOUR_LAN_IP:2189`.

Full instructions: **[Install](instantcharts_install.md)** ·
**[Requirements](instantcharts_requirements.md)** ·
**[Running](instantcharts_run.md)**

> ⚠️ **Before you expose the server to a network, change the default MySQL
> password.** The shipped templates use the placeholder `CHANGE_ME`. See
> [SECURITY.md](SECURITY.md).

## Documentation

| Document | Contents |
|---|---|
| [instantcharts_README.md](instantcharts_README.md) | Architecture, data flow, wire format, configuration, diagnostics |
| [instantcharts_install.md](instantcharts_install.md) | Full installation, config templates, manual steps, removal |
| [instantcharts_requirements.md](instantcharts_requirements.md) | Components, versions, network ports, firewall rules |
| [instantcharts_run.md](instantcharts_run.md) | Start / stop / restart, status, logs, troubleshooting |
| [instantcharts_xpo.md](instantcharts_xpo.md) | The `instantcharts_xpo` price-history archive format |
| [RESTORE.md](RESTORE.md) | Re-register the three Windows services after a machine move |

## Repository layout

- `instantcharts_quotes.php` — service entry point (CLI options and run modes)
- `instantcharts_quotes_watch.php` — freshness watchdog with Telegram alerts
- `instantcharts_service.py` — Windows service wrapper
- `instantcharts_config.php` — settings (credentials live here)
- `instantcharts_messages.php` — alert text templates
- `instantcharts_4e37afd9.php` — bootstrap, loads config and the code bundle
- `instantcharts_<hash>.php` — the compiled code bundle
- `_<exchange>.php` — exchange/source endpoint definitions (Binance ships implemented; others are stubs)
- `install_modules\` — Apache / PHP / MySQL / nginx configuration templates
- `instantcharts_217e6e85\` — binary DBC templates
- `instantcharts.sql` — database dump

The `instantcharts_xpo\` price-history archive and the `instantcharts_12c297ea\`
runtime state are intentionally **not** part of the source tree (see
[.gitignore](.gitignore)).

## License

Licensed under the **PolyForm Noncommercial License 1.0.0**. You may use,
modify and distribute this software for **non-commercial purposes** at no cost.

**Commercial use requires a separate paid license.** For a commercial license,
or for paid support, installation and customization, contact
`support@03btc.com`.

See [LICENSE](LICENSE) for the full terms.

## Support

- **Free:** bug reports and questions via GitHub Issues.
- **Paid:** installation, integration, customization and priority support —
  see [SUPPORT.md](SUPPORT.md).

## Security

Found a vulnerability? Please report it privately — see
[SECURITY.md](SECURITY.md).
