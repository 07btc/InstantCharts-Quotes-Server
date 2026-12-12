# Requirements

## Summary

| Component | Version | Needed for | Path on this machine |
|---|---|---|---|
| Windows | 10 Pro 19045 x64 | platform | - |
| PHP (CLI, NTS x64) | 8.5.13 | the service itself | `C:\server\php\php.exe` |
| MySQL Server | 8.4.11 LTS | quote storage | `C:\server\mysql` |
| MySQL client tools | 8.4.11 | `mysql.exe`, `mysqldump.exe` | `C:\server\mysql\bin` |
| Python | 3.13.17 x64 | Windows service wrapper | `C:\server\python\python.exe` |
| Apache HTTP Server | 2.4.72 | site `03btc.com` (optional for the service) | `C:\server\apache` |
| PowerShell | 5.1 | install/start/stop scripts | built into Windows |

Everything is installed by `instantcharts_setup.bat`: it downloads missing
components, unpacks them and copies the configuration from `install_modules\`.

## PHP

- thread safe: no, NTS build is required for FastCGI
- extensions enabled in `php.ini`: curl, mbstring, openssl, mysqli, pdo_mysql,
  sockets, sqlite3, fileinfo, gd, zip, intl, exif, ftp, gettext, gmp, soap,
  sodium, xsl
- `extension_dir = C:/server/php/ext`
- `date.timezone = Europe/Simferopol`
- error log: `C:/server/logs/php_errors.log`

Check:

```powershell
php -v
php -m
```

## MySQL

- server 8.4.11 LTS, service `MySQL84`, port 3306
- configuration: `C:\server\mysql\my.ini` (UTF-8 without BOM, otherwise MySQL
  refuses to start with "Found option without preceding group")
- `bind-address = 0.0.0.0` so the LAN clients can connect
- database `instantcharts`, table `binance_ft`, user `admin`
- root password is stored in `C:\server\mysql\root-password.txt`

Check:

```powershell
Get-Service MySQL84
mysql -u root -p -e "SELECT COUNT(*) FROM instantcharts.binance_ft;"
```

## Python

Used only by `instantcharts_service.py` to host the PHP process as a Windows
service. No third-party packages, only the standard library and ctypes.

Check:

```powershell
python --version
```

## Windows specifics

- administrator rights are required to register services and to write under
  `C:\Program Files (x86)\Omega Research`
- service `InstantChartsQuotes` runs as LocalSystem with automatic start
- the service restarts PHP if it exits, PHP runs with `duration=0` (forever)
- firewall rules are grouped as `03btc.com server`

## Network access

| Direction | Port | Purpose |
|---|---|---|
| outbound | 443 | Binance REST and WebSocket |
| inbound | 80, 443 | site (optional) |
| inbound | 2189 | DBC stream for GlobalServer |
| inbound | 3306 | MySQL for LAN clients (optional) |

## Ports and firewall

| Port | Service | Rule name | Allowed sources |
|---:|---|---|---|
| 80 | Apache, HTTP | `03btc.com HTTP (TCP 80)` | any |
| 443 | Apache, HTTPS | `03btc.com HTTPS (TCP 443)` | any |
| 2189 | DBC server (GlobalServer) | `DBC 2189 (GlobalServer)` | LocalSubnet, XX/24, XX/10 |
| 3306 | MySQL | `MySQL 3306 (Remote)` | LocalSubnet, XX/24, XX/10 |

Create the rules (administrator PowerShell):

```powershell
New-NetFirewallRule -DisplayName 'DBC 2189 (GlobalServer)' -Direction Inbound -Protocol TCP `
    -LocalPort 2189 -Action Allow -Profile Any `
    -RemoteAddress LocalSubnet,XX/24,XX/10 -Group '03btc.com server'
```

Check what is open and what is listening:

```powershell
netsh advfirewall firewall show rule name="DBC 2189 (GlobalServer)"
Get-NetTCPConnection -State Listen -LocalPort 80,443,2189,3306
```

Notes:

- the server listens on `0.0.0.0`, no binding change is needed;
- GlobalServer must use the LAN IP of this machine, never `127.0.0.1`;
- only one DBC source should run on port 2189;
- an address outside the listed subnets is dropped by the firewall.

## Disk and paths

| Path | Size | Contents |
|---|---|---|
| `C:\www\instantcharts` | ~60 KB + bundle + dump | project |
| `C:\www\instantcharts\instantcharts_<hash>.php` | ~50 KB | single code bundle |
| `C:\www\instantcharts\install_modules` | ~30 KB | httpd.conf, php.ini, my.ini, nginx configs |
| `C:\www\instantcharts\instantcharts_217e6e85` | ~1 KB | binary DBC templates |
| `C:\www\instantcharts\instantcharts_12c297ea` | grows | logs and client state |
| `C:\www\instantcharts\instantcharts_xpo` | ~550 MB | price history |
| `C:\server\php`, `C:\server\mysql`, `C:\server\python` | ~1.5 GB | runtime |

## Install order

1. Windows, administrator account.
2. `instantcharts_setup.bat` - downloads and unpacks missing components.
3. It copies `install_modules\httpd.conf`, `php.ini`, `my.ini` into place.
4. It initializes the MySQL data directory and sets the root password.
5. It registers `MySQL84`, `Apache2.4`, `InstantChartsQuotes`, starts them.
6. It creates `instantcharts` from `instantcharts.sql` if the database is absent.
7. It writes the GlobalServer DBC keys on the LAN address.

## Quick health check

```powershell
Get-Service MySQL84,Apache2.4,InstantChartsQuotes
Get-NetTCPConnection -State Listen -LocalPort 80,443,2189,3306
curl.exe -sk -o NUL -w "%{http_code}" https://03btc.com/
php C:\www\instantcharts\instantcharts_quotes.php status
```
