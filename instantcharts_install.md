# Install

Version and verification details: `instantcharts_README.md` and
`instantcharts_requirements.md`.

## Quick install

One entry point, run as administrator or by double click:

```
C:\www\instantcharts\instantcharts_setup.bat
```

It asks for the install root and appends `instantcharts` itself:

| Answer | Result |
|---|---|
| `C:\www` | `C:\www\instantcharts` |
| `C:\inst1` | `C:\inst1\instantcharts` |
| `C:\www\instantcharts` | `C:\www\instantcharts` (no second folder) |
| empty | default `C:\www` |

Then the menu:

```
1 - install   (default)
2 - remove    (stop / unregister services)
3 - do nothing
```

Install steps:

```
[0/5] Components      download and unpack missing MySQL, Apache, PHP, Python
[1/5] Stack check     register and start MySQL84, Apache2.4
[2/5] Quotes service  register and start InstantChartsQuotes
[3/5] GlobalServer    write DBC keys on the LAN address
[4/5] Site pages      copy install_modules\site\*.php into the project
[5/5] Database        create instantcharts from instantcharts.sql if absent
```

Before the services are touched the project is copied to the target directory:
if `C:\www\instantcharts` does not exist yet, it is created from the directory
the script was started from. Files, database and settings are never deleted.

Log: `C:\server\_tmp\setup.log` - menu choice and answers are written there.

## Config templates

`install_modules\` holds ready configuration files. The installer copies them
after unpacking a component, so a fresh machine gets a working setup:

| File | Goes to |
|---|---|
| `httpd.conf` | `C:\server\apache\conf\httpd.conf` |
| `php.ini` | `C:\server\php\php.ini` |
| `my.ini` | `C:\server\mysql\my.ini` |
| `root-password.txt` | `C:\server\mysql\root-password.txt` |
| `nginx-03btc.conf` | front host, `/etc/nginx/conf.d/` |
| `nginx-03btc-tailscale.conf` | front host, Tailscale variant |
| `site\*.php` | project directory, site pages |

Paths inside the templates are absolute (`C:\server\...`), so no editing is
needed on this layout. Use them by hand if you configure Apache, PHP or MySQL
yourself: copy the file to the path above and restart the service.

The templates are not served over HTTP: only `index.php` is public in the
project directory.

## Site pages

`index.php`, `quotes.php`, `workers.php`, `api.php` live inside the project and
the project directory is the Apache `DocumentRoot`. `httpd.conf` denies
everything except `index.php`:

```
/                    200  (DirectoryIndex -> index.php)
/index.php           200
/quotes.php          403
/workers.php         403
/api.php             403
/config and code     403
```

If more pages are needed, add their names to the allow rule and reload Apache.

## Manual steps

### 1. Components

| Component | Path |
|---|---|
| MySQL 8.4.11 | `C:\server\mysql` |
| Apache 2.4.72 | `C:\server\apache` |
| PHP 8.5.13 NTS x64 | `C:\server\php` |
| Python 3.13.17 x64 | `C:\server\python` |

The installer downloads them when the directories are missing.

### 2. Database

```powershell
mysql -u root -p -e "SOURCE C:/www/instantcharts/instantcharts.sql"
```

The installer does this automatically when `instantcharts` is absent.

### 3. Service

```powershell
python C:\www\instantcharts\instantcharts_service.py install
sc.exe config InstantChartsQuotes start= auto
net start InstantChartsQuotes
```

### 4. GlobalServer keys

The service writes them on every start. To run it manually:

```powershell
php C:\www\instantcharts\instantcharts_quotes.php status
```

Expected log line:

```
GlobalServer keys: S-1-5-21-...-1001 -> YOUR_LAN_IP:2189
```

### 5. Verify

```powershell
Get-Service MySQL84,Apache2.4,InstantChartsQuotes
Get-NetTCPConnection -State Listen -LocalPort 80,443,2189,3306
curl.exe -sk -o NUL -w "%{http_code}" https://03btc.com/
php C:\www\instantcharts\instantcharts_quotes.php status
```

Healthy: three services `Running`, four ports listening, `200`, `status: OK`,
`age_sec` below 15.

## Daily commands

```powershell
Get-Service InstantChartsQuotes
Restart-Service InstantChartsQuotes
Stop-Service InstantChartsQuotes
php C:\www\instantcharts\instantcharts_quotes.php status
Get-Content C:\www\instantcharts\instantcharts_12c297ea\07btc_com_service.log -Tail 20
```

## Remove

```
instantcharts_setup.bat remove            asks for confirmation
instantcharts_setup.bat remove /force    no questions
```

Order: quotes service, Apache, MySQL. For Apache and MySQL the script asks:

```
s - stop only
d - stop and delete the service
n - do nothing
```

After the services are gone it asks about the files:

```
Delete project files? Everything except instantcharts_setup.bat:
  C:\ic\
Delete files? [y/N]
```

`y` removes every file and directory in the project except the installer itself,
so `instantcharts_setup.bat` stays and can reinstall everything. `n` (default)
keeps the files. With `/force` the file question is skipped and files are kept.

The database, `install_modules` templates and GlobalServer keys are part of the
project directory: answer `n` if they should survive.

## Rebuild the code bundle

```powershell
php C:\server\bin\build_bundle.php C:\www\instantcharts C:\server\private\bundle_src\<timestamp>
```

Sources are archived in `C:\server\private\bundle_src\`. After a rebuild the file
name stays the same while the code is unchanged, `instantcharts_<hash>.php`.
