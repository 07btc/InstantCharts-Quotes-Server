# Security Policy

## Reporting a vulnerability

If you find a security issue, **do not open a public issue**. Please report it
privately to **03btc.com@gmail.com**.

Include:

- a clear description of the issue,
- steps to reproduce it,
- the affected version (or commit),
- your suggested severity.

You will receive a response as soon as possible, and the issue will be handled
responsibly. Credit will be given where appropriate.

## Important: change the default password

The installer templates ship with the placeholder password `CHANGE_ME`:

- `instantcharts_config.php`
- `install_modules\root-password.txt`

**Before you expose the server to any network**, set a strong password in both
places (they must match) and keep the real value out of git. The installer
prints a warning when it detects the unchanged placeholder.

## Security considerations for production

- The MySQL server binds to `0.0.0.0` by default (`install_modules\my.ini`).
  Restrict it to the LAN or localhost if remote access is not required.
- Only `index.php` is served over HTTP; the other pages are denied by
  `httpd.conf` (HTTP 403). Do not remove those deny rules unless you understand
  the exposure.
- The DBC port `2189` and MySQL port `3306` should be restricted by firewall
  rules to the LAN subnets that actually need them (see
  [instantcharts_requirements.md](instantcharts_requirements.md)).
- Keep the Telegram API key (if used) out of any committed file.

## Scope

| Area | In scope |
|---|---|
| Credential handling and default configuration | Yes |
| Unauthorized access to quotes or the DBC stream | Yes |
| Any issue that could expose the database or the web surface | Yes |

This is a self-hosted feed bridge; issues specific to your machine, network or
TradeStation installation are generally out of scope for the security process
and are better handled through [paid support](SUPPORT.md).
