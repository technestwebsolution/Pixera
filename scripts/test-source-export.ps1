#requires -Version 7.2
# Synthetic policy and archive regressions; never load the real project's environments.
Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'source-export-policy.ps1')
$script:checks = 0
$emptyValues = [Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)

function Assert-ExportCheck([bool] $Condition, [string] $Label) {
    if (-not $Condition) { throw "Export regression failed: $Label (fixture values withheld)." }
    $script:checks++
}

foreach ($path in @(
    '.npmrc', '.npmrc.local', 'docs/.npmrc', 'docs/.npmrc.ci',
    '.env', '.env.testing', '.env.testing.pgsql', 'docs/.env.backup',
    'auth.json', '.agents/mcp_config.json', '.git/config', 'vendor/autoload.php', 'node_modules/example.js',
    'docs/server.key', 'docs/private.pem', 'docs/id_rsa', 'docs/identity.pfx',
    'database/runtime.sqlite', 'database/runtime.sqlite-wal', 'database/runtime.sqlite3-shm',
    'database/runtime.db', 'database/runtime.db-journal', 'docs/backup.dump', 'docs/backup.sql',
    'storage/logs/laravel.log', 'storage/app/private/example.txt', 'bootstrap/cache/config.php',
    'public/build/app.js', 'public/storage/photo.jpg', 'public/hot',
    'docs/old.zip', 'docs/old.tar.gz', 'docs/old.7z', '.pixera-export-test.partial',
    '.github/workflows/unapproved.yml', '.github/credentials.txt'
)) {
    Assert-ExportCheck (-not (Test-ExportPath $path)) "reject path $path"
}
foreach ($path in @('.env.example', '.env.testing.pgsql.example', '.github/workflows/ci.yml', 'app/Example.php', 'docs/example.md', 'storage/logs/.gitignore')) {
    Assert-ExportCheck (Test-ExportPath $path) "allow path $path"
}
foreach ($path in @('../.env', 'docs/../../.env', 'docs\private.txt')) {
    $rejected = $false
    try { [void] (Test-ExportPath $path) } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'reject unsafe path spelling'
}

$sample = 'synthetic-export-credential-47291'
$registryField = '_' + 'authToken'
$registryAuth = '_' + 'auth'
$npmField = 'NPM_' + 'TOKEN'
$nodeField = 'NODE_AUTH_' + 'TOKEN'
$cases = @(
    ('//registry.example.invalid/:' + $registryField + '=' + $sample),
    ('//registry.example.invalid/:' + $registryField + '="' + $sample + '"'),
    ('//registry.example.invalid/:' + $registryField + "='" + $sample + "'"),
    ($registryAuth + '=' + $sample),
    ($npmField + '=' + $sample),
    ($nodeField + ': "' + $sample + '"'),
    ('npmAuth' + 'Token: ' + $sample),
    ('npmAuth' + 'Ident: "' + $sample + '"'),
    ('https://' + 'synthetic-user:synthetic-pass@registry.example.invalid'),
    ('postgresql://' + 'synthetic-user:synthetic-pass@127.0.0.1/example'),
    ('-----BEGIN ' + 'PRIVATE KEY-----'),
    ('gh' + 'p_' + ('a' * 36)),
    ('AK' + 'IA' + ('A' * 16)),
    ('DB_' + 'PASSWORD' + '="' + $sample + '"')
)
foreach ($content in $cases) {
    $rejected = $false
    try { Assert-NoSecrets 'docs/probe.txt' ([Text.Encoding]::UTF8.GetBytes($content)) $emptyValues } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'reject credential content independently of filename'
}
$knownValues = [Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
[void] $knownValues.Add($sample)
$rejected = $false
try { Assert-NoSecrets 'docs/probe.txt' ([Text.Encoding]::UTF8.GetBytes('Embedded ' + $sample)) $knownValues } catch { $rejected = $true }
Assert-ExportCheck $rejected 'reject a known private value'
$rejected = $false
try { Assert-NoSecrets '.env.example' ([Text.Encoding]::UTF8.GetBytes('APP_' + 'KEY=' + $sample)) $emptyValues } catch { $rejected = $true }
Assert-ExportCheck $rejected 'reject populated sanitized template'
Assert-NoSecrets 'docs/example.md' ([Text.Encoding]::UTF8.GetBytes($npmField + '=${NPM_TOKEN}')) $emptyValues
Assert-ExportCheck $true 'allow a credential-free environment reference'


# Additional direct-assignment and source-policy regressions. All values are synthetic.
foreach ($field in @(('UNEXPECTED_' + 'PASSWORD'), ('service_' + 'secret'), ('Custom' + 'PasswordValue'), ('lower_' + 'passwd'), ('TOKEN_' + 'VALUE'))) {
    foreach ($form in @(($field + '=' + $sample), ($field.ToLowerInvariant() + ': "' + $sample + '"'), ("'" + $field + "' => '" + $sample + "'"), ($field.ToUpperInvariant() + ' = ' + $sample))) {
        $rejected = $false
        try { Assert-NoSecrets 'docs/probe.txt' ([Text.Encoding]::UTF8.GetBytes($form)) $emptyValues } catch { $rejected = $true }
        Assert-ExportCheck $rejected 'reject unknown quoted or unquoted secret assignment'
    }
}
foreach ($scheme in @('mysql', 'redis', 'amqp', 'mongodb', 'ftp')) {
    $content = $scheme + '://' + 'synthetic-user:synthetic-pass@host.example.invalid'
    $rejected = $false
    try { Assert-NoSecrets 'docs/probe.txt' ([Text.Encoding]::UTF8.GetBytes($content)) $emptyValues } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'reject credential URL independent of scheme'
}
foreach ($path in @('docs/.env.example', 'docs/.env.local', 'nested/.npmrc.ci', 'nested/.yarnrc.yml', 'nested/.pnpmrc', 'nested/.pypirc', 'docs/mcp_config.private.json', 'nested/auth.json', 'docs/private.p12', 'database/local.sql', 'storage/app/private/photo.jpg')) {
    Assert-ExportCheck (-not (Test-ExportPath $path)) 'nested private path excluded from export'
    Assert-ExportCheck (-not (Test-SourceControlPath $path)) 'nested private path rejected from Git source'
}
foreach ($path in @('.env.example', '.env.testing.pgsql.example', 'LICENSE', 'docs/example.md', '.github/workflows/ci.yml', '.npmrc', '.agents/mcp_config.json', 'bootstrap/cache/.gitignore')) {
    Assert-ExportCheck (Test-SourceControlPath $path) 'preserve legitimate source and reviewed exceptions'
}
Assert-ExportCheck (-not (Test-ExportPath 'LICENSE')) 'Git source policy is independent of narrow export allow-list'
Assert-SanitizedSourceException '.npmrc' ([Text.Encoding]::UTF8.GetBytes((@('ignore-scripts=true', 'audit=false') -join [Environment]::NewLine)))
Assert-ExportCheck $true 'allow only public root registry flags'
Assert-SanitizedSourceException '.agents/mcp_config.json' ([Text.Encoding]::UTF8.GetBytes('{"mcpServers":{"laravel-boost":{"command":"php","args":["artisan","boost:mcp"]}}}'))
Assert-ExportCheck $true 'allow expected local Boost configuration'
$badRegistry = 'registry=https://registry.example.invalid'
$rejected = $false
try { Assert-SanitizedSourceException '.npmrc' ([Text.Encoding]::UTF8.GetBytes($badRegistry)) } catch { $rejected = $true }
Assert-ExportCheck $rejected 'reject unreviewed root registry configuration'
$rejected = $false
try { Assert-SanitizedSourceException '.agents/mcp_config.json' ([Text.Encoding]::UTF8.GetBytes('{"mcpServers":{},"env":{}}')) } catch { $rejected = $true }
Assert-ExportCheck $rejected 'reject changed MCP exception schema'
foreach ($content in @(
    ('DB_' + 'PASSWORD' + '=' + '$' + '{DB_PASSWORD}'),
    ('DB_' + 'PASSWORD' + '=""'),
    ("'password' " + "=> env('DB_PASSWORD', '')"),
    ("'validate_csrf_" + "token' => Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class"),
    ('"ext-tokenizer": "*"'),
    ("'password' " + "=> 'hashed'")
)) {
    Assert-NoSecrets 'docs/example.md' ([Text.Encoding]::UTF8.GetBytes($content)) $emptyValues
    Assert-ExportCheck $true 'preserve references types casts and non-secret package metadata'
}
$rejected = $false
try { Assert-NoSecrets 'docs/probe.txt' ([Text.Encoding]::UTF8.GetBytes(('DB_' + 'PASSWORD' + '=' + "'" + '$' + "notAnEnvironmentReference'"))) $emptyValues } catch { $rejected = $true }
Assert-ExportCheck $rejected 'quoted dollar-prefixed literal is not an automatic dynamic reference'
$ordinal = @(Get-OrdinalSourcePaths @('app/Case.php', 'app/case.php', 'app/Case.php'))
Assert-ExportCheck ($ordinal.Count -eq 2) 'preserve case-distinct Linux source names'
foreach ($duplicate in @('{"mcpServers":{},"mcpServers":{"laravel-boost":{"command":"php","args":["artisan","boost:mcp"]}}}', '{"mcpServers":{"laravel-boost":{"command":"other","command":"php","args":["artisan","boost:mcp"]}}}')) {
    $rejected = $false
    try { Assert-SanitizedSourceException '.agents/mcp_config.json' ([Text.Encoding]::UTF8.GetBytes($duplicate)) } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'reject duplicate MCP properties before JSON normalization'
}
foreach ($function in @('env', 'config', 'getenv')) {
    foreach ($fallback in @(("'" + $sample + "'"), $sample)) {
        $content = "'password' " + '=> ' + $function + "('PRIVATE_FIELD', " + $fallback + ')'
        $rejected = $false
        try { Assert-NoSecrets 'docs/probe.txt' ([Text.Encoding]::UTF8.GetBytes($content)) $emptyValues } catch { $rejected = $true }
        Assert-ExportCheck $rejected 'reject hardcoded credentials concealed in dynamic fallback'
    }
}
$script:linkChecks = @()

$tempBase = [IO.Path]::GetFullPath([IO.Path]::GetTempPath())
$fixtureRoot = Join-Path $tempBase ('PixeraExportTests-' + [guid]::NewGuid().ToString('N'))
try {
    [void] [IO.Directory]::CreateDirectory((Join-Path $fixtureRoot 'scripts'))
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'export-source.ps1') -Destination (Join-Path $fixtureRoot 'scripts/export-source.ps1')
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'source-export-policy.ps1') -Destination (Join-Path $fixtureRoot 'scripts/source-export-policy.ps1')
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'check-source-security.ps1') -Destination (Join-Path $fixtureRoot 'scripts/check-source-security.ps1')
    $fixtureFiles = @{
        'composer.json' = '{}'
        'composer.lock' = '{}'
        'artisan' = 'synthetic fixture only'
        'docs/testing/testing-strategy.md' = '# Synthetic testing guide'
        '.env.example' = 'APP_NAME=Pixera'
        '.env.testing.pgsql.example' = 'PGSQL_TEST_APPROVED=no'
        '.github/workflows/ci.yml' = 'name: Synthetic CI'
        '.github/workflows/unapproved.yml' = 'name: Excluded'
        '.npmrc' = ('//registry.example.invalid/:' + $registryField + '=' + $sample)
        'docs/.npmrc' = ('//registry.example.invalid/:' + $registryField + '="' + $sample + '"')
        '.env' = ('APP_' + 'KEY=' + $sample)
        '.env.testing.pgsql' = ('PGSQL_TEST_' + 'PASSWORD' + '=' + $sample)
        'docs/server.key' = ('-----BEGIN ' + 'PRIVATE KEY-----')
        'database/runtime.sqlite' = 'synthetic runtime data'
        'bootstrap/cache/config.php' = 'synthetic generated cache'
        'storage/logs/example.log' = 'synthetic log'
        'old.zip' = 'synthetic old archive'
        'storage/logs/.gitignore' = "*`n!.gitignore"
    }
    foreach ($relative in $fixtureFiles.Keys) {
        $full = Join-Path $fixtureRoot $relative
        [void] [IO.Directory]::CreateDirectory((Split-Path -Parent $full))
        [IO.File]::WriteAllText($full, $fixtureFiles[$relative], [Text.UTF8Encoding]::new($false))
    }
    & git init --quiet $fixtureRoot
    if ($LASTEXITCODE -ne 0) { throw 'Cannot initialize isolated synthetic Git fixture.' }
    & (Join-Path $fixtureRoot 'scripts/export-source.ps1') | Out-Null
    $zipPath = Join-Path $fixtureRoot 'pixera-source.zip'
    Assert-ExportCheck (Test-Path -LiteralPath $zipPath) 'create a synthetic source archive'
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zip = [IO.Compression.ZipFile]::OpenRead($zipPath)
    try {
        $members = @($zip.Entries | Where-Object { -not $_.FullName.EndsWith('/') } | ForEach-Object FullName)
        Assert-ExportCheck ($members -contains '.github/workflows/ci.yml') 'include the exact CI workflow'
        Assert-ExportCheck ($members -contains '.env.example') 'include the sanitized environment template'
        Assert-ExportCheck ($members -contains 'storage/logs/.gitignore') 'retain directory placeholders'
        foreach ($member in $members) {
            Assert-ExportCheck (Test-ExportPath $member) 'all archive files satisfy the policy'
        }
        foreach ($excluded in @('.npmrc', 'docs/.npmrc', '.env', '.env.testing.pgsql', 'docs/server.key', 'database/runtime.sqlite', 'bootstrap/cache/config.php', 'storage/logs/example.log', 'old.zip', '.github/workflows/unapproved.yml')) {
            Assert-ExportCheck ($members -notcontains $excluded) "archive excludes $excluded"
        }
    } finally { $zip.Dispose() }
    [IO.File]::WriteAllText((Join-Path $fixtureRoot 'docs/probe.txt'), $cases[0], [Text.UTF8Encoding]::new($false))
    $rejected = $false
    try { & (Join-Path $fixtureRoot 'scripts/export-source.ps1') -OutputPath 'rejected.zip' | Out-Null } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'fail the full export for a credential in an otherwise allowed file'
    Assert-ExportCheck (-not (Test-Path -LiteralPath (Join-Path $fixtureRoot 'rejected.zip'))) 'never publish a rejected archive'

    # Existing archives survive repeated/default export attempts byte-for-byte.
    $before = (Get-FileHash -LiteralPath $zipPath -Algorithm SHA256).Hash
    $rejected = $false
    try { & (Join-Path $fixtureRoot 'scripts/export-source.ps1') | Out-Null } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'existing output refused'
    Assert-ExportCheck ((Get-FileHash -LiteralPath $zipPath -Algorithm SHA256).Hash -eq $before) 'existing output bytes preserved'
    foreach ($badOutput in @('../outside.zip', 'nested/output.zip', 'output.txt')) {
        $rejected = $false
        try { & (Join-Path $fixtureRoot 'scripts/export-source.ps1') -OutputPath $badOutput | Out-Null } catch { $rejected = $true }
        Assert-ExportCheck $rejected 'invalid destination refused before writing'
    }

    # Verify private-value loading through the actual exporter, not a supplied set.
    $unknownField = 'CUSTOM_' + 'PASSWORD'
    [IO.File]::WriteAllText((Join-Path $fixtureRoot '.env'), $unknownField + '=' + $sample, [Text.UTF8Encoding]::new($false))
    [IO.File]::WriteAllText((Join-Path $fixtureRoot 'docs/probe.txt'), 'embedded ' + $sample, [Text.UTF8Encoding]::new($false))
    $rejected = $false
    try { & (Join-Path $fixtureRoot 'scripts/export-source.ps1') -OutputPath 'private-probe.zip' | Out-Null } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'actual environment loading detects embedded unknown private value'
    Assert-ExportCheck (-not (Test-Path -LiteralPath (Join-Path $fixtureRoot 'private-probe.zip'))) 'rejected private value never published'
    Remove-Item -LiteralPath (Join-Path $fixtureRoot 'docs/probe.txt')

    # Real index checks: a private file remains detectable after it is ignored.
    [IO.File]::WriteAllText((Join-Path $fixtureRoot '.gitignore'), (@('.env', '.npmrc*', 'mcp_config.json') -join [Environment]::NewLine), [Text.UTF8Encoding]::new($false))
    & git -C $fixtureRoot add -- composer.json scripts
    if ($LASTEXITCODE -ne 0) { throw 'Cannot stage public synthetic fixture files.' }
    & (Join-Path $fixtureRoot 'scripts/check-source-security.ps1') -TrackedOnly | Out-Null
    Assert-ExportCheck $true 'clean tracked fixture passes source gate'
    & git -C $fixtureRoot add -f -- .env
    if ($LASTEXITCODE -ne 0) { throw 'Cannot stage the synthetic ignored-path regression.' }
    $rejected = $false
    try { & (Join-Path $fixtureRoot 'scripts/check-source-security.ps1') -TrackedOnly | Out-Null } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'tracked ignored private environment is rejected'
    $trackedOnly = @(Get-SourceInventory $fixtureRoot $true)
    Assert-ExportCheck ($trackedOnly -contains '.env') 'tracked inventory does not trust ignore exclusions'

    # Central verified-file helper rejects linked files and directory ancestors.
    $target = Join-Path $fixtureRoot 'link-target'
    [void] [IO.Directory]::CreateDirectory($target)
    [IO.File]::WriteAllText((Join-Path $target 'probe.txt'), 'synthetic link target', [Text.UTF8Encoding]::new($false))
    $parentLink = Join-Path $fixtureRoot 'docs/linked-parent'
    $kind = $(if ($IsWindows) { 'Junction' } else { 'SymbolicLink' })
    [void] (New-Item -ItemType $kind -Path $parentLink -Target $target)
    try {
        $rejected = $false
        try { [void] (Get-VerifiedSourceFile $fixtureRoot 'docs/linked-parent/probe.txt') } catch { $rejected = $true }
        Assert-ExportCheck $rejected 'linked source parent rejected'
        $script:linkChecks += 'Parent link passed'
    } finally { Remove-Item -LiteralPath $parentLink -Force }
    $fileLink = Join-Path $fixtureRoot 'docs/linked-file.txt'
    $created = $false
    try {
        try { [void] (New-Item -ItemType SymbolicLink -Path $fileLink -Target (Join-Path $target 'probe.txt') -ErrorAction Stop); $created = $true }
        catch { $script:linkChecks += 'File symlink unavailable: host privilege limitation' }
        if ($created) {
            $rejected = $false
            try { [void] (Get-VerifiedSourceFile $fixtureRoot 'docs/linked-file.txt') } catch { $rejected = $true }
            Assert-ExportCheck $rejected 'linked source file rejected'
            $script:linkChecks += 'File symlink passed'
        }
    } finally { if ($created) { Remove-Item -LiteralPath $fileLink -Force } }

} finally {
    $resolved = [IO.Path]::GetFullPath($fixtureRoot)
    if (-not $resolved.StartsWith($tempBase, [StringComparison]::OrdinalIgnoreCase) -or [IO.Path]::GetFileName($resolved) -notmatch '^PixeraExportTests-[a-f0-9]{32}$') {
        throw 'Refusing cleanup outside the verified synthetic fixture directory.'
    }
    if (Test-Path -LiteralPath $resolved) { Remove-Item -LiteralPath $resolved -Recurse -Force }
}
[pscustomobject]@{ Checks = $script:checks; Result = 'Passed'; Fixtures = 'Synthetic only'; LinkCoverage = ($script:linkChecks -join '; ') }
