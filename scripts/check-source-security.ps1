#requires -Version 7.2
<#
Validate current source independently of export inclusion and Git ignore rules.
-TrackedOnly scans git ls-files --cached, including tracked files now ignored.
No files, Git index entries, credentials or configuration are changed.
#>
[CmdletBinding()]
param([switch] $TrackedOnly)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$root = [IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
. (Join-Path $PSScriptRoot 'source-export-policy.ps1')
$privateValues = Get-LocalSecretValues $root
$paths = @(Get-SourceInventory $root $TrackedOnly.IsPresent)
$checked = 0
foreach ($path in $paths) {
    try {
        if (-not (Test-SourceControlPath $path)) { throw 'Private or generated path is prohibited.' }
        $full = Get-VerifiedSourceFile $root $path
        $bytes = [IO.File]::ReadAllBytes($full)
        Assert-NoSecrets $path $bytes $privateValues
        Assert-SanitizedSourceException $path $bytes
        $checked++
    } catch {
        throw "Source security check failed for $path; values withheld."
    }
}
[pscustomobject]@{
    Files = $checked
    Inventory = $(if ($TrackedOnly) { 'Tracked including ignored' } else { 'Current tracked and non-ignored untracked' })
    Result = 'Passed'
}
