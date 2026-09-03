@echo off
title DearMenu Dev Server
cd /d "%~dp0"
php -S localhost:8000 router.php
