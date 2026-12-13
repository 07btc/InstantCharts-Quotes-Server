# instantcharts_build_release.ps1
#
# Packages the project into the installer archive distributed from the website.
#
#   .\instantcharts_build_release.ps1
#
# Output:
#   C:\www\downloads\server\instantcharts-quote-server.zip         (served as /downloads/server/...)
#
# Excluded from the archive: git metadata, runtime logs and client state, the .xpo
# price history, previous downloads, and any file that carries credentials.

param(
    [string]$RepoRoot = 'C:\ic',
    [string]$SiteRoot = 'C:\www\instantcharts',
    [string]$SiteDir  = 'C:\www\instantcharts\downloads',
    [string]$DocRoot  = 'C:\www',
    [string]$LegacyDir = 'C:\www\downloads\server'
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem

$excludeTop  = @('.git', 'instantcharts_12c297ea', 'instantcharts_xpo', 'downloads', '.github')
$excludeName = @('root-password.txt')
$zipName     = 'instantcharts-quote-server.zip'

$files = Get-ChildItem $RepoRoot -Recurse -File -Force | Where-Object {
    $rel = $_.FullName.Substring($RepoRoot.Length + 1).Replace('\', '/')
    $top = ($rel -split '/')[0]
    if ($excludeTop -contains $top) { return $false }
    if ($excludeName -contains $_.Name) { return $false }
    if ($rel -match '\.log$') { return $false }
    if ($rel -match '^instantcharts_12c297ea/') { return $false }
    if ($rel -match '07btc_com_(quotes|clients|service)') { return $false }
    if ($_.Extension -eq '.zip') { return $false }
    return $true
}

function New-Archive([string]$Path) {
    $parent = Split-Path $Path -Parent
    if (-not (Test-Path $parent)) { New-Item -ItemType Directory -Path $parent -Force | Out-Null }
    if (Test-Path $Path) { Remove-Item $Path -Force }
    $zip = [System.IO.Compression.ZipFile]::Open($Path, 'Create')
    try {
        foreach ($f in $files) {
            $rel = $f.FullName.Substring($RepoRoot.Length + 1).Replace('\', '/')
            [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $f.FullName, $rel, 'Optimal') | Out-Null
        }
        # keep the runtime directory in the tree, but without logs or client state
        $null = $zip.CreateEntry('instantcharts_12c297ea/', [System.IO.Compression.CompressionLevel]::NoCompression)
    } finally {
        $zip.Dispose()
    }
    $item = Get-Item $Path
    '{0}  {1} bytes  {2} files' -f $item.FullName, $item.Length, $files.Count
}

New-Archive (Join-Path $LegacyDir $zipName)

Write-Host ''
Write-Host 'Served as:'
Write-Host '  http://127.0.0.1/downloads/server/instantcharts-quote-server.zip'

