Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$repoRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$pluginSource = Join-Path $repoRoot 'blocks\comunicaplus_checkin'
$stagingRoot = Join-Path $repoRoot '.package-build-block'
$distRoot = Join-Path $repoRoot 'dist'
$versionFile = Join-Path $pluginSource 'version.php'

if (-not (Test-Path -LiteralPath $pluginSource -PathType Container)) {
    throw "Block source directory not found: $pluginSource"
}

$versionText = Get-Content -LiteralPath $versionFile -Raw
$versionMatch = [regex]::Match($versionText, '\$plugin->version\s*=\s*(\d+)\s*;')
if (-not $versionMatch.Success) {
    throw "Could not read block version from $versionFile"
}

$version = $versionMatch.Groups[1].Value
$zipPath = Join-Path $distRoot "block_comunicaplus_checkin_$version.zip"

# Keep only the current installable package for this block in dist/.
if (Test-Path -LiteralPath $distRoot -PathType Container) {
    Get-ChildItem -LiteralPath $distRoot -Filter 'block_comunicaplus_checkin_*.zip' -File |
        Remove-Item -Force
}

try {
    if (Test-Path -LiteralPath $stagingRoot) {
        Remove-Item -LiteralPath $stagingRoot -Recurse -Force
    }
    New-Item -ItemType Directory -Path $stagingRoot -Force | Out-Null
    New-Item -ItemType Directory -Path $distRoot -Force | Out-Null

    if (Test-Path -LiteralPath $zipPath) {
        Remove-Item -LiteralPath $zipPath -Force
    }

    $stagedPlugin = Join-Path $stagingRoot 'comunicaplus_checkin'
    Copy-Item -LiteralPath $pluginSource -Destination $stagedPlugin -Recurse

    if (-not (Test-Path -LiteralPath (Join-Path $stagedPlugin 'LICENSE') -PathType Leaf)) {
        throw 'Package source must contain comunicaplus_checkin/LICENSE'
    }

    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zipStream = [System.IO.File]::Open(
        $zipPath,
        [System.IO.FileMode]::CreateNew,
        [System.IO.FileAccess]::ReadWrite,
        [System.IO.FileShare]::None
    )
    try {
        $archive = [System.IO.Compression.ZipArchive]::new(
            $zipStream,
            [System.IO.Compression.ZipArchiveMode]::Create,
            $false
        )
        try {
            $archive.CreateEntry('comunicaplus_checkin/') | Out-Null

            $directories = @(Get-ChildItem -LiteralPath $stagedPlugin -Recurse -Force -Directory |
                Sort-Object FullName)
            foreach ($directory in $directories) {
                $relative = $directory.FullName.Substring($stagingRoot.Length).TrimStart('\', '/') -replace '\\', '/'
                if (-not $relative.EndsWith('/')) {
                    $relative += '/'
                }
                $archive.CreateEntry($relative) | Out-Null
            }

            $files = @(Get-ChildItem -LiteralPath $stagedPlugin -Recurse -Force -File |
                Sort-Object FullName)
            foreach ($file in $files) {
                $relative = $file.FullName.Substring($stagingRoot.Length).TrimStart('\', '/') -replace '\\', '/'
                $entry = $archive.CreateEntry($relative, [System.IO.Compression.CompressionLevel]::Optimal)
                $sourceStream = [System.IO.File]::OpenRead($file.FullName)
                $entryStream = $entry.Open()
                try {
                    $sourceStream.CopyTo($entryStream)
                } finally {
                    $entryStream.Dispose()
                    $sourceStream.Dispose()
                }
            }
        } finally {
            $archive.Dispose()
        }
    } finally {
        $zipStream.Dispose()
    }

    $archive = [System.IO.Compression.ZipFile]::OpenRead($zipPath)
    try {
        $entryNames = @($archive.Entries | ForEach-Object { $_.FullName })
    } finally {
        $archive.Dispose()
    }

    if ($entryNames.Count -eq 0 -or $entryNames[0] -ne 'comunicaplus_checkin/') {
        throw 'Package first entry must be comunicaplus_checkin/'
    }
    if (-not ($entryNames | Where-Object { $_ -eq 'comunicaplus_checkin/version.php' })) {
        throw 'Package does not contain comunicaplus_checkin/version.php'
    }
    if (-not ($entryNames | Where-Object { $_ -eq 'comunicaplus_checkin/LICENSE' })) {
        throw 'Package does not contain comunicaplus_checkin/LICENSE'
    }
    if ($entryNames | Where-Object { $_ -match '\\' }) {
        throw 'Package contains Windows-style ZIP member paths'
    }
    if ($entryNames | Where-Object { $_ -notmatch '^comunicaplus_checkin(?:/|$)' }) {
        throw 'Package contains an unexpected wrapper directory or root file'
    }

    $fileEntries = @($entryNames | Where-Object { -not $_.EndsWith('/') })
    Write-Output "PACKAGE: $zipPath"
    Write-Output "FILES: $($fileEntries.Count)"
    Write-Output 'ZIP ROOT: comunicaplus_checkin/'
    Write-Output "FIRST ENTRY: $($entryNames[0])"
} finally {
    if (Test-Path -LiteralPath $stagingRoot) {
        Remove-Item -LiteralPath $stagingRoot -Recurse -Force
    }
}
