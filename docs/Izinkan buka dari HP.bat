@echo off
chcp 65001 >nul
title PeakLab - Izinkan dibuka dari HP

net session >nul 2>&1
if errorlevel 1 (
    echo  Meminta izin administrator. Klik "Yes" di jendela yang muncul.
    powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
    exit /b
)

set "PHPEXE=%~dp0php\php.exe"
if not exist "%PHPEXE%" (
    echo.
    echo  File ini harus ada di folder PeakLab-Demo, satu folder dengan "Jalankan PeakLab.bat".
    echo.
    pause
    exit /b 1
)

echo.
echo  Membuka izin firewall untuk PeakLab...
netsh advfirewall firewall delete rule name=all program="%PHPEXE%" >nul 2>&1
netsh advfirewall firewall delete rule name="PeakLab Demo" >nul 2>&1
netsh advfirewall firewall add rule name="PeakLab Demo" dir=in action=allow program="%PHPEXE%" profile=any enable=yes >nul
netsh advfirewall firewall add rule name="PeakLab Demo" dir=in action=allow protocol=TCP localport=8765 profile=any enable=yes >nul
if errorlevel 1 (
    echo  Gagal membuka izin. Foto layar ini dan kirim ke pembuat aplikasi.
    pause
    exit /b 1
)

echo.
echo  ============================================================
echo   Selesai. PeakLab sekarang boleh dibuka dari HP.
echo.
echo   Langkah berikutnya:
echo   1. Pastikan laptop tersambung ke hotspot HP.
echo   2. Tutup jendela hitam PeakLab kalau masih terbuka,
echo      lalu klik dua kali "Jalankan PeakLab.bat" lagi.
echo   3. Di HP, ketik alamat "Buka dari HP" dari jendela hitam.
echo.
echo   Alamat laptop ini sekarang:
for /f "tokens=2 delims=:" %%a in ('ipconfig ^| findstr /c:"IPv4"') do for /f "tokens=1" %%b in ("%%a") do echo     http://%%b:8765
echo  ============================================================
echo.
pause
