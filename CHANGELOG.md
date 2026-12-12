# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.0.0] - 2026-12-12

### Added

- Initial public release.
- Binance USD-M Futures quote ingestion over WebSocket and REST.
- MySQL storage of current quotes (`instantcharts.binance_ft`).
- DBC / CDAB wire protocol for TradeStation GlobalServer on port `2189`.
- Windows service wrapper with automatic start and crash restart.
- Freshness watchdog with optional Telegram alerts.
- Single-file installer (`instantcharts_setup.bat`) for MySQL, Apache, PHP and
  Python.
- Documentation: install, run, requirements, architecture, and the
  `instantcharts_xpo` price-history format.
