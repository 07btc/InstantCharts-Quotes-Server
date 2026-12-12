# Restore services (run as Administrator, in cmd.exe)

```bat
:: 1 MySQL
C:\server\mysql\bin\mysqld.exe --install MySQL84 --defaults-file=C:\server\mysql\my.ini
sc.exe config MySQL84 start= auto
net start MySQL84

:: 2 Apache
C:\server\apache\bin\httpd.exe -k install -n "Apache2.4" -f C:\server\apache\conf\httpd.conf
sc.exe config Apache2.4 start= auto
net start Apache2.4

:: 3 Quotes
C:\server\python\python.exe C:\www\instantcharts\instantcharts_service.py install
sc.exe config InstantChartsQuotes start= auto
net start InstantChartsQuotes

:: 4 Check
sc.exe query MySQL84
sc.exe query Apache2.4
sc.exe query InstantChartsQuotes
curl.exe -s -o NUL -w "%{http_code}" https://03btc.com/
```
