param(
    [string]$ProjectPath = "C:\WWW_OSPanel\domains\parser.hola\converters\pdf2csv\Pfd2Csv\Pfd2Csv.csproj",
    [string]$Config = "Release",
    [switch]$Deploy
)

$versionFile = "C:\WWW_OSPanel\domains\parser.hola\converters\pdf2csv\Pfd2Csv\version.txt"

# Read current version
$currentVersion = Get-Content $versionFile -Raw -ErrorAction Stop
$currentVersion = $currentVersion.Trim().TrimEnd("`r", "`n")
Write-Host "Current version: '$currentVersion'"

# Build
Write-Host "Building project..."
$buildResult = dotnet build $ProjectPath -c $Config --nologo -v q

if ($LASTEXITCODE -ne 0) {
    Write-Error "Build failed!"
    exit 1
}

Write-Host "Build successful!"

# Increment version (0.001 increment)
$versionParts = $currentVersion.Split('.')
if ($versionParts.Length -eq 3) {
    $major = [int]$versionParts[0]
    $minor = [int]$versionParts[1]
    $patch = [int]$versionParts[2]

    $patch += 1
    if ($patch -ge 1000) {
        $patch = 0
        $minor += 1
        if ($minor -ge 1000) {
            $minor = 0
            $major += 1
        }
    }

    $newVersion = "{0}.{1}.{2:D3}" -f $major, $minor, $patch
} else {
    Write-Error "Invalid version format: $currentVersion"
    exit 1
}

# Write new version
[IO.File]::WriteAllText($versionFile, $newVersion, (New-Object Text.UTF8Encoding($false)))
Write-Host "New version: $newVersion"

# Copy version.txt to output directory
$outputDir = "C:\WWW_OSPanel\domains\parser.hola\converters\pdf2csv\Pfd2Csv\bin\Release\net8.0-windows"
Copy-Item $versionFile -Destination $outputDir -Force

Write-Host "Version updated and copied to output directory."

# Optional: deploy update package to FTP
if ($Deploy) {
    Write-Host ""
    Write-Host "Deploying to FTP..."
    & powershell -NoProfile -ExecutionPolicy Bypass -File "$PSScriptRoot\deploy_update.ps1"
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Deploy failed!"
        exit 1
    }
}
