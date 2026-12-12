@echo off
setlocal EnableDelayedExpansion
title 03btc.com installer

rem Usage:
rem   instantcharts_setup.bat                 install missing components, register services
rem   instantcharts_setup.bat remove          quotes service removed, Apache/MySQL ask stop or delete
rem   instantcharts_setup.bat remove /force   remove everything without questions
rem   add /quiet to skip the final pause
rem
rem Missing components are downloaded from the vendor sites and unpacked into C:\server.
rem Files, database and settings are never deleted by the remove step.

set "ROOT=%~dp0"
set "MYSQL=C:\server\mysql\bin"
set "APACHE=C:\server\apache\bin"
set "PHP=C:\server\php\php.exe"
set "PY=C:\server\python\python.exe"
set "DL=C:\server\_tmp\dl"
set "TPL=%ROOT%install_modules"
set "ACTION=install"
set "QUIET="
set "FORCE="

for %%A in (%*) do (
    if /i "%%~A"=="remove" set "ACTION=remove"
    if /i "%%~A"=="/quiet" set "QUIET=1"
    if /i "%%~A"=="/force" set "FORCE=1"
    if /i not "%%~A"=="remove" if /i not "%%~A"=="/quiet" if /i not "%%~A"=="/force" set "INSTALL_PATH=%%~A"
)

net session >nul 2>&1
if errorlevel 1 (
    echo Requesting administrator rights...
    if "%~1"=="" (
        powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
    ) else (
        powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -ArgumentList '%*' -Verb RunAs"
    )
    if errorlevel 1 (
        echo ERROR: administrator rights were not granted.
        pause
    )
    exit /b
)

if not "%~1"=="" goto args_done

echo ============================================
echo  03btc.com installer
echo ============================================
echo.
echo   1 - install  ^(default^)
echo   2 - remove   ^(stop / unregister services^)
echo   3 - do nothing
echo.
set "CHOICE="
set /p CHOICE=Choose [1/2/3]: 
echo [%date% %time%] menu choice: %CHOICE% >> "C:\server\_tmp\setup.log"
if "%CHOICE:~0,1%"=="2" set "ACTION=remove"
if "%CHOICE:~0,1%"=="3" set "ACTION=none"
echo.
:args_done
if /i "%ACTION%"=="none" (
    echo Nothing was changed.
    if not defined QUIET pause
    exit /b 0
)
if /i "%ACTION%"=="remove" goto remove

echo ============================================
echo  03btc.com - quotes server installation
echo ============================================
echo.
echo   Before first run, set your own credentials:
echo     1. MySQL password - edit install_modules\root-password.txt
echo        and instantcharts_config.php (replace CHANGE_ME in both).
echo     2. LAN address    - edit install_modules\nginx-03btc.conf
echo        (replace YOUR_LAN_IP with this machine's LAN IP).
echo.
if not exist "C:\server\_tmp" mkdir "C:\server\_tmp" >nul 2>&1
echo [%date% %time%] install start >> "C:\server\_tmp\setup.log"

if not exist "%DL%" mkdir "%DL%"

echo [0/5] Components
if not exist "%MYSQL%\mysqld.exe" (
    call :install_mysql
    if errorlevel 1 goto fail
) else (
    echo   MySQL   : present
)
if not exist "%APACHE%\httpd.exe" (
    call :install_apache
    if errorlevel 1 goto fail
) else (
    echo   Apache  : present
)
if not exist "%PHP%" (
    call :install_php
    if errorlevel 1 goto fail
) else (
    echo   PHP     : present
)
if not exist "%PY%" (
    call :install_python
    if errorlevel 1 goto fail
) else (
    echo   Python  : present
)
echo.

set "TARGET_ROOT=C:\www"
if defined INSTALL_PATH set "TARGET_ROOT=%INSTALL_PATH%"
if not defined QUIET if not defined INSTALL_PATH (
    set "TP="
    set /p "TP=Install root [%TARGET_ROOT%]: "
    if defined TP set "TARGET_ROOT=!TP!"
)
set "TARGET_ROOT=%TARGET_ROOT:"=%"
if "%TARGET_ROOT:~-1%"=="\" set "TARGET_ROOT=%TARGET_ROOT:~0,-1%"
if exist "%TARGET_ROOT%\instantcharts_setup.bat" (
    set "TARGET=%TARGET_ROOT%"
) else (
    if /i "%TARGET_ROOT:~-13%"=="instantcharts" (
        set "TARGET=%TARGET_ROOT%"
    ) else (
        set "TARGET=%TARGET_ROOT%\instantcharts"
    )
)
echo   target: %TARGET%
set "HERE=%ROOT:~0,-1%"
if /i "%HERE%"=="%TARGET%" goto copy_done
echo   copying files to %TARGET%
if not exist "%TARGET%" mkdir "%TARGET%" >nul 2>&1
robocopy "%HERE%" "%TARGET%" /E /NFL /NDL /NJH /NJS /XD instantcharts_xpo >nul
if errorlevel 8 (
    echo   copy failed, robocopy code %errorlevel%
    goto fail
)
if not exist "%TARGET%\instantcharts_setup.bat" (
    echo   copy failed: instantcharts_setup.bat is missing in %TARGET%
    goto fail
)
if not exist "%TARGET%\instantcharts_quotes.php" (
    echo   copy failed: project files are missing in %TARGET%
    goto fail
)
set "ROOT=%TARGET%\"
:copy_done
echo   project: %ROOT%

call :status InstantChartsQuotes
if /i not "!ST!"=="missing" (
    sc qc InstantChartsQuotes | findstr /I "BINARY_PATH_NAME" > "%TEMP%\binpath.txt" 2>nul
    findstr /I /C:"%TARGET%" "%TEMP%\binpath.txt" >nul
    del "%TEMP%\binpath.txt" >nul 2>&1
    if errorlevel 1 (
        echo   service uses another path, re-registering
        "%PY%" "%ROOT%instantcharts_service.py" uninstall >nul 2>&1
        ping -n 3 127.0.0.1 >nul
    )
)
echo.

echo [1/5] Stack check
call :ensure MySQL84 MySQL
call :ensure Apache2.4 Apache
echo.

echo [2/5] Quotes service
sc query InstantChartsQuotes >nul 2>&1
if errorlevel 1 (
    echo   registering the service
    "%PY%" "%ROOT%instantcharts_service.py" install
    if errorlevel 1 goto fail
) else (
    echo   service already installed
)
call :status InstantChartsQuotes
if /i not "!ST!"=="running" (
    net start InstantChartsQuotes >nul 2>&1
    echo   started
) else (
    echo   already running
)
sc config InstantChartsQuotes start= auto >nul 2>&1
ping -n 6 127.0.0.1 >nul
echo.

echo [3/5] GlobalServer DBC keys
"%PHP%" "%ROOT%instantcharts_quotes.php" status > "%TEMP%\instantcharts_status.txt" 2>&1
findstr /I "GlobalServer keys" "%TEMP%\instantcharts_status.txt"
if errorlevel 1 (
    echo   GlobalServer not installed, keys skipped
)
del "%TEMP%\instantcharts_status.txt" >nul 2>&1
echo.

echo [4/5] Site pages
if exist "%ROOT%install_modules\site" (
    copy /y "%ROOT%install_modules\site\*.php" "%ROOT%" >nul
    echo   published: index.php quotes.php workers.php api.php
) else (
    echo   install_modules\site not found, skipped
)
echo.

echo [5/5] Database
if exist "%MYSQL%\mysql.exe" (
    if exist "%ROOT%instantcharts.sql" (
        call :seed_database
    )
)
echo.

call :result
echo Done.
if not defined QUIET pause
exit /b 0

:remove
echo ============================================
echo  03btc.com - removing the services
echo ============================================
echo.
if not exist "C:\server\_tmp" mkdir "C:\server\_tmp" >nul 2>&1
echo [%date% %time%] remove start >> "C:\server\_tmp\setup.log"
echo The quotes service is removed without questions.
echo For Apache and MySQL: s = stop only, d = stop and delete, n = do nothing.
echo Files, database and settings are kept.
echo.
if not defined FORCE (
    if defined QUIET (
        echo /quiet requires /force for removal, nothing was changed.
        exit /b 1
    )
    set "ANSWER="
    set /p "ANSWER=Continue? [y/N] "
    echo [%date% %time%] remove confirmed: !ANSWER! >> "C:\server\_tmp\setup.log"
    if /i not "!ANSWER:~0,1!"=="y" (
        echo Cancelled, nothing was changed.
        exit /b 0
    )
    echo.
)

echo [1/3] Quotes service
sc query InstantChartsQuotes >nul 2>&1
if errorlevel 1 (
    echo   not installed
) else (
    sc stop InstantChartsQuotes >nul 2>&1
    ping -n 4 127.0.0.1 >nul
    "%PY%" "%ROOT%instantcharts_service.py" uninstall
    echo   removed
)
echo.

set "CHOICE_A=d"
set "CHOICE_M=d"
if not defined FORCE (
    set "ANSWER="
    set /p "ANSWER=Apache - stop (s), delete (d) or keep (n)? [s/d/n] "
    echo [%date% %time%] apache: !ANSWER! >> "C:\server\_tmp\setup.log"
    if /i "!ANSWER:~0,1!"=="d" (set "CHOICE_A=d") else (if /i "!ANSWER:~0,1!"=="n" (set "CHOICE_A=n") else (set "CHOICE_A=s"))
    set "ANSWER="
    set /p "ANSWER=MySQL - stop (s), delete (d) or keep (n)? [s/d/n] "
    echo [%date% %time%] mysql: !ANSWER! >> "C:\server\_tmp\setup.log"
    if /i "!ANSWER:~0,1!"=="d" (set "CHOICE_M=d") else (if /i "!ANSWER:~0,1!"=="n" (set "CHOICE_M=n") else (set "CHOICE_M=s"))
    echo.
)

echo [2/3] Apache
sc query Apache2.4 >nul 2>&1
if errorlevel 1 (
    echo   not installed
) else (
    if /i "!CHOICE_A!"=="n" (
        echo   kept running
    ) else (
        sc stop Apache2.4 >nul 2>&1
        ping -n 4 127.0.0.1 >nul
        if /i "!CHOICE_A!"=="d" (
            "%APACHE%\httpd.exe" -k uninstall -n "Apache2.4"
            echo   stopped and removed
        ) else (
            echo   stopped, service kept
        )
    )
)
echo.

echo [3/3] MySQL
sc query MySQL84 >nul 2>&1
if errorlevel 1 (
    echo   not installed
) else (
    if /i "!CHOICE_M!"=="n" (
        echo   kept running
    ) else (
        sc stop MySQL84 >nul 2>&1
        ping -n 6 127.0.0.1 >nul
        if /i "!CHOICE_M!"=="d" (
            "%MYSQL%\mysqld.exe" --remove MySQL84
            echo   stopped and removed
        ) else (
            echo   stopped, service kept
        )
    )
)
echo.

set "PURGE=n"
if not defined FORCE (
    if not defined QUIET (
        echo Delete project files? Everything except instantcharts_setup.bat:
        echo   %ROOT%
        set /p "PURGE=Delete files? [y/N] "
    )
)
if /i not "!PURGE:~0,1!"=="y" (
    echo   files kept
) else (
    for /d %%D in ("%ROOT%*") do (
        if /i not "%%~nxD"=="instantcharts_setup.bat" if /i not "%%~nxD"=="instantcharts_xpo" rmdir /s /q "%%~fD"
    )
    for %%F in ("%ROOT%*") do (
        if /i not "%%~nxF"=="instantcharts_setup.bat" del /f /q "%%~fF" >nul 2>&1
    )
    echo   files deleted, installer kept
)
echo.
call :result
echo Done.
if not defined QUIET pause
exit /b 0

rem ------------------------------------------------------------------
rem component installation
rem ------------------------------------------------------------------

:install_php
echo   PHP     : downloading
call :fetch "https://windows.php.net/downloads/releases/php-8.5.13-nts-Win32-vs17-x64.zip" "%DL%\php.zip"
if errorlevel 1 exit /b 1
if exist "%DL%\php_x" rmdir /s /q "%DL%\php_x"
mkdir "%DL%\php_x"
call :unzip "%DL%\php.zip" "%DL%\php_x"
if errorlevel 1 exit /b 1
if not exist "C:\server\php" mkdir "C:\server\php"
robocopy "%DL%\php_x" "C:\server\php" /E /NFL /NDL /NJH /NJS >nul
if not exist "C:\server\php\php.exe" (
    echo   PHP     : unpack failed
    exit /b 1
)
if exist "%TPL%\php.ini" copy /y "%TPL%\php.ini" "C:\server\php\php.ini" >nul
echo   PHP     : installed
exit /b 0

:install_apache
echo   Apache  : downloading
call :fetch "https://www.apachelounge.com/download/VS18/binaries/httpd-2.4.72-win64-VS18.zip" "%DL%\apache.zip"
if errorlevel 1 exit /b 1
if exist "%DL%\apache_x" rmdir /s /q "%DL%\apache_x"
mkdir "%DL%\apache_x"
call :unzip "%DL%\apache.zip" "%DL%\apache_x"
if errorlevel 1 exit /b 1
if not exist "C:\server\apache" mkdir "C:\server\apache"
if exist "%DL%\apache_x\Apache24" (
    robocopy "%DL%\apache_x\Apache24" "C:\server\apache" /E /NFL /NDL /NJH /NJS >nul
) else (
    robocopy "%DL%\apache_x" "C:\server\apache" /E /NFL /NDL /NJH /NJS >nul
)
if not exist "C:\server\apache\bin\httpd.exe" (
    echo   Apache  : unpack failed
    exit /b 1
)
if exist "%TPL%\httpd.conf" copy /y "%TPL%\httpd.conf" "C:\server\apache\conf\httpd.conf" >nul
echo   Apache  : installed
exit /b 0

:install_mysql
echo   MySQL   : downloading
call :fetch "https://cdn.mysql.com/Downloads/MySQL-8.4/mysql-8.4.11-winx64.zip" "%DL%\mysql.zip"
if errorlevel 1 exit /b 1
if exist "%DL%\mysql_x" rmdir /s /q "%DL%\mysql_x"
mkdir "%DL%\mysql_x"
call :unzip "%DL%\mysql.zip" "%DL%\mysql_x"
if errorlevel 1 exit /b 1
if not exist "C:\server\mysql" mkdir "C:\server\mysql"
if exist "%DL%\mysql_x\mysql-8.4.11-winx64" (
    robocopy "%DL%\mysql_x\mysql-8.4.11-winx64" "C:\server\mysql" /E /NFL /NDL /NJH /NJS >nul
) else (
    robocopy "%DL%\mysql_x" "C:\server\mysql" /E /NFL /NDL /NJH /NJS >nul
)
if not exist "C:\server\mysql\bin\mysqld.exe" (
    echo   MySQL   : unpack failed
    exit /b 1
)
if exist "%TPL%\my.ini" copy /y "%TPL%\my.ini" "C:\server\mysql\my.ini" >nul
if exist "%TPL%\root-password.txt" copy /y "%TPL%\root-password.txt" "C:\server\mysql\root-password.txt" >nul
set "CHKPASS="
if exist "%TPL%\root-password.txt" set /p CHKPASS=<"%TPL%\root-password.txt"
if /i "!CHKPASS!"=="CHANGE_ME" (
    echo   WARNING: the MySQL password is still the default CHANGE_ME.
    echo            Set a strong password in install_modules\root-password.txt
    echo            and instantcharts_config.php before exposing the server.
)
if not exist "C:\server\mysql\data" (
    echo   MySQL   : initializing data directory
    if not exist "C:\server\logs" mkdir "C:\server\logs"
    "%MYSQL%\mysqld.exe" --defaults-file=C:\server\mysql\my.ini --initialize-insecure --console
    if errorlevel 1 (
        echo   MySQL   : initialization failed
        exit /b 1
    )
    set "ROOTPASS="
    if exist "%TPL%\root-password.txt" set /p ROOTPASS=<"%TPL%\root-password.txt"
    if defined ROOTPASS (
        start "" /b "%MYSQL%\mysqld.exe" --defaults-file=C:\server\mysql\my.ini
        ping -n 12 127.0.0.1 >nul
        "%MYSQL%\mysql.exe" -u root --protocol=TCP -h 127.0.0.1 -e "ALTER USER 'root'@'localhost' IDENTIFIED BY '!ROOTPASS!'; CREATE USER IF NOT EXISTS 'admin'@'%%' IDENTIFIED BY '!ROOTPASS!'; GRANT ALL PRIVILEGES ON *.* TO 'admin'@'%%'; FLUSH PRIVILEGES;"
        "%MYSQL%\mysqladmin.exe" -u root -p!ROOTPASS! --protocol=TCP -h 127.0.0.1 shutdown >nul 2>&1
        ping -n 4 127.0.0.1 >nul
    )
)
echo   MySQL   : installed
exit /b 0

:install_python
echo   Python  : downloading
call :fetch "https://www.python.org/ftp/python/3.13.17/python-3.13.17-amd64.exe" "%DL%\python.exe"
if errorlevel 1 exit /b 1
echo   Python  : installing
"%DL%\python.exe" /quiet InstallAllUsers=1 TargetDir=C:\server\python Include_test=0 PrependPath=0 Shortcuts=0
if not exist "%PY%" (
    echo   Python  : installation failed
    exit /b 1
)
echo   Python  : installed
exit /b 0

rem ------------------------------------------------------------------
rem helpers
rem ------------------------------------------------------------------

:fetch
echo     %~nx2
curl.exe -L --fail --retry 2 -m 900 -o "%~2" "%~1"
if errorlevel 1 (
    echo     download failed: %~1
    exit /b 1
)
exit /b 0

:unzip
tar.exe -xf "%~1" -C "%~2"
if errorlevel 1 (
    echo     unpack failed: %~1
    exit /b 1
)
exit /b 0

:seed_database
set "ROOTPASS="
if exist "C:\server\mysql\root-password.txt" set /p ROOTPASS=<"C:\server\mysql\root-password.txt"
"%MYSQL%\mysql.exe" -u root -p!ROOTPASS! --protocol=TCP -h 127.0.0.1 -e "SHOW DATABASES LIKE 'instantcharts';" > "%TEMP%\dbcheck.txt" 2>nul
findstr /C:"instantcharts" "%TEMP%\dbcheck.txt" >nul
if not errorlevel 1 (
    echo   instantcharts : present
    del "%TEMP%\dbcheck.txt" >nul 2>&1
    exit /b 0
)
echo   instantcharts : creating from dump
"%MYSQL%\mysql.exe" -u root -p!ROOTPASS! --protocol=TCP -h 127.0.0.1 -e "SOURCE %ROOT%instantcharts.sql"
if errorlevel 1 (
    echo   instantcharts : import failed
    del "%TEMP%\dbcheck.txt" >nul 2>&1
    exit /b 1
)
echo   instantcharts : imported
del "%TEMP%\dbcheck.txt" >nul 2>&1
exit /b 0

:ensure
call :status %~1
if /i "!ST!"=="missing" (
    echo   %~2 : registering the service
    if /i "%~1"=="MySQL84" (
        "%MYSQL%\mysqld.exe" --install MySQL84 --defaults-file=C:\server\mysql\my.ini
    ) else (
        "%APACHE%\httpd.exe" -k install -n "Apache2.4" -f C:\server\apache\conf\httpd.conf
    )
    if errorlevel 1 (
        echo   %~2 : registration failed
        exit /b 1
    )
) else (
    if /i "!ST!"=="running" (
        echo   %~2 : running
        exit /b 0
    )
)
net start %~1 >nul 2>&1
echo   %~2 : started
exit /b 0

:status
set "ST=missing"
for /f "usebackq delims=" %%A in (`powershell -NoProfile -Command "$s=Get-Service '%~1' -ErrorAction SilentlyContinue; if ($s) { $s.Status } else { 'missing' }"`) do set "ST=%%A"
exit /b 0

:state
call :status %~1
if /i "!ST!"=="missing" (
    echo   %~1 : not installed
) else (
    echo   %~1 : !ST!
)
exit /b 0

:result
echo ============================================
echo  Result
echo ============================================
call :state MySQL84
call :state Apache2.4
call :state InstantChartsQuotes
echo.
netstat -ano | findstr /C:":2189 " | findstr /C:"LISTENING" >nul
if errorlevel 1 (
    echo   port 2189 : not listening
) else (
    echo   port 2189 : listening
)
echo.
exit /b 0

:fail
echo.
echo ERROR: installation failed, see the messages above.
if not defined QUIET pause
exit /b 1
