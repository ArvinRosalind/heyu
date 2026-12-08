@echo off
chcp 65001 >nul
cd /d "%~dp0"

echo ============================================================
echo   和裕物业服务平台 启动
echo   主站            http://127.0.0.1:8801
echo   合作方联调服务  http://127.0.0.1:8802
echo ============================================================
echo.

if not exist "..\php81\php.exe" (
    echo [错误] 未找到便携 PHP：..\php81\php.exe
    pause
    exit /b 1
)

echo 正在启动主站 8801 ...
start "hyprop-main-8801" /b "..\php81\php.exe" -S 127.0.0.1:8801 -t public

echo 正在启动合作方联调服务 8802 ...
start "hyprop-bridge-8802" /b "..\php81\php.exe" -S 127.0.0.1:8802 -t "..\partner-hyprop-bridge\public"

echo.
echo 两个服务已在后台运行。
echo   主站           http://127.0.0.1:8801/index.php
echo   合作方联调服务 http://127.0.0.1:8802/index.php
echo.
echo 关闭服务：在任务管理器中结束对应的 php.exe 进程，
echo           或执行 netstat -ano ^| findstr :8801 找到 PID 后 taskkill /PID ^<PID^> /F
echo.
pause
