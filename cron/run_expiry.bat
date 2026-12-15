@echo off
echo Menjalankan SANTAP+ Expiry...
echo.

if exist "C:\xamppp\php\php.exe" (
    "C:\xamppp\php\php.exe" "%~dp0expire_foods.php"
) else if exist "C:\xampp\php\php.exe" (
    "C:\xampp\php\php.exe" "%~dp0expire_foods.php"
) else (
    php "%~dp0expire_foods.php"
)

echo.
echo Proses selesai.
pause
