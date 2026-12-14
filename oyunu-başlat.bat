@echo off
chcp 65001 >nul
title Sancak Savaslari - Oyunu Baslat

set "ROOT=%~dp0"
set "MYSQL_EXE=C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe"
set "HTTPD_EXE=C:\laragon\bin\apache\httpd-2.4.66-260223-Win64-VS18\bin\httpd.exe"
set "PHP_EXE=C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe"
set "NODE_EXE=C:\Program Files\nodejs\node.exe"

if not exist "%NODE_EXE%" set "NODE_EXE=node"

echo ==================================================
echo   Sancak Savaslari - Tum Servisler Baslatiliyor
echo ==================================================
echo.

:: 1. MySQL 8.4
tasklist /FI "IMAGENAME eq mysqld.exe" 2>nul | find /I "mysqld.exe" >nul
if errorlevel 1 (
    echo [1/5] MySQL baslatiliyor...
    start "TK - MySQL 8.4" /MIN "%MYSQL_EXE%" --console
) else (
    echo [1/5] MySQL zaten calisiyor.
)

:: MySQL 3306 portu dinleyene kadar bekle (en fazla ~15 sn)
set "MYSQL_WAIT=0"
:wait_mysql
netstat -ano 2>nul | findstr ":3306 " | findstr "LISTENING" >nul
if not errorlevel 1 goto mysql_ready
set /a MYSQL_WAIT+=1
if %MYSQL_WAIT% GEQ 15 (
    echo [UYARI] MySQL 3306 portu zamaninda hazir olmadi, devam ediliyor...
    goto mysql_ready
)
timeout /t 1 /nobreak >nul
goto wait_mysql
:mysql_ready

:: 2. Apache 2.4
tasklist /FI "IMAGENAME eq httpd.exe" 2>nul | find /I "httpd.exe" >nul
if errorlevel 1 (
    echo [2/5] Apache HTTP Sunucusu baslatiliyor...
    start "TK - Apache 2.4" /MIN "%HTTPD_EXE%" -DFOREGROUND
    timeout /t 2 /nobreak >nul
) else (
    echo [2/5] Apache zaten calisiyor.
)

:: 3. Node Chat / Push Daemon (Port 8081)
netstat -ano | findstr ":8081 " | findstr "LISTENING" >nul
if errorlevel 1 (
    echo [3/5] Node Chat/Push Sunucusu ^(8081^) baslatiliyor...
    start "TK - Node Chat/Push (8081)" /MIN /D "%ROOT%server" "%NODE_EXE%" app2.js
) else (
    echo [3/5] Node Chat/Push ^(8081^) zaten calisiyor.
)

:: 4. Node Lobby Daemon (Port 8082)
netstat -ano | findstr ":8082 " | findstr "LISTENING" >nul
if errorlevel 1 (
    echo [4/5] Node Lobi Sunucusu ^(8082^) baslatiliyor...
    start "TK - Node Lobby (8082)" /MIN /D "%ROOT%server_lobby" "%NODE_EXE%" app.js
) else (
    echo [4/5] Node Lobi ^(8082^) zaten calisiyor.
)

:: 5. PHP Tick Engine (server2/server.php)
powershell -NoProfile -Command "if (Get-CimInstance Win32_Process -Filter \"Name='php.exe'\" | Where-Object { $_.CommandLine -like '*server2*server.php*' }) { exit 0 } else { exit 1 }"
if errorlevel 1 (
    echo [5/5] PHP Tick Engine ^(server2\server.php^) baslatiliyor...
    start "TK - PHP Tick Engine" /MIN /D "%ROOT%server2" "%PHP_EXE%" "%ROOT%server2\server.php"
) else (
    echo [5/5] PHP Tick Engine zaten calisiyor.
)

echo.
echo Tum servisler hazir! Tarayici aciliyor: http://index.localtest.me/
timeout /t 2 /nobreak >nul
start "" "http://index.localtest.me/"

echo.
echo Bu pencereyi kapatabilirsiniz. (Servisler arka planda calismaya devam edecektir.)
pause
