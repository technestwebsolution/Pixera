<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use Symfony\Component\Process\Process;

final class TenantPrivateFiles
{
    public static function isPrivate(string $path, bool $checkParent = false): bool
    {
        $paths = $checkParent ? [dirname($path), $path] : [$path];
        foreach ($paths as $entry) {
            if (is_link($entry) || ! file_exists($entry)) {
                return false;
            }
            if (PHP_OS_FAMILY !== 'Windows') {
                $mode = fileperms($entry);
                if ($mode === false || ($mode & 0077) !== 0) {
                    return false;
                }
            }
        }

        return PHP_OS_FAMILY !== 'Windows' || self::hasPrivateWindowsAcl($path, $checkParent);
    }

    /** Windows fileperms() synthesizes Unix bits, so inspect the actual NTFS owner and access rules. */
    private static function hasPrivateWindowsAcl(string $path, bool $checkParent): bool
    {
        $script = <<<'POWERSHELL'
            $ErrorActionPreference = 'Stop'
            $sid = [Security.Principal.SecurityIdentifier]
            $user = [Security.Principal.WindowsIdentity]::GetCurrent().User.Value
            $paths = @($env:PIXERA_PRIVATE_PATH)
            if ($env:PIXERA_CHECK_PARENT -eq '1') { $paths += [IO.Path]::GetDirectoryName($paths[0]) }
            foreach ($entry in $paths) {
                $attrs = [IO.File]::GetAttributes($entry)
                if ($attrs -band [IO.FileAttributes]::ReparsePoint) { exit 1 }
                $acl = if ($attrs -band [IO.FileAttributes]::Directory) {
                    [IO.Directory]::GetAccessControl($entry)
                } else {
                    [IO.File]::GetAccessControl($entry)
                }
                if ($acl.GetOwner($sid).Value -ne $user) { exit 1 }
                $ownerAllowed = $false
                foreach ($rule in $acl.GetAccessRules($true, $true, $sid)) {
                    if ($rule.AccessControlType -ne 'Allow') { continue }
                    if ($rule.IdentityReference.Value -notin $user, 'S-1-5-18') { exit 1 }
                    if ($rule.IdentityReference.Value -eq $user) { $ownerAllowed = $true }
                }
                if (!$ownerAllowed) { exit 1 }
            }
            'private'
            POWERSHELL;

        $powershell = getenv('SystemRoot').'/System32/WindowsPowerShell/v1.0/powershell.exe';
        $process = new Process([$powershell, '-NoProfile', '-NonInteractive', '-Command', $script], null, [
            'PIXERA_PRIVATE_PATH' => $path,
            'PIXERA_CHECK_PARENT' => $checkParent ? '1' : '0',
        ], null, 5);
        $process->run();

        return $process->isSuccessful() && trim($process->getOutput()) === 'private';
    }
}
