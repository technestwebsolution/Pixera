#requires -Version 7.2
# Shared Git/export path and content policy. Functions do not write files.
# Private values are loaded only by an explicit Get-LocalSecretValues call.
$rootFiles = @(
    '.editorconfig', '.gitattributes', '.gitignore',
    '.env.example', '.env.testing.pgsql.example',
    'AGENTS.md', 'CLAUDE.md', 'README.md', 'artisan', 'boost.json',
    'composer.json', 'composer.lock', 'package.json', 'package-lock.json',
    'phpstan.neon', 'phpstan.neon.dist', 'phpunit.xml', 'phpunit.pgsql.xml', 'phpunit.tenancy.xml', 'vite.config.js'
)
$templates = @('.env.example', '.env.testing.pgsql.example')
$sensitiveKey = '(?i)(?:APP_KEY|PASSWORD|PASSWD|SECRET|TOKEN|API_KEY|ACCESS_KEY|PRIVATE_KEY|_auth)'

function Get-SourcePatternMatches([string] $Text, [string] $Pattern) {
    try { return [regex]::Matches($Text, $Pattern, [Text.RegularExpressions.RegexOptions]::None, [TimeSpan]::FromSeconds(2)) }
    catch { throw 'Source pattern scan failed or exceeded its time limit; values withheld.' }
}

function Test-SensitiveSourceKey([string] $Key) {
    if ($Key -cmatch '^auth\.passwords\.[a-z_]+\.(?:table|provider|driver|connection|expire|throttle)$') { return $false }
    # Check original spelling before camel boundaries: mixed case must not split password.
    $canonical = [regex]::Replace($Key, '[^A-Za-z0-9]', '').ToLowerInvariant()
    $words = [regex]::Replace($Key, '([a-z0-9])([A-Z])', '$1_$2')
    return $Key -match '^(?i:_auth|npmAuthIdent)$' -or $canonical -match 'appkey|password|passwd|secret|apikey|accesskey|privatekey|(?:auth|api|access|refresh|bearer|npm|nodeauth)token|token(?:value|key)$|token$' -or
        $words -match '(?i)(?:^|_)TOKEN(?:_|$)'
}

function Test-SourceValidationString([string] $Field, [string] $Separator, [string] $Value) {
    if ($Separator -cne '=>' -or $Field -notin @('password', 'password_confirmation', 'current_password') -or $Value.Length -gt 512) { return $false }
    # Complete recognized PHP validation syntax only; not JSON/env credentials.
    $rules = $Value.Split('|')
    foreach ($rule in $rules) {
        if ($rule -cnotmatch '^(?:bail|required|sometimes|nullable|present|string|confirmed|ascii|current_password(?::[A-Za-z_][A-Za-z0-9_]*)?|(?:min|max):[0-9]{1,6}|between:[0-9]{1,6},[0-9]{1,6}|(?:same|different):password)$') { return $false }
    }
    return $rules.Count -gt 0
}

function Test-SourcePasswordRuleObject([string] $Value) {
    if ($Value.Length -gt 512) { return $false }
    return $Value -cmatch '^(?:\\?Illuminate\\Validation\\Rules\\)?Password::(?:defaults\(\)|min\([ \t]*[0-9]{1,6}[ \t]*\))(?:->(?:letters|mixedCase|numbers|symbols)\(\)|->uncompromised\([ \t]*(?:[0-9]{1,6})?[ \t]*\))*$'
}

function Test-SourceValidationArray([string] $Text, [int] $Offset, [string] $Field, [string] $Separator) {
    if ($Separator -cne '=>' -or $Field -notin @('password', 'password_confirmation', 'current_password')) { return $false }
    $limit = [Math]::Min($Text.Length, $Offset + 4098)
    $stack = [Collections.Generic.Stack[char]]::new()
    $entries = [Collections.Generic.List[string]]::new()
    $quote = [char] 0
    $escaped = $false
    $entryStart = $Offset + 1
    $complete = $false
    for ($index = $Offset; $index -lt $limit; $index++) {
        $character = $Text[$index]
        if ($quote -ne [char] 0) {
            if ($escaped) { $escaped = $false }
            elseif ($character -eq '\') { $escaped = $true }
            elseif ($character -eq $quote) { $quote = [char] 0 }
            continue
        }
        if ($character -in @("'", '"')) { $quote = $character; continue }
        if ($character -in @('[', '(', '{')) { $stack.Push($character); continue }
        if ($character -in @(']', ')', '}')) {
            if ($stack.Count -eq 0) { return $false }
            $opening = $stack.Pop()
            if (($opening -eq '[' -and $character -ne ']') -or ($opening -eq '(' -and $character -ne ')') -or ($opening -eq '{' -and $character -ne '}')) { return $false }
            if ($stack.Count -eq 0) {
                $entries.Add($Text.Substring($entryStart, $index - $entryStart).Trim())
                $complete = $true
                break
            }
        } elseif ($character -eq ',' -and $stack.Count -eq 1) {
            $entries.Add($Text.Substring($entryStart, $index - $entryStart).Trim())
            $entryStart = $index + 1
        }
    }
    if (-not $complete -or $entries.Count -eq 0) { return $false }
    foreach ($entry in $entries) {
        if (-not $entry) { continue }
        if ($entry -cmatch '^(?:"[^"\r\n]*"|''[^''\r\n]*'')$') {
            if (-not (Test-SourceValidationString $Field $Separator $entry.Substring(1, $entry.Length - 2))) { return $false }
        } elseif (-not (Test-SourcePasswordRuleObject $entry) -and
            $entry -cnotmatch '^\$[A-Za-z_][A-Za-z0-9_]*$' -and
            $entry.Trim() -cnotmatch '^function\s*\(\s*\$attribute\s*,\s*\$value\s*,\s*\$fail\s*\)\s*:\s*void\s*\{\s*if\s*\(\s*(?:is_string\(\s*\$value\s*\)\s*&&\s*)?strlen\(\s*\$value\s*\)\s*>\s*72\s*\)\s*\{\s*\$fail\(''[^''\r\n]{1,128}''\);\s*\}\s*\}$') {
            return $false
        }
    }
    return $true
}

function Assert-SourceJsonSecrets([System.Text.Json.JsonElement] $Element, [string] $Field, [Collections.Generic.HashSet[string]] $PrivateValues, [Collections.Generic.Dictionary[string, int]] $Remaining = $null) {
    if ($null -eq $Remaining) { $Remaining = [Collections.Generic.Dictionary[string, int]]::new(); $Remaining['nodes'] = 50000 }
    if (--$Remaining['nodes'] -lt 0) { throw 'JSON exceeds the 50000-node scan limit; values withheld.' }
    if ($Element.ValueKind -eq [System.Text.Json.JsonValueKind]::Object) {
        foreach ($property in $Element.EnumerateObject()) { Assert-SourceJsonSecrets $property.Value $property.Name $PrivateValues $Remaining }
    } elseif ($Element.ValueKind -eq [System.Text.Json.JsonValueKind]::Array) {
        foreach ($item in $Element.EnumerateArray()) { Assert-SourceJsonSecrets $item $Field $PrivateValues $Remaining }
    } elseif ($Element.ValueKind -eq [System.Text.Json.JsonValueKind]::String) {
        $value = $Element.GetString()
        foreach ($known in $PrivateValues) {
            if ($known.Length -ge 8 -and $value.Contains($known, [StringComparison]::Ordinal)) { throw 'Known private credential in decoded JSON; value withheld.' }
        }
        if ($value -match '-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED )?PRIVATE KEY-----|\b(?:AKIA|ASIA)[A-Z0-9]{16}\b|\bgh[pousr]_[A-Za-z0-9]{30,}\b|\bgithub_pat_[A-Za-z0-9_]{30,}\b|(?i)\b[a-z][a-z0-9+.-]*://[^\s/@]+@') { throw 'Credential signature in decoded JSON; value withheld.' }
        if ((Test-SensitiveSourceKey $Field) -and $value -and $value -notmatch '^<[^>]+>$|^\$\{[^}]+\}$') { throw 'Hardcoded JSON credential detected; value withheld.' }
    } elseif ($Element.ValueKind -eq [System.Text.Json.JsonValueKind]::Number -and (Test-SensitiveSourceKey $Field)) {
        throw 'Numeric JSON credential detected; value withheld.'
    }
}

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
    if ($Bytes.Length -gt 16MB) { throw 'Source exceeds the 16 MiB scan limit; review required, values withheld.' }
    $strictJson = $Path -match '\.json$|(^|/)composer\.lock$'
    $textSource = $strictJson -or $Path -match '\.(?:php|ps1|md|txt|js|ts|vue|css|html|xml|ya?ml|neon(?:\.dist)?)$|(^|/)\.env(?:\.|$)'
    try { $text = [Text.UTF8Encoding]::new($false, $textSource).GetString($Bytes).TrimStart([char]0xFEFF) }
    catch { throw "Unreadable UTF-8 source in $Path; values withheld." }
    $trimmed = $text.TrimStart()
    if ($strictJson -or $trimmed.StartsWith('{') -or $trimmed.StartsWith('[')) {
        $document = $null
        try { $document = [System.Text.Json.JsonDocument]::Parse($text) }
        catch { if ($strictJson) { throw "Malformed or excessively nested JSON in $Path; values withheld." } }
        if ($null -ne $document) {
            try {
                Assert-SourceJsonPropertyUniqueness $document.RootElement
                Assert-SourceJsonSecrets $document.RootElement '' $PrivateValues
            } finally { $document.Dispose() }
        }
    }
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
(?im)(?<![A-Za-z0-9_])["']?(?:_authToken|_auth|_password|npmAuthToken|npmAuthIdent|NPM_TOKEN|NODE_AUTH_TOKEN)["']?[ \t\r\n]*(?:=>|:(?!:)|(?<registryEqual>=))(?(registryEqual)[ \t]*|[ \t\r\n]*)(?<value>\$\{[A-Z_][A-Z0-9_]*\}|"[^"\r\n]*"|'[^'\r\n]*'|[^\s,;#}\r\n]+)
'@
    foreach ($match in Get-SourcePatternMatches $text $registryPattern) {
        $rawValue = $match.Groups['value'].Value.Trim()
        $value = $rawValue.Trim('"', "'")
        if ($value -and $value -notmatch '^\$\{[A-Z_][A-Z0-9_]*\}$|^<[^>]+>$' -and $value -ne 'null') {
            throw "Registry credential detected in $Path; value withheld."
        }
    }

    # Scan literal scalar assignments in env, JSON/YAML, code and documentation.
    # Dynamic references remain reviewable source; they are not literal credentials.
    $assignmentPattern = @'
(?im)(?<![A-Za-z0-9_$=./\\"'-])(?<phpVariable>\$)?(?<keyQuote>["']?)(?<key>[A-Z_][A-Z0-9_.-]*)\k<keyQuote>(?!["'])[ \t\r\n]*(?<separator>=>|:(?!:)|(?<lineEqual>=(?!=|>)))(?(lineEqual)(?(phpVariable)[ \t\r\n]*|[ \t]*)|[ \t\r\n]*)(?<value>\$\{[A-Z_][A-Z0-9_]*\}|"[^"\r\n]*"|'[^'\r\n]*'|[^\s,;#}"']+)
'@
    foreach ($match in Get-SourcePatternMatches $text $assignmentPattern) {
        $field = $match.Groups['key'].Value
        if (-not (Test-SensitiveSourceKey $field)) { continue }
        $rawValue = $match.Groups['value'].Value.Trim()
        $value = $rawValue.Trim('"', "'")
        $placeholder = -not $value -or $value -match '^<[^>]+>$|^\$\{[^}]+\}$' -or
            ($Path.EndsWith('.php') -and $match.Groups['phpVariable'].Success -and $value -match '^(?:null|false|true)\)') -or
            ($Path.EndsWith('.php') -and $field -ceq 'token_purpose' -and $value -cin @('activation', 'invitation', 'password_reset', 'email_verification')) -or
            $value -in @('null', '(null)', '[REDACTED]', 'hashed', 'encrypted', 'encrypted:array', 'immutable_datetime', 'datetime', 'array', 'string', 'int', 'bool', 'false', 'true',
                'Enter your password.', 'Use at least 12 characters.', 'Use no more than 72 bytes.', 'Passwords must match.')
        $quoted = $rawValue.StartsWith('"') -or $rawValue.StartsWith("'")
        $separator = $match.Groups['separator'].Value
        $prefix = $text.Substring([Math]::Max(0, $match.Index - 512), [Math]::Min(512, $match.Index))
        if ($Path.EndsWith('.php') -and $separator -eq ':' -and $match.Groups['keyQuote'].Length -gt 0) { continue }
        $publicText = $quoted -and (Test-SourcePublicText $Path $field $value $prefix)
        $validation = $quoted -and (Test-SourceValidationString $field $separator $value)
        if ($field -in @('password', 'password_confirmation', 'current_password') -and $separator -ceq '=>') {
            if ($rawValue.StartsWith('[')) {
                if (-not (Test-SourceValidationArray $text $match.Groups['value'].Index $field $separator)) { throw 'Unrecognized password array declaration; review required, values withheld.' }
                $validation = $true
            } elseif ($rawValue -match '(?:^|\\)Password::') {
                if (-not (Test-SourcePasswordRuleObject $rawValue)) { throw 'Unrecognized password rule expression; review required, values withheld.' }
                $validation = $true
            }
        }
        $expression = $text.Substring($match.Groups['value'].Index, [Math]::Min(512, $text.Length - $match.Groups['value'].Index))
        $reference = -not $quoted -and ($value -match '^\$(?!\{)|^(?:env|config|getenv|hash|now|trim|str_repeat|ref|useTemplateRef|cookie)\(|^(?:\(|\[|\{|@\{)' -or
            $value -match '^\\?[A-Za-z_][A-Za-z0-9_]*(?:\\[A-Za-z_][A-Za-z0-9_]*)*::(?:\$|[A-Za-z_])' -or
            $value -match '^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*\s*\(' -or
            $value -match '^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)+(?:\b|\[)' -or
            $value -match '^(?:password\.length|input\.password)$' -or
            $expression -match '^new\s+\\?[A-Za-z_][A-Za-z0-9_\\]*\s*\(|^\([^\r\n()]{0,128}\)\s*=>|^[A-Za-z_][A-Za-z0-9_]*\s*=>')
        $suffixOffset = $match.Groups['value'].Index + $match.Groups['value'].Length
        $suffix = $text.Substring($suffixOffset, [Math]::Min(128, $text.Length - $suffixOffset))
        $computedString = $quoted -and ($suffix -match '^\s*\.\s*(?:\$|[A-Za-z_][A-Za-z0-9_]*\s*\()' -or
            ($Path.StartsWith('tests/') -and $suffix -match '^\.repeat\([0-9]{1,4}\)'))
        $fixture = (Test-SourceSyntheticFixture $Path $field $value) -or
            ($Path.StartsWith('tests/') -and (
                ($value -cmatch '^\s*synthetic(?:[A-Za-z0-9_%\- ]*)$') -or
                ($value -ceq 'synthetic-test-password') -or
                ($value -cin @('different', 'short', 'incorrect', 'અ') -or ($quoted -and -not $value.Trim()))
            )) -or
            ($Path -eq 'tests/bootstrap-pgsql.php' -and $match.Groups['key'].Value -eq 'APP_KEY' -and
                $value -eq 'base64:' -and $text.Contains("base64_encode(str_repeat('t', 32))"))
        $ephemeralCi = ($Path -ceq '.github/workflows/ci.yml' -and
            $match.Groups['key'].Value -ceq 'APP_KEY' -and $value -eq 'base64:' -and
            $text.Contains('base64_encode(random_bytes(32))')) -or
            ($Path -cin @('.github/workflows/deploy-development.yml', '.github/workflows/deploy-production.yml') -and (
                ($match.Groups['key'].Value -ceq 'POSTGRES_PASSWORD' -and $value -ceq 'ci_admin_only_password') -or
                ($match.Groups['key'].Value -ceq 'PGSQL_TEST_PASSWORD' -and $value -ceq 'ci_test_only_password') -or
                ($match.Groups['key'].Value -ceq 'APP_KEY' -and ($value -eq 'base64:' -or $value -match '^\$\(php\b') -and $text.Contains('base64_encode(random_bytes(32))'))
            ))
        $publicResult = $Path -ceq 'scripts/export-source.ps1' -and
            $match.Groups['key'].Value -ceq 'SecretScan' -and
            $value -ceq 'Passed (known local credentials and heuristic patterns; values withheld)'
        if (-not $placeholder -and -not $reference -and -not $computedString -and -not $publicText -and -not $validation -and -not $fixture -and -not $ephemeralCi -and -not $publicResult) {
            throw "Potential hardcoded credential assignment detected in $Path (field $($match.Groups['key'].Value)); value withheld."
        }
    }
    # A reference must not conceal a hardcoded fallback credential.
    $fallbackPattern = @'
(?im)(?<![A-Za-z0-9_])["']?(?<key>[A-Z_][A-Z0-9_]*)["']?[ \t\r\n]*(?:=>|[:=])[ \t\r\n]*(?:env|config|getenv)\([ \t\r\n]*["'][^"'\r\n]*["'][ \t\r\n]*,[ \t\r\n]*(?<value>"[^"\r\n]*"|'[^'\r\n]*'|[^\s,)]+)
'@
    foreach ($match in Get-SourcePatternMatches $text $fallbackPattern) {
        if (-not (Test-SensitiveSourceKey $match.Groups['key'].Value)) { continue }
        $metadata = ($Path -ceq 'config/auth.php' -and $match.Groups['key'].Value -cin @('passwords', 'password_timeout')) -or
            ($Path -ceq 'config/sanctum.php' -and $match.Groups['key'].Value -ceq 'token_prefix')
        $localPrivatePath = $Path -ceq 'config/tenancy.php' -and $match.Groups['key'].Value -ceq 'secret_root' -and
            $text.Substring($match.Groups['value'].Index, [Math]::Min(128, $text.Length - $match.Groups['value'].Index)) -match "^storage_path\('app/private/tenancy-secrets'\)"
        if ($metadata -or $localPrivatePath) { continue }
        $rawValue = $match.Groups['value'].Value
        $value = $rawValue.Trim('"', "'")
        $placeholder = -not $value -or $value -match '^<[^>]+>$|^\$\{[^}]+\}$' -or $value -in @('null', 'false', 'true')
        $dynamic = -not ($rawValue.StartsWith('"') -or $rawValue.StartsWith("'")) -and $value.StartsWith('$')
        if (-not $placeholder -and -not $dynamic) { throw "Hardcoded credential fallback detected in $Path; value withheld." }
    }
    # Environment templates must have empty/null credential fields, not populated examples.
    foreach ($line in $text -split "\r?\n") {
        $assignment = [regex]::Match($line, '^\s*([A-Z_][A-Z0-9_]*)\s*=\s*(.*?)\s*$', 'IgnoreCase')
        if ($assignment.Success -and (Test-SensitiveSourceKey $assignment.Groups[1].Value)) {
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

function Test-SourcePublicText([string] $Path, [string] $Field, [string] $Value, [string] $Prefix) {
    if ($Path -notmatch '\.(?:php|js|ts|vue)$') { return $false }
    $message = $Value.Length -le 256 -and $Value -cmatch '^(?:Enter |Use |The |This |Passwords |Password |Forgot |Choose |Reset ).{5,255}$'
    if (-not $message) { return $false }
    return $Field -cmatch '^errors\.(?:password|password_confirmation|token)$' -or
        $Prefix -match 'ValidationException::withMessages\(\[[^\]]{0,512}$' -or
        ($Path.StartsWith('tests/') -and $Field -cin @('password', 'password_confirmation')) -or
        $Field -cin @('password_reset', 'forgot-password', 'reset-password')
}

function Test-SourceSyntheticFixture([string] $Path, [string] $Field, [string] $Value) {
    # Explicit public test vectors, never a directory-wide scanner exception.
    if (-not $Path.StartsWith('tests/')) { return $false }
    if (-not $Value.Trim() -or $Value.Trim() -cmatch '^synthetic(?:[- ][a-zA-Z0-9 _-]+)?$') { return $true }
    $name = ($Field -split '\.')[-1]
    return $name -cin @('password', 'password_confirmation') -and $Value -cin @('incorrect', 'wrong', 'short', 'different')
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

function Assert-SourceJsonPropertyUniqueness([System.Text.Json.JsonElement] $Element, [Collections.Generic.Dictionary[string, int]] $Remaining = $null) {
    if ($null -eq $Remaining) { $Remaining = [Collections.Generic.Dictionary[string, int]]::new(); $Remaining['nodes'] = 50000 }
    if (--$Remaining['nodes'] -lt 0) { throw 'JSON exceeds the 50000-node scan limit; values withheld.' }
    if ($Element.ValueKind -eq [System.Text.Json.JsonValueKind]::Object) {
        $names = [Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
        foreach ($property in $Element.EnumerateObject()) {
            if (-not $names.Add($property.Name)) { throw 'Duplicate JSON property prohibited.' }
            Assert-SourceJsonPropertyUniqueness $property.Value $Remaining
        }
    } elseif ($Element.ValueKind -eq [System.Text.Json.JsonValueKind]::Array) {
        foreach ($item in $Element.EnumerateArray()) { Assert-SourceJsonPropertyUniqueness $item $Remaining }
    }
}

function Test-SafeCloudHydratedReparsePoint([IO.FileSystemInfo] $Item) {
    if (-not $IsWindows) { return $false }
    if (-not [string]::IsNullOrEmpty($Item.LinkType)) { return $false }
    $attrs = [uint32] $Item.Attributes
    # Reject offline or unhydrated cloud placeholders (Offline=0x1000, RecallOnOpen=0x40000, RecallOnDataAccess=0x400000).
    if (($attrs -band 0x441000) -ne 0) { return $false }
    if (-not ('PixeraNtfsReparseTag' -as [type])) {
        Add-Type -TypeDefinition @'
using System;
using System.Runtime.InteropServices;
public static class PixeraNtfsReparseTag {
    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
    private struct WIN32_FIND_DATA {
        public uint dwFileAttributes;
        public System.Runtime.InteropServices.ComTypes.FILETIME ftCreationTime, ftLastAccessTime, ftLastWriteTime;
        public uint nFileSizeHigh, nFileSizeLow, dwReserved0, dwReserved1;
        [MarshalAs(UnmanagedType.ByValTStr, SizeConst = 260)] public string cFileName;
        [MarshalAs(UnmanagedType.ByValTStr, SizeConst = 14)] public string cAlternateFileName;
    }
    [DllImport("kernel32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
    private static extern IntPtr FindFirstFileW(string lpFileName, out WIN32_FIND_DATA lpFindFileData);
    [DllImport("kernel32.dll")]
    private static extern bool FindClose(IntPtr hFindFile);
    public static uint GetTag(string fullPath) {
        WIN32_FIND_DATA data;
        IntPtr handle = FindFirstFileW(fullPath.TrimEnd('\\', '/'), out data);
        if (handle == new IntPtr(-1)) return 0;
        FindClose(handle);
        return (data.dwFileAttributes & 0x400u) != 0 ? data.dwReserved0 : 0u;
    }
}
'@
    }
    $tag = [PixeraNtfsReparseTag]::GetTag($Item.FullName)
    return ($tag -band 0xFFFF0FFFu) -eq 0x9000001Au
}

function Get-VerifiedSourceFile([string] $Root, [string] $Path) {
    $full = [IO.Path]::GetFullPath($Path, $Root)
    if (-not $full.StartsWith($Root + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) { throw 'Source escaped the project root.' }
    if (-not (Test-Path -LiteralPath $full -PathType Leaf)) { throw 'Source inventory contains an unavailable file.' }
    $item = Get-Item -LiteralPath $full -Force
    while ($item.FullName -ne $Root) {
        if (($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0 -and -not (Test-SafeCloudHydratedReparsePoint $item)) {
            throw 'Linked source files or ancestors are prohibited.'
        }
        $item = Get-Item -LiteralPath (Split-Path -Parent $item.FullName) -Force
    }
    return $full
}
