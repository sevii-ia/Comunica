Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$repoRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$pluginSource = Join-Path $repoRoot 'local\incidencias'
$stagingRoot = Join-Path $repoRoot '.package-build'
$distRoot = Join-Path $repoRoot 'dist'
$versionFile = Join-Path $pluginSource 'version.php'

if (-not (Test-Path -LiteralPath $pluginSource -PathType Container)) {
    throw "Plugin source directory not found: $pluginSource"
}

$versionText = Get-Content -LiteralPath $versionFile -Raw
$versionMatch = [regex]::Match($versionText, '\$plugin->version\s*=\s*(\d+)\s*;')
if (-not $versionMatch.Success) {
    throw "Could not read plugin version from $versionFile"
}

$version = $versionMatch.Groups[1].Value
$zipPath = Join-Path $distRoot "local_incidencias_$version.zip"

# Keep only the current installable package for this plugin in dist/.
if (Test-Path -LiteralPath $distRoot -PathType Container) {
    Get-ChildItem -LiteralPath $distRoot -Filter 'local_incidencias_*.zip' -File |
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

    $stagedPlugin = Join-Path $stagingRoot 'incidencias'
    Copy-Item -LiteralPath $pluginSource -Destination $stagedPlugin -Recurse

    if (-not (Test-Path -LiteralPath (Join-Path $stagedPlugin 'LICENSE') -PathType Leaf)) {
        throw 'Package source must contain incidencias/LICENSE'
    }

    foreach ($excludedPath in @(
        (Join-Path $stagedPlugin 'leng'),
        (Join-Path $stagedPlugin 'tests')
    )) {
        if (Test-Path -LiteralPath $excludedPath) {
            Remove-Item -LiteralPath $excludedPath -Recurse -Force
        }
    }

    Get-ChildItem -LiteralPath $stagedPlugin -Recurse -Force -File |
        Where-Object { $_.Name -match '(\.map|\.pyc)$' -or $_.Name -eq '.DS_Store' } |
        ForEach-Object { Remove-Item -LiteralPath $_.FullName -Force }

    Get-ChildItem -LiteralPath $stagedPlugin -Recurse -Force -Directory |
        Where-Object { $_.Name -eq '__pycache__' } |
        Sort-Object FullName -Descending |
        ForEach-Object { Remove-Item -LiteralPath $_.FullName -Recurse -Force }

    Get-ChildItem -LiteralPath $stagedPlugin -Recurse -Force -Directory |
        Sort-Object FullName -Descending |
        Where-Object { -not (Get-ChildItem -LiteralPath $_.FullName -Force) } |
        ForEach-Object { Remove-Item -LiteralPath $_.FullName -Force }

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
            # Add the plugin root explicitly and first. Use POSIX member paths
            # because ZIP paths are not Windows filesystem paths.
            $archive.CreateEntry('incidencias/') | Out-Null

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

    if ($entryNames.Count -eq 0 -or $entryNames[0] -ne 'incidencias/') {
        throw 'Package first entry must be incidencias/'
    }
    $fileEntries = @($entryNames | Where-Object { -not $_.EndsWith('/') })
    if (-not ($fileEntries | Where-Object { $_ -eq 'incidencias/version.php' })) {
        throw 'Package does not contain incidencias/version.php'
    }
    if (-not ($fileEntries | Where-Object { $_ -eq 'incidencias/LICENSE' })) {
        throw 'Package does not contain incidencias/LICENSE'
    }
    if ($entryNames | Where-Object { $_ -match '\\' }) {
        throw 'Package contains Windows-style ZIP member paths'
    }
    if ($entryNames | Where-Object { $_.StartsWith('incidencias/incidencias/', [System.StringComparison]::OrdinalIgnoreCase) }) {
        throw 'Package contains a nested incidencias wrapper directory'
    }
    if ($entryNames | Where-Object { $_ -notmatch '^incidencias(?:/|$)' }) {
        throw 'Package contains an unexpected wrapper directory or root file'
    }
    foreach ($forbiddenPrefix in @(
        'incidencias/leng/',
        'incidencias/tests/',
        'incidencias/.git/',
        'incidencias/.github/',
        'incidencias/speech/'
    )) {
        if ($entryNames | Where-Object { $_.StartsWith($forbiddenPrefix, [System.StringComparison]::OrdinalIgnoreCase) }) {
            throw "Package contains forbidden path: $forbiddenPrefix"
        }
    }
    if ($entryNames | Where-Object { $_ -match '(^|/)\.git|\.map$|\.pyc$|__pycache__' }) {
        throw 'Package contains generated or repository metadata files'
    }

    Write-Output "PACKAGE: $zipPath"
    Write-Output "FILES: $($fileEntries.Count)"
    Write-Output 'ZIP ROOT: incidencias/'
    Write-Output "FIRST ENTRY: $($entryNames[0])"
} finally {
    if (Test-Path -LiteralPath $stagingRoot) {
        Remove-Item -LiteralPath $stagingRoot -Recurse -Force
    }
}
