#requires -Version 7.2
<#
Default mode only reports the plan. Apply and Rollback require explicit owner approval.
No archive contents or credentials are read into output. No files are deleted.
#>
[CmdletBinding()]
param([ValidateSet('Plan', 'Apply', 'Rollback')] [string] $Mode = 'Plan')

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
if (-not $IsWindows) { throw 'This ACL plan requires Windows.' }
$project = [IO.Path]::GetFullPath((Split-Path -Parent $PSScriptRoot))
$environment = Join-Path $project '.env'
$source = Join-Path $project 'storix.zip'
$quarantineBase = 'C:\Users\Admin\PixeraQuarantine'
$quarantine = Join-Path $quarantineBase '2026-11-25'
$destination = Join-Path $quarantine 'storix.zip'
$record = Join-Path $quarantine 'acl-rollback.json'
$ownerSid = [Security.Principal.WindowsIdentity]::GetCurrent().User.Value
$systemSid = 'S-1-5-18'
if ($ownerSid -ne 'S-1-5-21-299705543-1986034630-2863444974-1001') { throw 'Run only as the reviewed Admin account; do not substitute a different identity.' }
if ($project -ne 'D:\Technest web solution\Storix' -or $destination.StartsWith($project, [StringComparison]::OrdinalIgnoreCase)) {
    throw 'Unexpected project or quarantine location; review before proceeding.'
}

function Set-RestrictedAcl([string] $Path, [bool] $Directory = $false) {
    $acl = if ($Directory) { [Security.AccessControl.DirectorySecurity]::new() } else { [Security.AccessControl.FileSecurity]::new() }
    $acl.SetAccessRuleProtection($true, $false)
    $acl.SetOwner([Security.Principal.SecurityIdentifier]::new($ownerSid))
    foreach ($sid in @($ownerSid, $systemSid)) {
        $identity = [Security.Principal.SecurityIdentifier]::new($sid)
        $rule = if ($Directory) {
            [Security.AccessControl.FileSystemAccessRule]::new($identity, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow')
        } else {
            [Security.AccessControl.FileSystemAccessRule]::new($identity, 'FullControl', 'Allow')
        }
        $acl.AddAccessRule($rule)
    }
    Set-Acl -LiteralPath $Path -AclObject $acl
}

function Assert-RestrictedAcl([string] $Path) {
    $acl = Get-Acl -LiteralPath $Path
    $principals = @($acl.Access | ForEach-Object { $_.IdentityReference.Translate([Security.Principal.SecurityIdentifier]).Value } | Sort-Object)
    $expected = @($ownerSid, $systemSid) | Sort-Object
    if (-not $acl.AreAccessRulesProtected -or ($principals -join ',') -ne ($expected -join ',')) {
        throw 'Restricted ACL verification failed; stop and inspect the rollback record.'
    }
    foreach ($rule in $acl.Access) {
        if ($rule.IsInherited -or $rule.AccessControlType -ne 'Allow' -or $rule.FileSystemRights -ne [Security.AccessControl.FileSystemRights]::FullControl) {
            throw 'Unexpected restricted ACL rights.'
        }
    }
}

if ($Mode -eq 'Plan') {
    [pscustomobject]@{
        Mode = 'Plan only; no ACL or filesystem changes'
        Environment = $environment
        ArchiveSource = $source
        ArchiveDestination = $destination
        RollbackRecord = $record
        AllowedPrincipals = @($ownerSid, $systemSid)
        Rights = 'FullControl; explicit Allow only; inheritance disabled'
        DirectoryInheritance = 'ObjectInherit,ContainerInherit for the two allowed principals'
        ApprovalRequired = 'Apply changes .env/archive ACLs, creates restricted quarantine directories, and moves storix.zip'
    }
    return
}

if ($Mode -eq 'Apply') {
    foreach ($path in @($environment, $source)) {
        $item = Get-Item -LiteralPath $path -Force
        if ($item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) { throw 'Expected a regular, non-linked file.' }
    }
    if (Test-Path -LiteralPath $quarantineBase) { throw 'Quarantine root already exists; review it before applying. No existing ACL was changed.' }
    $envAcl = (Get-Acl -LiteralPath $environment).Sddl
    $archiveAcl = (Get-Acl -LiteralPath $source).Sddl
    $envHash = (Get-FileHash -LiteralPath $environment -Algorithm SHA256).Hash
    $archiveHash = (Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash
    [void] [IO.Directory]::CreateDirectory($quarantineBase)
    Set-RestrictedAcl $quarantineBase $true
    Assert-RestrictedAcl $quarantineBase
    [void] [IO.Directory]::CreateDirectory($quarantine)
    Set-RestrictedAcl $quarantine $true
    Assert-RestrictedAcl $quarantine
    [pscustomobject]@{ Environment = $environment; Source = $source; Destination = $destination; EnvironmentSddl = $envAcl; ArchiveSddl = $archiveAcl; EnvironmentHash = $envHash; ArchiveHash = $archiveHash } |
        ConvertTo-Json | Set-Content -LiteralPath $record -Encoding utf8NoBOM
    Set-RestrictedAcl $record
    Assert-RestrictedAcl $record
    Set-RestrictedAcl $environment
    Assert-RestrictedAcl $environment
    Set-RestrictedAcl $source
    Assert-RestrictedAcl $source
    Move-Item -LiteralPath $source -Destination $destination
    Set-RestrictedAcl $destination
    Assert-RestrictedAcl $destination
    if ((Get-FileHash -LiteralPath $destination -Algorithm SHA256).Hash -ne $archiveHash -or
        (Get-FileHash -LiteralPath $environment -Algorithm SHA256).Hash -ne $envHash -or
        (Test-Path -LiteralPath $source)) { throw 'Post-move integrity verification failed; stop and inspect rollback state.' }
    [pscustomobject]@{ Result = 'Quarantined'; Archive = $destination; ArchiveHash = $archiveHash; EnvironmentContents = 'Unchanged'; RollbackRecord = $record }
    return
}

$backup = Get-Content -LiteralPath $record -Raw | ConvertFrom-Json
if ($backup.Environment -ne $environment -or $backup.Source -ne $source -or $backup.Destination -ne $destination) { throw 'Rollback record paths do not match this reviewed plan.' }
if (Test-Path -LiteralPath $destination) {
    if (Test-Path -LiteralPath $source) { throw 'Original archive path is occupied; rollback will not overwrite it.' }
    if ((Get-FileHash -LiteralPath $destination -Algorithm SHA256).Hash -ne $backup.ArchiveHash) { throw 'Quarantined archive hash mismatch.' }
    Move-Item -LiteralPath $destination -Destination $source
}
if ((Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash -ne $backup.ArchiveHash) { throw 'Archive integrity check failed before ACL restoration.' }
foreach ($pair in @(@($environment, $backup.EnvironmentSddl), @($source, $backup.ArchiveSddl))) {
    $restored = [Security.AccessControl.FileSecurity]::new()
    $restored.SetSecurityDescriptorSddlForm($pair[1])
    Set-Acl -LiteralPath $pair[0] -AclObject $restored
}
[pscustomobject]@{ Result = 'Rolled back'; Archive = $source; ArchiveHash = $backup.ArchiveHash; Note = 'Original broad permissions restored; protected rollback record retained. No directories or files deleted.' }
