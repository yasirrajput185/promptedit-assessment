@echo off
cd /d "e:\Yasir Career\promptedit-assessment"

:: Check if php artisan serve is running, if not start it
tasklist /fi "imagename eq php.exe" | findstr /i "php.exe" >nul
if %errorlevel% neq 0 (
    start /b php artisan serve --port=8000
)

:: Start ngrok with permanent static domain
start /b "" "C:\Users\yasir\AppData\Local\Microsoft\WinGet\Packages\Ngrok.Ngrok_Microsoft.Winget.Source_8wekyb3d8bbwe\ngrok.exe" http 8000 --url https://finless-shield-unfiled.ngrok-free.dev
