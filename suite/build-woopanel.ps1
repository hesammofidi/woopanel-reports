param(
    [Parameter(Mandatory)][string]$Php82,
    [Parameter(Mandatory)][string]$PhpBuild,
    [Parameter(Mandatory)][string]$Composer,
    [Parameter(Mandatory)][string]$Scoper,
    [string]$ReportsSource = (Join-Path $PSScriptRoot 'woopanel-reports')
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression,System.IO.Compression.FileSystem
$stage = Join-Path ([System.IO.Path]::GetTempPath()) ('woopanel-suite-' + [guid]::NewGuid().ToString('N'))
$plugin = Join-Path $stage 'woopanel'
$modules = Join-Path $plugin 'modules'
$releases = Join-Path $PSScriptRoot 'release'
New-Item -ItemType Directory -Force $modules,$releases | Out-Null
foreach ($file in @('woopanel.php','src','assets','views')) {
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot "woopanel/$file") -Destination $plugin -Recurse
}
& (Join-Path $PSScriptRoot 'build.ps1') -Php82 $Php82 -PhpBuild $PhpBuild -Composer $Composer -Scoper $Scoper -Destination $stage -ReportsSource $ReportsSource | Out-Null
foreach ($module in @('woopanel-invoices','woopanel-reports')) {
    [System.IO.Compression.ZipFile]::ExtractToDirectory((Join-Path $stage "$module.zip"), $modules)
    Remove-Item -LiteralPath (Join-Path $modules "$module/$module.php")
}
Copy-Item -LiteralPath (Join-Path $modules 'woopanel-reports/views/date-field.php') -Destination (Join-Path $modules 'woopanel-invoices/views')
Copy-Item -LiteralPath (Join-Path $modules 'woopanel-reports/assets/persian-calendar.js') -Destination (Join-Path $modules 'woopanel-invoices/assets')

$stagedZip = Join-Path $stage 'woopanel.zip'
$archive = [System.IO.Compression.ZipFile]::Open($stagedZip, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    Get-ChildItem -LiteralPath $plugin -Recurse -File | ForEach-Object {
        $relative = $_.FullName.Substring($plugin.Length + 1).Replace('\', '/')
        [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $_.FullName, "woopanel/$relative",
            [System.IO.Compression.CompressionLevel]::Optimal) | Out-Null
    }
} finally {
    $archive.Dispose()
}
$zip = Join-Path $releases 'woopanel.zip'
Copy-Item -LiteralPath $stagedZip -Destination $zip -Force
Write-Output $zip
