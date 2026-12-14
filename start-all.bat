@ECHO off
cd /d "%~dp0"
echo ============================================
echo   Starting Travian Kingdoms Services...
echo ============================================

start "Travian - Game Socket Server (Port 8081)" node server/app2.js
start "Travian - Lobby Socket Server (Port 8082)" node server_lobby/app.js
start "Travian - Game Tick Engine" "C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe" server2/server.php

echo [OK] Socket servers and game engine launched in background windows.
pause
