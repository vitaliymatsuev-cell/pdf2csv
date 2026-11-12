param(
    [string]$Source = "",
    [string]$ZipName = "Pfd2Csv_latest.zip",
    [string]$FtpHost = "maksto.ucoz.ua",
    [string]$FtpUser = "amaksto",
    [string]$FtpPass = "adminn",
    [string]$FtpDir = "uploads/Pfd2Csv",
    [switch]$NoUpload
)

$ErrorActionPreference = "Stop"
$projectRoot = $PSScriptRoot

if ($Source -eq "") { $Source = Join-Path $projectRoot "bin\Release\net8.0-windows" }
if (!(Test-Path -LiteralPath $Source)) { Write-Host "ERROR: source not found: $Source"; exit 1 }

$versionFile = Join-Path $projectRoot "version.txt"
if (!(Test-Path -LiteralPath $versionFile)) { Write-Host "ERROR: version.txt not found: $versionFile"; exit 1 }
$version = (Get-Content $versionFile -Raw).Trim([char]0xFEFF).Trim().TrimEnd("`r", "`n")
Write-Host "Version: $version"

$zip = Join-Path $projectRoot $ZipName
Remove-Item -LiteralPath $zip -Force -ErrorAction SilentlyContinue

# Pack only the runtime files (exclude stray xlsx/csv artifacts)
$items = Get-ChildItem -LiteralPath $Source -File | Where-Object {
    $_.Extension -notin @('.xlsx', '.xls', '.csv') -or $_.Name -eq 'template_ids.csv'
}
if ($items.Count -eq 0) { Write-Host "ERROR: nothing to pack in $Source"; exit 1 }

Write-Host "Packing $($items.Count) files..."
& tar.exe -a -c -f $zip -C $Source @($items | ForEach-Object Name)
if ($LASTEXITCODE -ne 0) { Write-Host "ERROR: zip failed (exit $LASTEXITCODE)"; exit 1 }
Write-Host "ZIP: $ZipName ($((Get-Item $zip).Length) bytes)"

if ($NoUpload) { exit 0 }

# Ensure remote folder exists
$baseUrl = "ftp://$FtpHost/$FtpDir"
& curl.exe --fail --silent --show-error --connect-timeout 20 --user "${FtpUser}:${FtpPass}" --ftp-create-dirs "$baseUrl/" -o NUL
if ($LASTEXITCODE -ne 0) { Write-Host "ERROR: cannot access remote folder $baseUrl"; exit 1 }

Write-Host "Uploading version.txt..."
& curl.exe --fail --show-error --silent --connect-timeout 20 -T $versionFile --user "${FtpUser}:${FtpPass}" "$baseUrl/version.txt"
if ($LASTEXITCODE -ne 0) { Write-Host "ERROR: upload failed for version.txt"; exit 1 }

Write-Host "Uploading $ZipName..."
& curl.exe --fail --show-error --silent --connect-timeout 20 -T $zip --user "${FtpUser}:${FtpPass}" "$baseUrl/$ZipName"
if ($LASTEXITCODE -ne 0) { Write-Host "ERROR: upload failed for $ZipName"; exit 1 }

Write-Host "OK: deployed v$version to ftp://$FtpHost/$FtpDir/"
exit 0

