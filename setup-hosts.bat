@echo off
:: Self-elevate to Administrator
net session >nul 2>&1
if %errorLevel% neq 0 (
    echo Yonetici yetkisi isteniyor...
    powershell -Command "Start-Process '%~f0' -Verb RunAs"
    exit /b
)

set HOSTS_FILE=%WINDIR%\System32\drivers\etc\hosts

echo # Travian Kingdom Local Domains >> "%HOSTS_FILE%"
echo 127.0.0.1       t5.ph >> "%HOSTS_FILE%"
echo 127.0.0.1       kingdoms.t5.ph >> "%HOSTS_FILE%"
echo 127.0.0.1       mellon.t5.ph >> "%HOSTS_FILE%"
echo 127.0.0.1       lobby.t5.ph >> "%HOSTS_FILE%"
echo 127.0.0.1       cdn.t5.ph >> "%HOSTS_FILE%"
echo 127.0.0.1       ks1.t5.ph >> "%HOSTS_FILE%"

echo [OK] Hosts dosyasina alan adlari basariyla eklendi!
pause
