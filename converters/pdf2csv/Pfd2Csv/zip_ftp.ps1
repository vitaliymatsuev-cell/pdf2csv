param(
    [string]$Source = "",
    [string]$ZipName = "Pfd2Csv.zip",
    [string]$FtpHost = "maksto.ucoz.ua",
    [string]$FtpUser = "amaksto",
    [string]$FtpPass = "adminn",
    [string]$FtpDir = "uploads",
    [long]$PartSize = 25000000,
    [switch]$NoUpload
)

$ErrorActionPreference = "Stop"

if ($Source -eq "") { $Source = Join-Path $PSScriptRoot "bin\Release\net8.0-windows" }
if (!(Test-Path -LiteralPath $Source)) { Write-Host "ERROR: source not found: $Source"; exit 1 }

$zip = Join-Path $PSScriptRoot $ZipName

Remove-Item -LiteralPath $zip -Force -ErrorAction SilentlyContinue
Get-ChildItem -LiteralPath $PSScriptRoot -File |
    Where-Object { $_.Name -like "$ZipName.*" -and $_.Name -match '\.\d{3}$' } |
    Remove-Item -Force

$items = Get-ChildItem -LiteralPath $Source
if ($items.Count -eq 0) { Write-Host "ERROR: source folder is empty: $Source"; exit 1 }

& tar.exe -a -c -f $zip -C $Source @($items | ForEach-Object Name)
if ($LASTEXITCODE -ne 0) { Write-Host "ERROR: tar zip failed (exit $LASTEXITCODE)"; exit 1 }

$len = (Get-Item -LiteralPath $zip).Length
Write-Host "ZIP: $ZipName ($len bytes)"

$parts = New-Object System.Collections.Generic.List[string]
if ($len -le $PartSize) {
    [void]$parts.Add($zip)
    Write-Host "Single file (fits $PartSize bytes limit)"
} else {
    $buffer = New-Object byte[] $PartSize
    $in = [System.IO.File]::OpenRead($zip)
    try {
        $n = 1
        while ($true) {
            $read = $in.Read($buffer, 0, $PartSize)
            if ($read -le 0) { break }
            $part = "{0}.{1:D3}" -f $zip, $n
            $out = [System.IO.File]::Create($part)
            try { $out.Write($buffer, 0, $read) } finally { $out.Dispose() }
            [void]$parts.Add($part)
            $n++
        }
    } finally {
        $in.Dispose()
    }
    Write-Host "Split into $($parts.Count) parts, max $PartSize bytes each"
}

if ($NoUpload) { exit 0 }

$url = "ftp://$FtpHost/$FtpDir/"
foreach ($p in $parts) {
    $name = [System.IO.Path]::GetFileName($p)
    Write-Host "Uploading $name ..."
    & curl.exe --fail --show-error --silent --connect-timeout 20 -T $p --user "${FtpUser}:${FtpPass}" $url
    if ($LASTEXITCODE -ne 0) {
        Write-Host "ERROR: upload failed for $name (curl exit $LASTEXITCODE)"
        exit 1
    }
}
Write-Host "OK: $($parts.Count) file(s) uploaded to $FtpHost/$FtpDir"
exit 0
