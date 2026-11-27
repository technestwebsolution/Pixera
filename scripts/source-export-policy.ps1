#requires -Version 7.2
# Shared Git/export path and content policy. Functions do not write files.
# Private values are loaded only by an explicit Get-LocalSecretValues call.
$rootFiles = @(
    '.editorconfig', '.gitattributes', '.gitignore',
    '.env.example', '.env.testing.pgsql.example',
    'AGENTS.md', 'CLAUDE.md', 'README.md', 'artisan', 'boost.json',
    'composer.json', 'composer.lock', 'package.json', 'package-lock.json',
    'phpstan.neon', 'phpunit.xml', 'phpunit.pgsql.xml', 'vite.config.js'
)
$templates = @('.env.example', '.env.testing.pgsql.example')
$sensitiveKey = '(?i)(?:APP_KEY|PASSWORD|PASSWD|SECRET|TOKEN|API_KEY|ACCESS_KEY|PRIVATE_KEY|_auth)'

function Test-ExportPath([string] $Path) {
    if ($Path -match '[\x00-\x1f]' -or $Path -match '(^|/)\.\.?(/|$)' -or $Path.Contains('\')) {
        throw 'Unsafe source filename encountered.'
    }
    if ($templates -ccontains $Path) {
        return $true
    }
    if ($Path -match '(^|/)(?:\.env(?:\..*)?|\.npmrc(?:\..*)?|\.yarnrc(?:\..*)?|\.pnpmrc(?:\..*)?|\.pypirc|auth\.json|mcp_config(?:\..*)?\.json|credentials(?:\..*)?|secrets?(?:\..*)?|id_(?:rsa|dsa|ecdsa|ed25519).*|\.git|vendor|node_modules)(/|$)' -or
        $Path -match '(?i)\.(?:zip|7z|rar|tar|gz|tgz|bz2|xz|partial|pem|key|p12|pfx|jks|keystore|sqlite\d*(?:-.*)?|db(?:-.*)?|dump|sql|log|bak)$' -or
        $Path -match '^public/(?:build|storage|hot|fonts-manifest\.dev\.json)(/|$)') {
        return $false
    }
    if ($Path -match '^(?:storage/|bootstrap/cache/)') {
        return [IO.Path]::GetFileName($Path) -eq '.gitignore'
    }
    return $Path -in $rootFiles -or $Path -ceq '.github/workflows/ci.yml' -or
        $Path -match '^(?:app|bootstrap|config|database|docs|public|resources|routes|tests|scripts|\.ai)/' -or
        $Path -match '^\.agents/skills/'
}

function Assert-NoSecrets([string] $Path, [byte[]] $Bytes, [Collections.Generic.HashSet[string]] $PrivateValues) {
    $text = [Text.Encoding]::UTF8.GetString($Bytes)
    foreach ($value in $privateValues) {
        if ($value.Length -ge 8 -and $text.Contains($value, [StringComparison]::Ordinal)) {
            throw "Known private credential detected in $Path; value withheld."
        }
    }
    if ($text -match '-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED )?PRIVATE KEY-----' -or
        $text -match '\b(?:AKIA|ASIA)[A-Z0-9]{16}\b' -or
        $text -match '\bgh[pousr]_[A-Za-z0-9]{30,}\b|\bgithub_pat_[A-Za-z0-9_]{30,}\b' -or
        $text -match '(?i)\b[a-z][a-z0-9+.-]*://[^\s/@]+@') {
        throw "Potential private key, provider token or credential URL detected in $Path; value withheld."
    }

    # Registry credentials can appear outside .npmrc; reject quoted and bare values.
    $registryPattern = @'
(?im)(?<![A-Za-z0-9_])["']?(?:_authToken|_auth|_password|npmAuthToken|npmAuthIdent|NPM_TOKEN|NODE_AUTH_TOKEN)["']?[ \t]*(?:=>|[:=])[ \t]*(?<value>\$\{[A-Z_][A-Z0-9_]*\}|"[^"\r\n]*"|'[^'\r\n]*'|[^\s,;#}\r\n]+)
'@
    foreach ($match in [regex]::Matches($text, $registryPattern)) {
        $rawValue = $match.Groups['value'].Value.Trim()
        $value = $rawValue.Trim('"', "'")
        if ($value -and $value -notmatch '^\$\{[A-Z_][A-Z0-9_]*\}$|^<[^>]+>$' -and $value -ne 'null') {
            throw "Registry credential detected in $Path; value withheld."
        }
    }

    # Scan literal scalar assignments in env, JSON/YAML, code and documentation.
    # Dynamic references remain reviewable source; they are not literal credentials.
    $assignmentPattern = @'
(?im)(?<![A-Za-z0-9_])["']?(?<key>[A-Z_][A-Z0-9_]*)["']?[ \t]*(?:=>|[:=])[ \t]*(?<value>\$\{[A-Z_][A-Z0-9_]*\}|"[^"\r\n]*"|'[^'\r\n]*'|[^\s,;#}"']+)
'@
    foreach ($match in [regex]::Matches($text, $assignmentPattern)) {
        $field = [regex]::Replace($match.Groups['key'].Value, '([a-z0-9])([A-Z])', '$1_$2')
        if ($field -notmatch '(?i)APP_KEY|PASSWORD|PASSWD|SECRET|API_KEY|ACCESS_KEY|PRIVATE_KEY|(?:^|_)TOKEN(?:_|$)|TOKEN$') { continue }
        $rawValue = $match.Groups['value'].Value.Trim()
        $value = $rawValue.Trim('"', "'")
        $placeholder = -not $value -or $value -match '^<[^>]+>$|^\$\{[^}]+\}$' -or
            $value -in @('null', '(null)', 'hashed', 'encrypted', 'encrypted:array', 'array', 'string', 'int', 'bool', 'false', 'true')
        $quoted = $rawValue.StartsWith('"') -or $rawValue.StartsWith("'")
        $reference = -not $quoted -and ($value -match '^\$(?!\{)|^(?:env|config|getenv)\(|^(?:\[|\{|@\{)' -or
            $value -match '^\\?[A-Za-z_][A-Za-z0-9_]*(?:\\[A-Za-z_][A-Za-z0-9_]*)*::(?:\$|[A-Za-z_])')
        $fixture = ($Path.StartsWith('tests/') -and $value -eq 'synthetic-test-password') -or
            ($Path -eq 'tests/bootstrap-pgsql.php' -and $match.Groups['key'].Value -eq 'APP_KEY' -and
                $value -eq 'base64:' -and $text.Contains("base64_encode(str_repeat('t', 32))"))
        $ephemeralCi = $Path -ceq '.github/workflows/ci.yml' -and
            $match.Groups['key'].Value -ceq 'APP_KEY' -and $value -eq 'base64:' -and
            $text.Contains('base64_encode(random_bytes(32))')
        $publicResult = $Path -ceq 'scripts/export-source.ps1' -and
            $match.Groups['key'].Value -ceq 'SecretScan' -and
            $value -ceq 'Passed (known local credentials and heuristic patterns; values withheld)'
        if (-not $placeholder -and -not $reference -and -not $fixture -and -not $ephemeralCi -and -not $publicResult) {
            throw "Potential hardcoded credential assignment detected in $Path (field $($match.Groups['key'].Value)); value withheld."
        }
    }
    # A reference must not conceal a hardcoded fallback credential.
    $fallbackPattern = @'
(?im)(?<![A-Za-z0-9_])["']?(?<key>[A-Z_][A-Z0-9_]*)["']?[ \t]*(?:=>|[:=])[ \t]*(?:env|config|getenv)\([ \t]*["'][^"'\r\n]*["'][ \t]*,[ \t]*(?<value>"[^"\r\n]*"|'[^'\r\n]*'|[^\s,)]+)
'@
    foreach ($match in [regex]::Matches($text, $fallbackPattern)) {
        $field = [regex]::Replace($match.Groups['key'].Value, '([a-z0-9])([A-Z])', '$1_$2')
        if ($field -notmatch '(?i)APP_KEY|PASSWORD|PASSWD|SECRET|API_KEY|ACCESS_KEY|PRIVATE_KEY|(?:^|_)TOKEN(?:_|$)|TOKEN$') { continue }
        $metadata = ($Path -ceq 'config/auth.php' -and $match.Groups['key'].Value -cin @('passwords', 'password_timeout')) -or
            ($Path -ceq 'config/sanctum.php' -and $match.Groups['key'].Value -ceq 'token_prefix')
        if ($metadata) { continue }
        $rawValue = $match.Groups['value'].Value
        $value = $rawValue.Trim('"', "'")
        $placeholder = -not $value -or $value -match '^<[^>]+>$|^\$\{[^}]+\}$' -or $value -in @('null', 'false', 'true')
        $dynamic = -not ($rawValue.StartsWith('"') -or $rawValue.StartsWith("'")) -and $value.StartsWith('$')
        if (-not $placeholder -and -not $dynamic) { throw "Hardcoded credential fallback detected in $Path; value withheld." }
    }
    # Environment templates must have empty/null credential fields, not populated examples.
    foreach ($line in $text -split "\r?\n") {
        $assignment = [regex]::Match($line, '^\s*([A-Z_][A-Z0-9_]*)\s*=\s*(.*?)\s*$')
        if ($assignment.Success -and $assignment.Groups[1].Value -match $sensitiveKey) {
            $value = $assignment.Groups[2].Value.Trim().Trim('"', "'")
            if ($templates -ccontains $Path -and $value -and $value -notin @('null', '(null)')) {
                throw "Populated credential field detected in sanitized template $Path; value withheld."
            }
            if ($privateValues.Contains($value)) {
                throw "Private credential assignment detected in $Path; value withheld."
            }
        }
    }
}

function Test-SourceControlPath([string] $Path) {
    # Reuse canonical spelling checks without applying the export allow-list to Git.
    [void] (Test-ExportPath $Path)
    if ($templates -ccontains $Path -or $Path -cin @('.npmrc', '.agents/mcp_config.json')) { return $true }
    if ($Path -match '(^|/)(?:\.env(?:\..*)?|\.npmrc(?:\..*)?|\.yarnrc(?:\..*)?|\.pnpmrc(?:\..*)?|\.pypirc|mcp_config(?:\..*)?\.json|auth\.json|credentials(?:\..*)?|secrets?(?:\..*)?|id_(?:rsa|dsa|ecdsa|ed25519).*|\.git|vendor|node_modules)(/|$)' -or
        $Path -match '(?i)\.(?:zip|7z|rar|tar|gz|tgz|bz2|xz|partial|pem|key|p12|pfx|jks|keystore|sqlite\d*(?:-.*)?|db(?:-.*)?|dump|sql|log|bak)$' -or
        $Path -match '^public/(?:build|storage|hot|fonts-manifest\.dev\.json)(/|$)') { return $false }
    if ($Path -match '^(?:storage/|bootstrap/cache/)') { return [IO.Path]::GetFileName($Path) -eq '.gitignore' }
    return $true
}

function Assert-SanitizedSourceException([string] $Path, [byte[]] $Bytes) {
    $text = [Text.Encoding]::UTF8.GetString($Bytes)
    if ($Path -ceq '.npmrc') {
        $seen = [Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
        foreach ($line in $text -split "\r?\n") {
            if (-not $line.Trim() -or $line.TrimStart().StartsWith('#') -or $line.TrimStart().StartsWith(';')) { continue }
            $match = [regex]::Match($line, '^\s*(ignore-scripts|audit)\s*=\s*(true|false)\s*$', 'IgnoreCase')
            if (-not $match.Success -or -not $seen.Add($match.Groups[1].Value)) { throw 'Root registry configuration is not the reviewed public options-only exception; values withheld.' }
        }
    }
    if ($Path -ceq '.agents/mcp_config.json') {
        try {
            $json = [System.Text.Json.JsonDocument]::Parse($text)
            try { Assert-SourceJsonPropertyUniqueness $json.RootElement } finally { $json.Dispose() }
            $config = $text | ConvertFrom-Json -ErrorAction Stop
        } catch { throw 'Reviewed MCP configuration is invalid or has duplicate properties; values withheld.' }
        $keys = @($config.psobject.Properties.Name)
        $servers = @($config.mcpServers.psobject.Properties)
        if ($keys.Count -ne 1 -or $keys[0] -cne 'mcpServers' -or $servers.Count -ne 1 -or $servers[0].Name -cne 'laravel-boost') { throw 'MCP configuration differs from the reviewed local Boost exception; values withheld.' }
        $server = $servers[0].Value
        $serverKeys = @($server.psobject.Properties.Name | Sort-Object)
        if (($serverKeys -join ',') -cne 'args,command' -or $server.command -cne 'php' -or
            @($server.args).Count -ne 2 -or $server.args[0] -cne 'artisan' -or $server.args[1] -cne 'boost:mcp') {
            throw 'MCP configuration differs from the reviewed local Boost exception; values withheld.'
        }
    }
}

function Get-LocalSecretValues([string] $Root) {
    $values = [Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
    foreach ($file in Get-ChildItem -LiteralPath $Root -Force -File) {
        if ($file.Name -notmatch '^\.env(?:\.|$)' -or $templates -ccontains $file.Name) { continue }
        foreach ($line in [IO.File]::ReadAllLines($file.FullName)) {
            $match = [regex]::Match($line, '^\s*([A-Z_][A-Z0-9_]*)\s*=\s*(.*?)\s*$', 'IgnoreCase')
            if ($match.Success -and $match.Groups[1].Value -match $sensitiveKey) {
                $value = $match.Groups[2].Value.Trim().Trim('"', "'")
                if ($value -and $value -notin @('null', '(null)', 'true', 'false') -and $value -notmatch '^\$\{|^<.*>$') { [void] $values.Add($value) }
            }
        }
    }
    return ,$values
}

function Get-SourceInventory([string] $Root, [bool] $TrackedOnly = $false) {
    $start = [Diagnostics.ProcessStartInfo]::new('git')
    $start.WorkingDirectory = $Root
    $start.UseShellExecute = $false
    $start.RedirectStandardOutput = $true
    $start.RedirectStandardError = $true
    foreach ($arg in @('ls-files', '--cached')) { $start.ArgumentList.Add($arg) }
    if (-not $TrackedOnly) { foreach ($arg in @('--others', '--exclude-standard')) { $start.ArgumentList.Add($arg) } }
    $start.ArgumentList.Add('-z')
    $process = [Diagnostics.Process]::Start($start)
    $listing = $process.StandardOutput.ReadToEnd()
    $errorText = $process.StandardError.ReadToEnd()
    $process.WaitForExit()
    $code = $process.ExitCode
    $process.Dispose()
    if ($code -ne 0) { throw 'Git inventory failed; no source security result is available.' }
    return @(Get-OrdinalSourcePaths $listing.Split([char]0, [StringSplitOptions]::RemoveEmptyEntries))
}

function Get-OrdinalSourcePaths([string[]] $Paths) {
    $set = [Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
    foreach ($path in $Paths) { [void] $set.Add($path) }
    $ordered = [string[]] @($set)
    [Array]::Sort($ordered, [StringComparer]::Ordinal)
    return $ordered
}

function Assert-SourceJsonPropertyUniqueness([System.Text.Json.JsonElement] $Element) {
    if ($Element.ValueKind -eq [System.Text.Json.JsonValueKind]::Object) {
        $names = [Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
        foreach ($property in $Element.EnumerateObject()) {
            if (-not $names.Add($property.Name)) { throw 'Duplicate JSON property prohibited.' }
            Assert-SourceJsonPropertyUniqueness $property.Value
        }
    } elseif ($Element.ValueKind -eq [System.Text.Json.JsonValueKind]::Array) {
        foreach ($item in $Element.EnumerateArray()) { Assert-SourceJsonPropertyUniqueness $item }
    }
}

function Get-VerifiedSourceFile([string] $Root, [string] $Path) {
    $full = [IO.Path]::GetFullPath($Path, $Root)
    if (-not $full.StartsWith($Root + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) { throw 'Source escaped the project root.' }
    if (-not (Test-Path -LiteralPath $full -PathType Leaf)) { throw 'Source inventory contains an unavailable file.' }
    $item = Get-Item -LiteralPath $full -Force
    while ($item.FullName -ne $Root) {
        if (($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) { throw 'Linked source files or ancestors are prohibited.' }
        $item = Get-Item -LiteralPath (Split-Path -Parent $item.FullName) -Force
    }
    return $full
}
