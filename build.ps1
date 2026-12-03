$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression,System.IO.Compression.FileSystem
$releases = Join-Path $PSScriptRoot 'release'
$stage = Join-Path ([System.IO.Path]::GetTempPath()) ('woopanel-build-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Force $releases,$stage | Out-Null
$selected = @('reports')
foreach ($kind in $selected) {
    $name = "woopanel-$kind"
    $source = $PSScriptRoot
    $target = Join-Path $stage $name
    New-Item -ItemType Directory $target | Out-Null
    foreach ($item in @("$name.php", 'assets', 'src', 'views')) {
        Copy-Item -LiteralPath (Join-Path $source $item) -Destination $target -Recurse
    }

    $builtZip = Join-Path $stage "$name.zip"
    $archive = [System.IO.Compression.ZipFile]::Open($builtZip, [System.IO.Compression.ZipArchiveMode]::Create)
    try {
        Get-ChildItem -LiteralPath $target -Recurse -File | ForEach-Object {
            $relative = $_.FullName.Substring($target.Length + 1).Replace('\', '/')
            [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $_.FullName, "$name/$relative",
                [System.IO.Compression.CompressionLevel]::Optimal) | Out-Null
        }
    } finally {
        $archive.Dispose()
    }

    $zip = Join-Path $releases "$name.zip"
    Copy-Item -LiteralPath $builtZip -Destination $zip -Force
    Write-Output $zip
}
