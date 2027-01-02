@echo off
setlocal

rem Put this file in your Laravel project root (next to "artisan")
cd /d "%~dp0"

set "LARAGON=C:\laragon\laragon.exe"

if not exist artisan (
    echo ERROR: artisan not found. Move this file into your Laravel project folder.
    pause
    exit /b 1
)

where php >nul 2>&1 || (echo ERROR: php is not on PATH. & pause & exit /b 1)
where npm >nul 2>&1 || (echo ERROR: npm is not on PATH. & pause & exit /b 1)
where tailscale >nul 2>&1 || (echo ERROR: tailscale is not on PATH. & pause & exit /b 1)

echo [1/5] Starting Laragon...
if exist "%LARAGON%" (
    start "" "%LARAGON%"
) else (
    echo WARNING: Laragon not found at %LARAGON%
)
rem Give MySQL time to come up
timeout /t 8 /nobreak >nul

echo [2/5] Building assets...
call npm run build
if errorlevel 1 (
    echo ERROR: npm run build failed.
    pause
    exit /b 1
)

echo [3/5] Starting Laravel server...
start "Laravel Serve" cmd /k php artisan serve --port=8000

echo [4/5] Starting Reverb...
start "Reverb" cmd /k php artisan reverb:start

echo [5/5] Starting Tailscale Funnel...
if exist "%ProgramFiles%\Tailscale\tailscale-ipn.exe" start "" "%ProgramFiles%\Tailscale\tailscale-ipn.exe"
timeout /t 3 /nobreak >nul
tailscale up
if errorlevel 1 (
    echo ERROR: Tailscale could not connect.
    pause
    exit /b 1
)
start "Tailscale Funnel" cmd /k tailscale funnel 8000

echo.
echo All started. Close the individual windows to stop each service.
pause
