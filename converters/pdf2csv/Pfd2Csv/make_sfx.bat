@echo off
setlocal

rem Build a self-extracting archive (WinRAR SFX) of the app folder.
rem Usage:  make_sfx.bat [source_folder]
rem Default source: bin\Release\net8.0-windows
rem Default extraction path (SFX dialog): %USERPROFILE%\Desktop\Pfd2Csv

set "RAR=C:\Program Files\WinRAR\WinRAR.exe"
if not exist "%RAR%" set "RAR=%ProgramFiles(x86)%\WinRAR\Rar.exe"
if not exist "%RAR%" for %%I in (Rar.exe) do set "RAR=%%~$PATH:I"
if not exist "%RAR%" (
    echo ERROR: Rar.exe not found. Install WinRAR.
    exit /b 1
)

if "%~1"=="" (
    set "SRC=%~dp0bin\Release\net8.0-windows"
) else (
    set "SRC=%~f1"
)
if not exist "%SRC%\" (
    echo ERROR: source folder not found: %SRC%
    exit /b 1
)

set "OUT=%~dp0Pfd2Csv_SFX.exe"
set "COMMENT=%~dp0sfx_comment.txt"

rem SFX settings; edit this file to change the default extraction path
if not exist "%COMMENT%" (
    echo Title=Pfd2Csv>>"%COMMENT%"
    echo Path=%%USERPROFILE%%\Desktop\Pfd2Csv>>"%COMMENT%"
    >>"%COMMENT%" echo Overwrite=1
    echo ---->>"%COMMENT%"
    echo Pfd2Csv - self-extracting archive. Files are extracted to>>"%COMMENT%"
    echo %USERPROFILE%\Desktop\Pfd2Csv by default.>>"%COMMENT%"
)

if exist "%OUT%" del "%OUT%"

set "LOG=%TEMP%\pfd2csv_rar.log"
"%RAR%" a -r -ep1 -sfx -z"%COMMENT%" "%OUT%" "%SRC%\*" >"%LOG%" 2>&1
if errorlevel 1 (
    echo ERROR: archive creation failed. Rar output:
    type "%LOG%"
    exit /b 1
)

echo OK: %OUT%
echo Default extraction path: %USERPROFILE%\Desktop\Pfd2Csv

echo.
echo Creating ZIP and uploading to FTP...
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0zip_ftp.ps1" -Source "%SRC%"
if errorlevel 1 (
    echo ERROR: zip/upload failed.
    exit /b 1
)
exit /b 0
