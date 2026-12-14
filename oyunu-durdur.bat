@echo off
chcp 65001 >nul
title Sancak Savaslari - Oyunu Durdur

set "MYSQLADMIN_EXE=C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqladmin.exe"

echo ==================================================
echo   Sancak Savaslari - Tum Servisler Durduruluyor
echo ==================================================
echo.

:: 1. PHP Tick Engine (server2/server.php)
echo [1/5] PHP Tick Engine ^(server2\server.php^) durduruluyor...
powershell -NoProfile -Command "Get-CimInstance Win32_Process -Filter \"Name='php.exe'\" | Where-Object { $_.CommandLine -like '*server2*server.php*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }" >nul 2>&1

:: 2. Node Lobby (Port 8082)
echo [2/5] Node Lobi Sunucusu ^(8082^) durduruluyor...
for /f "tokens=5" %%P in ('netstat -ano ^| findstr ":8082 " ^| findstr "LISTENING"') do (
    taskkill /F /PID %%P >nul 2>&1
)

:: 3. Node Chat / Push (Port 8081)
echo [3/5] Node Chat/Push Sunucusu ^(8081^) durduruluyor...
for /f "tokens=5" %%P in ('netstat -ano ^| findstr ":8081 " ^| findstr "LISTENING"') do (
    taskkill /F /PID %%P >nul 2>&1
)

:: 4. Apache 2.4
echo [4/5] Apache HTTP Sunucusu durduruluyor...
taskkill /F /IM httpd.exe >nul 2>&1

:: 5. MySQL 8.4 (once temiz kapatma, gerekirse taskkill)
echo [5/5] MySQL durduruluyor...
if exist "%MYSQLADMIN_EXE%" (
    "%MYSQLADMIN_EXE%" -u root shutdown >nul 2>&1
    timeout /t 2 /nobreak >nul
)
tasklist /FI "IMAGENAME eq mysqld.exe" 2>nul | find /I "mysqld.exe" >nul
if not errorlevel 1 (
    taskkill /F /IM mysqld.exe >nul 2>&1
)

echo.
echo Tum servisler basariyla durduruldu.
pause
