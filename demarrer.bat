@echo off
rem Lance l'application et la surveillance des retards (necessaire aux notifications push sous Windows).
cd /d "%~dp0"
if not defined OPENSSL_CONF set "OPENSSL_CONF=C:\php\extras\ssl\openssl.cnf"
start "InterTrack - retards" cmd /k php -d opcache.enable_cli=0 artisan schedule:work
cd public
echo Application : http://localhost:8010
php -d opcache.enable=0 -d opcache.enable_cli=0 -S 127.0.0.1:8010 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
