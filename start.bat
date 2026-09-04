@echo off
title DearMenu - Restaurant Menu Builder
color 0A

:: Change to the public directory (web root)
cd /d "%~dp0public"

echo ============================================
echo    DearMenu - Restaurant Menu Builder
echo ============================================
echo.
echo  Server:  http://localhost:8000
echo  Login:   demo@dearmenu.com / password123
echo.
echo  Press Ctrl+C to stop
echo ============================================
echo.

php -S localhost:8000 index.php
