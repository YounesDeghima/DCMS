@echo off
setlocal
cd /d "%~dp0"

rem === Change these if installed elsewhere ===
set "XAMPP=C:\xampp"
set "LARAGON=C:\laragon"

rem --- Try XAMPP ---
set "STACK=%XAMPP%"
set "APACHE=%XAMPP%\apache"
set "MYSQL=%XAMPP%\mysql"
set "MYINI=%XAMPP%\mysql\bin\my.ini"
set "PHPDIR=%XAMPP%\php"
call :start_stack
if not errorlevel 1 goto started

rem --- Fall back to Laragon (last version folder wins) ---
set "STACK=%LARAGON%"
set "APACHE="
set "MYSQL="
set "PHPDIR="
for /d %%D in ("%LARAGON%\bin\apache\*") do set "APACHE=%%D"
for /d %%D in ("%LARAGON%\bin\mysql\*") do set "MYSQL=%%D"
for /d %%D in ("%LARAGON%\bin\php\*") do set "PHPDIR=%%D"
set "MYINI=%MYSQL%\my.ini"
call :start_stack
if not errorlevel 1 goto started

echo Server did not start: neither XAMPP nor Laragon could be started.
pause
exit /b 1

:started
rem Use the stack's PHP if none is on PATH
where php >nul 2>&1 || set "PATH=%PHPDIR%;%PATH%"

call :open_window "npm run dev" PID_VITE
call :open_window "php artisan reverb:start" PID_REVERB
call :open_window "php artisan serve" PID_SERVE

echo.
set /p "=Running. Press Enter to stop everything..."

for %%P in (%PID_VITE% %PID_REVERB% %PID_SERVE%) do taskkill /PID %%P /T /F >nul 2>&1
call :stop_stack
exit /b 0


:start_stack
if not exist "%APACHE%\bin\httpd.exe" exit /b 1
if not exist "%MYSQL%\bin\mysqld.exe" exit /b 1
powershell -NoProfile -Command "Start-Process -WindowStyle Hidden -WorkingDirectory $env:STACK -FilePath ($env:APACHE + '\bin\httpd.exe') -ArgumentList ('-d \"' + $env:APACHE + '\"')" >nul 2>&1
powershell -NoProfile -Command "Start-Process -WindowStyle Hidden -WorkingDirectory $env:STACK -FilePath ($env:MYSQL + '\bin\mysqld.exe') -ArgumentList ('--defaults-file=\"' + $env:MYINI + '\"'), '--standalone'" >nul 2>&1
timeout /t 4 /nobreak >nul
powershell -NoProfile -Command "$p = Get-Process httpd,mysqld -ErrorAction SilentlyContinue | Where-Object { $_.Path -like ($env:STACK + '\*') }; if (($p.Name -contains 'httpd') -and ($p.Name -contains 'mysqld')) { exit 0 } else { exit 1 }"
if not errorlevel 1 exit /b 0
rem Clean up a half-started stack before trying the next one
call :stop_stack
exit /b 1


:stop_stack
rem Clean MySQL shutdown first (works for root with no password)
if exist "%MYSQL%\bin\mysqladmin.exe" "%MYSQL%\bin\mysqladmin.exe" --defaults-file="%MYINI%" -u root --connect-timeout=3 shutdown >nul 2>&1
timeout /t 3 /nobreak >nul
powershell -NoProfile -Command "Get-Process httpd,mysqld -ErrorAction SilentlyContinue | Where-Object { $_.Path -like ($env:STACK + '\*') } | Stop-Process -Force -ErrorAction SilentlyContinue"
exit /b 0


:open_window
set "CMDLINE=%~1"
for /f "usebackq" %%P in (`powershell -NoProfile -Command "(Start-Process cmd.exe -ArgumentList ('/k ' + $env:CMDLINE) -WorkingDirectory $PWD.Path -PassThru).Id"`) do set "%~2=%%P"
exit /b 0
