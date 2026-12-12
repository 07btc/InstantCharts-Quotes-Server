# Contributing

Thank you for your interest in contributing to InstantCharts Quotes Server.

## What can be contributed

This project is released under a source-available license, and the core quote
engine is distributed as a compiled bundle. Contributions are welcome to the
parts of the repository that are maintained as readable source:

- **Documentation** — the `*.md` guides and this file.
- **Installer and service tooling** — `instantcharts_setup.bat`,
  `instantcharts_service.py`, the start/stop scripts.
- **Configuration and templates** — `instantcharts_config.php`,
  `install_modules\*` (Apache, PHP, MySQL, nginx).
- **Entry points and helpers** — `instantcharts_quotes.php`,
  `instantcharts_quotes_watch.php`, `instantcharts_messages.php`, the
  `_<exchange>.php` endpoint stubs, and the site pages.
- **Bug reports and feature requests** — always welcome.

The compiled bundle `instantcharts_<hash>.php` is a build artifact of the core
engine and is not modified by hand; changes to it are coordinated with the
maintainer (typically as part of a commercial engagement).

## How to contribute

1. Open an issue first to discuss the change, unless it is a trivial fix
   (typo, doc correction).
2. Fork the repository and create a branch.
3. Make focused, minimal changes. Follow the existing style and keep the
   documentation consistent with the code.
4. Test the relevant scripts before submitting.
5. Open a pull request with a clear description of what and why.

## Reporting bugs

Use the **Bug report** issue template and include the diagnostics listed in
[SUPPORT.md](SUPPORT.md).

## Code of conduct

All participants must follow the [Code of Conduct](CODE_OF_CONDUCT.md).
