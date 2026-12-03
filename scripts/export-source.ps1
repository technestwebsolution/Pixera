#requires -Version 7.2
<#
Export current tracked and untracked, non-ignored source without staging or committing.
Run: pwsh -NoProfile -File scripts/export-source.ps1
Existing output is never overwritten. Extend the source allow-list only after review.
Secret scanning is defense in depth, not proof that every possible secret is absent.
#>
[CmdletBinding()]
param(
    [string] $OutputPath = 'pixera-source.zip'
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression

$root = [IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
$output = [IO.Path]::GetFullPath($OutputPath, $root)
if ([IO.Path]::GetDirectoryName($output) -ne $root -or [IO.Path]::GetExtension($output) -ne '.zip') {
    throw 'Output must be a ZIP directly inside the project root.'
}
if (Test-Path -LiteralPath $output) {
    throw 'Output already exists; choose a new output filename. No archive was overwritten.'
}

. (Join-Path $PSScriptRoot 'source-export-policy.ps1')
$privateValues = Get-LocalSecretValues $root
$paths = @(Get-SourceInventory $root)
$selected = [Collections.Generic.Dictionary[string, byte[]]]::new([StringComparer]::Ordinal)
foreach ($path in $paths) {
    if (-not (Test-ExportPath $path)) { continue }
    if (-not (Test-Path -LiteralPath (Join-Path $root $path) -PathType Leaf)) { continue }
    $full = Get-VerifiedSourceFile $root $path
    $bytes = [IO.File]::ReadAllBytes($full)
    Assert-NoSecrets $path $bytes $privateValues
    $selected.Add($path, $bytes)
}
foreach ($required in @('composer.json', 'composer.lock', 'artisan', 'docs/testing/testing-strategy.md', 'scripts/export-source.ps1', 'scripts/source-export-policy.ps1', 'scripts/check-source-security.ps1', '.github/workflows/ci.yml', '.env.example', '.env.testing.pgsql.example')) {
    if (-not $selected.ContainsKey($required)) { throw "Required source missing: $required" }
}

$temporary = Join-Path $root ('.pixera-export-' + [guid]::NewGuid().ToString('N') + '.partial')
try {
    $stream = [IO.File]::Open($temporary, [IO.FileMode]::CreateNew)
    $zip = [IO.Compression.ZipArchive]::new($stream, [IO.Compression.ZipArchiveMode]::Create)
    try {
        foreach ($path in $selected.Keys | Sort-Object) {
            $entry = $zip.CreateEntry($path, [IO.Compression.CompressionLevel]::Optimal)
            $destination = $entry.Open()
            try { $destination.Write($selected[$path], 0, $selected[$path].Length) } finally { $destination.Dispose() }
        }
        foreach ($directory in @('storage/framework/views/', 'storage/framework/sessions/', 'storage/framework/cache/data/', 'storage/app/private/', 'storage/app/public/', 'storage/logs/', 'bootstrap/cache/')) {
            [void] $zip.CreateEntry($directory)
        }
    } finally { $zip.Dispose(); $stream.Dispose() }

    $verifyStream = [IO.File]::OpenRead($temporary)
    $verify = [IO.Compression.ZipArchive]::new($verifyStream, [IO.Compression.ZipArchiveMode]::Read)
    try {
        $verified = 0
        foreach ($entry in $verify.Entries) {
            if ($entry.FullName.EndsWith('/')) { continue }
            if (-not (Test-ExportPath $entry.FullName) -or -not $selected.ContainsKey($entry.FullName)) {
                throw 'Unexpected archive member.'
            }
            $member = $entry.Open()
            $buffer = [IO.MemoryStream]::new()
            try { $member.CopyTo($buffer); $bytes = $buffer.ToArray() } finally { $member.Dispose(); $buffer.Dispose() }
            Assert-NoSecrets $entry.FullName $bytes $privateValues
            if ([Convert]::ToHexString([Security.Cryptography.SHA256]::HashData($bytes)) -ne
                [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData($selected[$entry.FullName]))) {
                throw 'Archive content verification failed.'
            }
            $verified++
        }
        if ($verified -ne $selected.Count) { throw 'Archive member count mismatch.' }
    } finally { $verify.Dispose(); $verifyStream.Dispose() }

    [IO.File]::Move($temporary, $output, $false)
    [pscustomobject]@{
        Archive = $output
        SourceFiles = $verified
        ExcludedInventoryFiles = $paths.Count - $selected.Count
        SHA256 = (Get-FileHash -LiteralPath $output -Algorithm SHA256).Hash
        ContentVerification = 'Passed'
        SecretScan = 'Passed (known local credentials and heuristic patterns; values withheld)'
    }
} finally {
    # Delete only this invocation's unpublished temporary archive, never an existing ZIP.
    if (Test-Path -LiteralPath $temporary) { Remove-Item -LiteralPath $temporary }
}
