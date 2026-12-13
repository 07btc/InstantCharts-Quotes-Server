# Support

Thanks for using InstantCharts Quotes Server.

## Free support

- **Documentation** — start with the guides linked in
  [README.md](README.md).
- **Bug reports** — open a
  [GitHub Issue](https://github.com/07btc/instantcharts/issues/new/choose) with
  the "Bug report" template.
- **Questions** — open an issue or a discussion if enabled.

Free support is best-effort; there is no guaranteed response time.

## Paid support

For production deployments and commercial use, paid support is available:

| Tier | Includes |
|---|---|
| **Installation** | Remote-assisted setup of MySQL, Apache, PHP, the Windows service, and the GlobalServer DBC connection |
| **Integration** | Customizing symbols, exchanges, firewalls, and wiring into your existing TradeStation environment |
| **Maintenance** | Priority troubleshooting, upgrades, and monitoring advice |
| **Commercial license** | The right to use the software commercially, which the public license does not grant |

Contact **03btc.com@gmail.com** for pricing and availability.

## Before you ask for help

Please include:

1. The output of:

   ```powershell
   php C:\www\instantcharts\instantcharts_quotes.php status
   Get-Service MySQL84,Apache2.4,InstantChartsQuotes
   ```

2. The last lines of the service log:

   ```powershell
   Get-Content C:\www\instantcharts\instantcharts_12c297ea\07btc_com_service.log -Tail 30
   ```

3. What changed right before the problem started.
