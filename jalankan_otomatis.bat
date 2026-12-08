@echo off
setlocal EnableExtensions EnableDelayedExpansion
title GLUCAST - Prediksi Glikemik ^& Pemantauan Klinis
pushd "%~dp0"

set "APP_DIR=%CD%"
set "API_PORT=8000"
set "WEB_PORT=8080"
set "WEB_URL=http://localhost:%WEB_PORT%/login.php"

echo ================================================================
echo   GLUCAST - Prediksi Glikemik ^& Pemantauan Klinis
echo   Menyiapkan server AI dan server web secara otomatis...
echo ================================================================
echo.

REM ================= 1. CARI PYTHON =================
set "PY="
call :find_python
if not defined PY goto :err_no_python
echo [1/5] Python  : %PY%

REM ================= 2. CARI PHP ====================
set "PHP="
call :find_php
if not defined PHP goto :err_no_php
echo [2/5] PHP     : %PHP%

"%PY%" -c "import uvicorn, fastapi, shap" >nul 2>&1
if errorlevel 1 goto :err_no_lib

REM ================= 3. BERSIHKAN PORT ==============
echo [3/5] Memeriksa port %WEB_PORT% dan %API_PORT%...
call :free_port %WEB_PORT% "Web"
if errorlevel 1 goto :err_cancel
call :free_port %API_PORT% "AI"
if errorlevel 1 goto :err_cancel

REM ================= 4. JALANKAN SERVER =============
echo [4/5] Menjalankan Server AI (FastAPI) dan Server Web (PHP)...
start "GLUCAST AI Server" /min /D "%APP_DIR%" "%PY%" -m uvicorn api:app --host 127.0.0.1 --port %API_PORT%
start "GLUCAST Web Server" /min /D "%APP_DIR%" "%PHP%" -S localhost:%WEB_PORT% -t web

REM ================= 5. TUNGGU SIAP + BUKA WEB ======
echo [5/5] Menunggu server web siap...
call :wait_port %WEB_PORT% 45
if errorlevel 1 goto :err_web
echo.

echo       Menunggu server AI memuat model (10-60 detik)...
call :wait_port %API_PORT% 180
echo.
if errorlevel 1 (
    echo       [PERINGATAN] Server AI belum merespons.
    echo                   Web tetap dibuka, tetapi data pasien bisa kosong.
    echo                   Cek jendela "GLUCAST AI Server" di taskbar.
) else (
    echo       Server AI siap.
)
echo.

echo Membuka browser: %WEB_URL%
start "" "%WEB_URL%"
ping -n 3 127.0.0.1 >nul

call :check_model
if /i "%MODEL_OK%"=="False" (
    echo ----------------------------------------------------------------
    echo  [PENTING] TensorFlow gagal memuat model LSTM.
    echo  Prediksi dan SHAP DINONAKTIFKAN sampai model berhasil dimuat.
    echo  Aplikasi tidak memakai prediksi cadangan/acak.
    echo  Penyebab umum: "Smart App Control" Windows memblokir DLL TensorFlow.
    echo  Solusi: Windows Security - App dan browser control -
    echo          Smart App Control - matikan - jalankan ulang file ini.
    echo ----------------------------------------------------------------
)

echo.
echo ================================================================
echo   GLUCAST SUDAH BERJALAN DI LAPTOP ANDA
echo ================================================================
echo   Web    : %WEB_URL%
echo   API    : http://127.0.0.1:%API_PORT%
echo.
echo   Server berjalan di 2 jendela kecil ^(minimize^) di taskbar:
echo     - "GLUCAST AI Server"   ^(jangan ditutup^)
echo     - "GLUCAST Web Server"  ^(jangan ditutup^)
echo   Untuk mematikan semuanya: tutup kedua jendela tersebut.
echo.
echo ----------------------------------------------------------------
echo   INGIN DIBAGIKAN KE JURI / HP LAIN? Buka CMD baru lalu:
echo     1^) ssh -R 80:localhost:%WEB_PORT% nokey@localhost.run
echo     2^) npx localtunnel --port %WEB_PORT%
echo     3^) cloudflared tunnel --url http://localhost:%WEB_PORT%
echo ----------------------------------------------------------------
echo.
echo Tekan tombol apa saja untuk menutup jendela ini.
echo ^(Web tetap terbuka; jendela server tetap berjalan.^)
pause >nul
popd
exit /b 0


REM ================= SUBROUTINE =====================
:find_python
for /f "delims=" %%P in ('where python 2^>nul') do (
    if not defined PY (
        "%%P" -c "import sys" >nul 2>&1 && set "PY=%%P"
    )
)
if defined PY exit /b
for %%D in (
    "%LOCALAPPDATA%\Programs\Python\Python312\python.exe"
    "%LOCALAPPDATA%\Programs\Python\Python311\python.exe"
    "%APP_DIR%\.venv\Scripts\python.exe"
    "%ProgramFiles%\Python312\python.exe"
    "%ProgramFiles%\Python311\python.exe"
) do (
    if not defined PY if exist "%%~D" (
        "%%~D" -c "import sys" >nul 2>&1 && set "PY=%%~D"
    )
)
exit /b

:find_php
for /f "delims=" %%P in ('where php 2^>nul') do (
    if not defined PHP (
        "%%P" -v >nul 2>&1 && set "PHP=%%P"
    )
)
if defined PHP exit /b
for %%D in (
    "C:\xampp\php\php.exe"
    "C:\laragon\bin\php\php.exe"
    "C:\php\php.exe"
    "C:\tools\php\php.exe"
) do (
    if not defined PHP if exist "%%~D" set "PHP=%%~D"
)
if defined PHP exit /b
for /d %%D in ("C:\laragon\bin\php\php-*") do (
    if not defined PHP if exist "%%~fD\php.exe" set "PHP=%%~fD\php.exe"
)
exit /b

:free_port
set "FP_PORT=%~1"
set "PORT_PID="
for /f "tokens=5" %%A in ('netstat -ano ^| findstr /C:":%FP_PORT% " ^| findstr /C:"LISTENING"') do set "PORT_PID=%%A"
if not defined PORT_PID exit /b 0
set "FP_NAME=proses lain"
for /f "tokens=1 delims=," %%N in ('tasklist /FI "PID eq !PORT_PID!" /FO CSV /NH 2^>nul') do set "FP_NAME=%%~N"
if /i "!FP_NAME!"=="php.exe" goto :fp_kill
if /i "!FP_NAME!"=="python.exe" goto :fp_kill
if /i "!FP_NAME!"=="pythonw.exe" goto :fp_kill
echo       Port %FP_PORT% masih dipakai oleh "!FP_NAME!".
choice /c YN /n /m "      Matikan proses itu lalu lanjutkan? [Y/N] "
if errorlevel 2 exit /b 1
:fp_kill
taskkill /F /T /PID !PORT_PID! >nul 2>&1
ping -n 2 127.0.0.1 >nul
exit /b 0

:port_open
for /f "tokens=*" %%A in ('netstat -ano ^| findstr /C:":%~1 " ^| findstr /C:"LISTENING"') do exit /b 0
exit /b 1

:wait_port
set /a WP_TRIES=0
:wp_loop
call :port_open %~1
if not errorlevel 1 exit /b 0
set /a WP_TRIES+=1
if !WP_TRIES! GEQ %~2 exit /b 1
<nul set /p "=."
ping -n 2 127.0.0.1 >nul
goto :wp_loop

:check_model
set "MODEL_OK=unknown"
for /f "delims=" %%R in ('powershell -NoProfile -Command "try { (Invoke-RestMethod -Uri 'http://127.0.0.1:%API_PORT%/' -TimeoutSec 5).model_loaded } catch { 'unknown' }"') do set "MODEL_OK=%%R"
exit /b


REM ================= PESAN GAGAL ====================
:err_no_python
echo.
echo [GAGAL] Python tidak ditemukan di komputer ini.
echo         Install Python 3.12 dari https://www.python.org/downloads/
echo         dan centang "Add python.exe to PATH" saat instalasi.
echo.
pause
popd
exit /b 1

:err_no_php
echo.
echo [GAGAL] PHP tidak ditemukan di komputer ini.
echo         Install PHP dari https://windows.php.net/download/ lalu
echo         tambahkan folder PHP ke PATH Windows.
echo.
pause
popd
exit /b 1

:err_no_lib
echo.
echo [GAGAL] Library Python (uvicorn/fastapi/shap) belum terpasang.
echo         Jalankan perintah berikut, lalu buka file ini lagi:
echo.
echo         "%PY%" -m pip install -r requirements-hf.txt
echo.
echo         Atau minimal:
echo         "%PY%" -m pip install uvicorn fastapi shap tensorflow pandas numpy scikit-learn joblib
echo.
pause
popd
exit /b 1

:err_cancel
echo.
echo Dibatalkan. Tutup aplikasi yang memakai port tersebut lalu coba lagi.
echo.
pause
popd
exit /b 1

:err_web
echo.
echo [GAGAL] Server web (PHP) tidak mau menyala di port %WEB_PORT%.
echo         Coba jalankan manual untuk melihat pesan errornya:
echo         "%PHP%" -S localhost:%WEB_PORT% -t web
echo.
pause
popd
exit /b 1
