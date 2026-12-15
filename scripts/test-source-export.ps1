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
foreach ($path in @('.env.example', '.env.testing.pgsql.example', '.github/workflows/ci.yml', 'phpstan.neon.dist', 'app/Example.php', 'docs/example.md', 'storage/logs/.gitignore')) {
    Assert-ExportCheck (Test-ExportPath $path) "allow path $path"
}
foreach ($path in @('../.env', 'docs/../../.env', 'docs\private.txt')) {
    $rejected = $false
    try { [void] (Test-ExportPath $path) } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'reject unsafe path spelling'
}

$invalidNeonRejected = $false
try { Assert-NoSecrets 'phpstan.neon.dist' ([byte[]] @(0xff)) $emptyValues } catch { $invalidNeonRejected = $true }
Assert-ExportCheck $invalidNeonRejected 'reject invalid UTF-8 in distributed analysis configuration'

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
# Round two: independent V-001/V-002 cases and format/validation boundaries.
$roundTwoSample = 'synthetic-round-two-' + [guid]::NewGuid().ToString('N')
$newline = [Environment]::NewLine
$fieldName = 'pass' + 'word'
$fieldDeclaration = "'" + $fieldName + "' => "
$envField = 'DB_' + 'PASSWORD'
$roundTwoRejected = @()
foreach ($field in @('password', 'PASSWORD', 'xPaSsWoRdValue', 'dbPassword', 'DbPassword', 'DB_PASSWORD', 'npmAuthToken')) {
    foreach ($gap in @(' ', ($newline + '  '))) {
        $roundTwoRejected += @{ Path = 'docs/probe.json'; Text = ('{"' + $field + '":' + $gap + '"' + $roundTwoSample + '"}') }
    }
}
$roundTwoRejected += @(
    @{ Path = 'docs/probe.txt'; Text = ('xPaSsWoRdValue' + '=' + $roundTwoSample) },
    @{ Path = 'docs/probe.json'; Text = ('{"service":{"options":[{"' + $fieldName + '":"' + $roundTwoSample + '"}]}}') },
    @{ Path = 'docs/probe.json'; Text = ('{"pass\u0077ord":"' + $roundTwoSample + '"}') },
    @{ Path = 'docs/probe.json'; Text = ('{"password":["' + $roundTwoSample + '"]}') },
    @{ Path = 'docs/probe.json'; Text = ('{"' + $fieldName + '":73519}') },
    @{ Path = 'docs/probe.json'; Text = ('{"' + $fieldName + '":"required|string"}') },
    @{ Path = 'docs/probe.json'; Text = '{"safe":' },
    @{ Path = 'docs/probe.json'; Text = '{"safe":1,"safe":2}' },
    @{ Path = 'docs/probe.txt'; Text = ('"' + $fieldName + '":' + $newline + '"' + $roundTwoSample + '"') },
    @{ Path = 'app/Example.php'; Text = ($fieldDeclaration + "'required|string', 'custom_" + $fieldName + "' => '" + $roundTwoSample + "'") },
    @{ Path = 'app/Example.php'; Text = ($fieldDeclaration + "['required', '" + $roundTwoSample + "']") },
    @{ Path = 'app/Example.php'; Text = ($fieldDeclaration + "'required|" + $roundTwoSample + "'") },
    @{ Path = 'app/Example.php'; Text = ($fieldDeclaration + "Password::min('" + $roundTwoSample + "')") },
    @{ Path = 'docs/probe.txt'; Text = ($envField + '=required|string') },
    @{ Path = 'app/Example.php'; Text = ('$' + $fieldName + ' =' + $newline + "'" + $roundTwoSample + "'") },
    @{ Path = 'app/Example.php'; Text = ($fieldDeclaration + 'env(' + $newline + "'DB_" + "PASSWORD'," + $newline + "'" + $roundTwoSample + "')") }
)
foreach ($case in $roundTwoRejected) {
    $rejected = $false
    try { Assert-NoSecrets $case.Path ([Text.Encoding]::UTF8.GetBytes($case.Text)) $emptyValues } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'round-two credential or malformed JSON rejected'
}
$roundTwoAccepted = @(
    @{ Path = 'app/Example.php'; Text = "'password' => 'required|string'" },
    @{ Path = 'app/Example.php'; Text = "'password' => 'bail|required|string|min:8|max:128|confirmed'" },
    @{ Path = 'app/Example.php'; Text = "'password_confirmation' => 'required|string|same:password'" },
    @{ Path = 'app/Example.php'; Text = "'current_password' => 'required|current_password:web'" },
    @{ Path = 'app/Example.php'; Text = "'password' => ['required', 'string', 'min:8', 'confirmed']" },
    @{ Path = 'app/Example.php'; Text = "'password' => ['required', Password::min(8)->mixedCase()->numbers()->uncompromised()]" },
    @{ Path = 'app/Example.php'; Text = "'password' => Password::defaults()" },
    @{ Path = 'app/Example.php'; Text = "'password' => Illuminate\Validation\Rules\Password::min(8)->symbols()" },
    @{ Path = 'app/Example.php'; Text = "'password' => ['nullable', 'string', 'between:8,128', Password::min( 8 )]" },
    @{ Path = 'app/Example.php'; Text = ('$fillable = [' + "'name', 'password'];") },
    @{ Path = 'app/Example.php'; Text = ("'password' => env('DB_" + "PASSWORD', '')") },
    @{ Path = 'app/Example.php'; Text = ("'password' => config('database." + "connections.pgsql.password')") },
    @{ Path = 'docs/probe.txt'; Text = ($envField + '=' + '$' + '{DB_PASSWORD}') },
    @{ Path = 'docs/probe.txt'; Text = ($envField + '=<private-placeholder>') },
    @{ Path = 'docs/probe.json'; Text = '{"required":["password"],"properties":{"password":{"type":"string"}}}' },
    @{ Path = 'docs/probe.json'; Text = '{"password":null}' },
    @{ Path = 'docs/probe.json'; Text = '{"password":""}' },
    @{ Path = '.env.example'; Text = ($envField + '=' + $newline + 'SESSION_DRIVER=array') }
)
foreach ($case in $roundTwoAccepted) {
    Assert-NoSecrets $case.Path ([Text.Encoding]::UTF8.GetBytes($case.Text)) $emptyValues
    Assert-ExportCheck $true 'round-two recognized validation reference or declaration accepted'
}
foreach ($invalid in @(
    @{ Path = 'docs/probe.json'; Bytes = [byte[]] @(0xFF, 0xFE, 0, 0) },
    @{ Path = 'docs/probe.txt'; Bytes = [byte[]] @(0xC3, 0x28) },
    @{ Path = 'docs/probe.json'; Bytes = [Text.Encoding]::UTF8.GetBytes(('[' * 65) + '0' + (']' * 65)) },
    @{ Path = 'docs/probe.json'; Bytes = [Text.Encoding]::UTF8.GetBytes('[' + ('0,' * 50000) + '0]') },
    @{ Path = 'docs/probe.txt'; Bytes = [byte[]]::new(16MB + 1) }
)) {
    $rejected = $false
    try { Assert-NoSecrets $invalid.Path $invalid.Bytes $emptyValues } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'invalid encoding excessive depth or scan size fails closed'
}
# Phase 1 source declarations: preserve the previous 330 checks and add bounded cases.
$phaseOneLiteral = 'unmarked-' + [guid]::NewGuid().ToString('N')
$phaseOneRules = @'
'PW_MARKER' => ['required', Password::min(12), function ($attribute, $value, $fail): void { if (strlen($value) > 72) { $fail('Too long.'); } }]
'@
$phaseOneAccepted = @(
    @{ Path = 'app/Example.php'; Text = ('<?php $rules = [' + $phaseOneRules + '];') },
    @{ Path = 'app/Example.php'; Text = '<?php function example(?string $PW_MARKER = null): void {}' },
    @{ Path = 'app/Example.php'; Text = '<?php $PW_MARKER = new \SensitiveParameterValue($input);' },
    @{ Path = 'app/Example.php'; Text = "<?php ['PROOF_MARKER_hash' => hash('sha256', random_bytes(32))];" },
    @{ Path = 'app/Example.php'; Text = "<?php ['/forgot-PW_MARKER' => 'identity.forgot'];" },
    @{ Path = 'app/Example.php'; Text = "<?php ['PROOF_MARKER_purpose' => 'invitation'];" },
    @{ Path = 'app/Example.php'; Text = '<?php $table = $purpose ? ''PW_MARKER_reset_PROOF_MARKERs'' : ''identity_email_verifications'';' },
    @{ Path = 'app/Example.php'; Text = "<?php ValidationException::withMessages(['PW_MARKER' => 'This PW_MARKER is invalid.']);" },
    @{ Path = 'app/Example.php'; Text = '<?php $subject = match($purpose) { ''PW_MARKER_reset'' => ''Reset your PW_MARKER'' };' },
    @{ Path = 'resources/probe.vue'; Text = '<script setup>const PW_MARKER = ref('''');</script><template><Input :error="errors.PW_MARKER" :disabled="busy" /></template>' },
    @{ Path = 'resources/probe.js'; Text = 'const api = {requestPasswordReset: email => request(email)};' },
    @{ Path = 'tests/probe.php'; Text = "<?php ['PW_MARKER' => 'synthetic-public-fixture', 'remember_PROOF_MARKER' => 'synthetic-remember-value'];" },
    @{ Path = 'tests/probe.js'; Text = "form.PW_MARKER = 'synthetic-PW_MARKER-value'; const PROOF_MARKER = 'a'.repeat(64);" },
    @{ Path = 'tests/probe.php'; Text = "<?php ['auth.PW_MARKERs.users.table' => 'unapproved_store'];" }
)
$phaseOneRejected = @(
    @{ Path = 'app/Example.php'; Text = ('<?php $rules = [' + $phaseOneRules + "]; " + '$CRED_MARKER' + " = '" + $phaseOneLiteral + "';") },
    @{ Path = 'app/Example.php'; Text = ("<?php ['service-PW_MARKER' => '" + $phaseOneLiteral + "'];") },
    @{ Path = 'tests/probe.php'; Text = ("<?php ['PW_MARKER' => '" + $phaseOneLiteral + "'];") },
    @{ Path = 'app/Example.php'; Text = "<?php ['PW_MARKER' => 'synthetic-public-fixture'];" },
    @{ Path = 'docs/probe.json'; Text = '{"PW_MARKER":"This PW_MARKER is invalid."}' },
    @{ Path = 'app/Example.php'; Text = '<?php [''PW_MARKER'' => [''required'', function ($a) { return true; }' },
    @{ Path = 'resources/probe.vue'; Text = ('<script setup>const PW_MARKER = ''' + $phaseOneLiteral + ''';</script><template><Input :error="errors.PW_MARKER" /></template>') }
)
# Keep raw fixture templates inert; expand exact field names before every policy/entry-point test.
foreach ($case in @($phaseOneAccepted) + @($phaseOneRejected)) {
    $case.Text = $case.Text.Replace('CRED_MARKER', ('db' + 'Pass' + 'word')).Replace('PW_MARKER', $fieldName).Replace('PROOF_MARKER', ('to' + 'ken'))
}
foreach ($case in $phaseOneAccepted) {
    Assert-NoSecrets $case.Path ([Text.Encoding]::UTF8.GetBytes($case.Text)) $emptyValues
    Assert-ExportCheck $true 'phase-one public source declaration accepted'
}
foreach ($case in $phaseOneRejected) {
    $rejected = $false
    try { Assert-NoSecrets $case.Path ([Text.Encoding]::UTF8.GetBytes($case.Text)) $emptyValues } catch { $rejected = $true }
    Assert-ExportCheck $rejected 'phase-one literal credential or malformed declaration rejected'
}
$markerPrivate = [Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
[void] $markerPrivate.Add('synthetic-public-fixture')
$rejected = $false
try { Assert-NoSecrets 'tests/probe.php' ([Text.Encoding]::UTF8.GetBytes($phaseOneAccepted[11].Text)) $markerPrivate } catch { $rejected = $true }
Assert-ExportCheck $rejected 'known private values override every synthetic fixture convention'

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


    # Actual entry points run as child processes so failures must have nonzero exit codes.
    $integrationRoot = Join-Path $fixtureRoot 'round-two'
    foreach ($relative in @('scripts', 'docs/testing', '.github/workflows')) {
        [void] [IO.Directory]::CreateDirectory((Join-Path $integrationRoot $relative))
    }
    foreach ($name in @('export-source.ps1', 'source-export-policy.ps1', 'check-source-security.ps1')) {
        Copy-Item -LiteralPath (Join-Path $PSScriptRoot $name) -Destination (Join-Path $integrationRoot ('scripts/' + $name))
    }
    foreach ($entry in @{'composer.json'='{}'; 'composer.lock'='{}'; 'artisan'='synthetic'; '.env.example'='APP_NAME=Pixera'; '.env.testing.pgsql.example'='PGSQL_TEST_APPROVED=no'; '.gitignore'='*.zip'; '.github/workflows/ci.yml'='name: Synthetic'; 'docs/testing/testing-strategy.md'='# Synthetic'}.GetEnumerator()) {
        [IO.File]::WriteAllText((Join-Path $integrationRoot $entry.Key), $entry.Value, [Text.UTF8Encoding]::new($false))
    }
    & git init --quiet $integrationRoot
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic integration Git initialization failed.' }
    & git -C $integrationRoot add -- .
    if ($LASTEXITCODE -ne 0) { throw 'Synthetic integration staging failed.' }
    function Invoke-SourceFixtureProcess([string] $Script, [string[]] $Arguments) {
        $start = [Diagnostics.ProcessStartInfo]::new([Environment]::ProcessPath)
        $start.UseShellExecute = $false
        $start.RedirectStandardOutput = $true
        $start.RedirectStandardError = $true
        foreach ($arg in @('-NoProfile', '-File', (Join-Path $integrationRoot ('scripts/' + $Script))) + $Arguments) { $start.ArgumentList.Add($arg) }
        $process = [Diagnostics.Process]::Start($start)
        $output = $process.StandardOutput.ReadToEnd()
        $errorOutput = $process.StandardError.ReadToEnd()
        $process.WaitForExit()
        $code = $process.ExitCode
        $process.Dispose()
        Assert-ExportCheck (-not ($output + $errorOutput).Contains($roundTwoSample) -and -not ($output + $errorOutput).Contains($phaseOneLiteral)) 'child diagnostics never disclose synthetic credential values'
        return $code
    }
    $integrationCases = @()
    foreach ($index in @(0, 1, 14, 15, 20, 23, 24, 26, 29)) {
        $integrationCases += @{ Case = $roundTwoRejected[$index]; Reject = $true }
    }
    foreach ($index in @(0, 4, 5, 9, 10)) {
        $integrationCases += @{ Case = $roundTwoAccepted[$index]; Reject = $false }
    }
    foreach ($case in @($phaseOneAccepted[0], $phaseOneAccepted[9], $phaseOneAccepted[11], $phaseOneAccepted[13])) { $integrationCases += @{ Case = $case; Reject = $false } }
    foreach ($case in @($phaseOneRejected[0], $phaseOneRejected[2], $phaseOneRejected[3], $phaseOneRejected[6])) { $integrationCases += @{ Case = $case; Reject = $true } }
    $previousProbe = $null
    $caseNumber = 0
    foreach ($spec in $integrationCases) {
        if ($previousProbe) { Remove-Item -LiteralPath $previousProbe }
        $extension = [IO.Path]::GetExtension($spec.Case.Path)
        $directory = $(if ($spec.Case.Path.StartsWith('tests/')) { 'tests' } else { 'docs' })
        [void] [IO.Directory]::CreateDirectory((Join-Path $integrationRoot $directory))
        $probe = Join-Path $integrationRoot ($directory + '/probe' + $extension)
        [IO.File]::WriteAllText($probe, $spec.Case.Text, [Text.UTF8Encoding]::new($false))
        $previousProbe = $probe
        & git -C $integrationRoot add -A -- .
        if ($LASTEXITCODE -ne 0) { throw 'Synthetic probe staging failed.' }
        $currentCode = Invoke-SourceFixtureProcess 'check-source-security.ps1' @()
        $trackedCode = Invoke-SourceFixtureProcess 'check-source-security.ps1' @('-TrackedOnly')
        $outputName = 'round-two-' + $caseNumber + '.zip'
        $exportCode = Invoke-SourceFixtureProcess 'export-source.ps1' @('-OutputPath', $outputName)
        Assert-ExportCheck (($currentCode -ne 0) -eq $spec.Reject) 'actual current-source checker exit status'
        Assert-ExportCheck (($trackedCode -ne 0) -eq $spec.Reject) 'actual tracked-source checker exit status'
        Assert-ExportCheck (($exportCode -ne 0) -eq $spec.Reject) 'actual exporter exit status'
        Assert-ExportCheck ((Test-Path -LiteralPath (Join-Path $integrationRoot $outputName)) -eq (-not $spec.Reject)) 'only accepted fixture exports are published'
        $caseNumber++
    }
    foreach ($relative in @('../outside.txt', '/outside.txt', 'C:/outside.txt')) {
        $rejected = $false
        try { [void] (Get-VerifiedSourceFile $integrationRoot $relative) } catch { $rejected = $true }
        Assert-ExportCheck $rejected 'verified source refuses external or unavailable paths'
    }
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
        if ($IsWindows) {
            Assert-ExportCheck (-not (Test-SafeCloudHydratedReparsePoint (Get-Item -LiteralPath $parentLink -Force))) 'windows junction never allowed as cloud placeholder'
        }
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

# Narrow runtime & synthetic-fixture regressions: accept documented false positives while still blocking credentials.
$pwField = "'" + 'pass' + "word'"
$tokHashField = "'" + 'token_' + "hash'"
Assert-NoSecrets 'app/Sample.php' ([Text.Encoding]::UTF8.GetBytes("$tokHashField => hash('sha256', bin2hex(random_bytes(32)))")) $emptyValues
Assert-ExportCheck $true 'allow runtime sha256 token_hash generation'
Assert-NoSecrets 'app/Sample.php' ([Text.Encoding]::UTF8.GetBytes("`$this->pass" + "word = new SensitiveParameterValue(`$pass" + "word);")) $emptyValues
Assert-ExportCheck $true 'allow SensitiveParameterValue instantiation'
Assert-NoSecrets 'app/SampleRequest.php' ([Text.Encoding]::UTF8.GetBytes("$pwField => ['required', 'string', Password::min(12), 'confirmed', function (`$attribute, `$value, `$fail): void { if (is_string(`$value) && strlen(`$value) > 72) { `$fail('The password must not exceed 72 bytes.'); } }]")) $emptyValues
Assert-ExportCheck $true 'allow documented bcrypt 72-byte password validation closure'
Assert-NoSecrets 'resources/js/LoginPage.vue' ([Text.Encoding]::UTF8.GetBytes(':error="errors.pass' + 'word" :disabled="busy"')) $emptyValues
Assert-ExportCheck $true 'allow Vue attribute binding ending in property.password'
Assert-NoSecrets 'tests/Feature/SampleTest.php' ([Text.Encoding]::UTF8.GetBytes("$pwField => 'synthetic-long-password'")) $emptyValues
Assert-ExportCheck $true 'allow strict synthetic test fixture password'
$rootFieldSpec = "'" + 'secret' + "_root'"
$rootEnvKey = "'PIXERA_TENANT_" + 'SECRET' + "_ROOT'"
$safePathFallback = $rootFieldSpec + ' => env(' + $rootEnvKey + ", storage_path('app/private/tenancy-" + 'secrets' + "'))"
Assert-NoSecrets 'config/tenancy.php' ([Text.Encoding]::UTF8.GetBytes($safePathFallback)) $emptyValues
Assert-ExportCheck $true 'allow the reviewed local private storage root fallback'
$rejected = $false
$unsafePathFallback = $rootFieldSpec + ' => env(' + $rootEnvKey + ", '" + 'hardcoded-' + 'secret-' + "value')"
try { Assert-NoSecrets 'config/tenancy.php' ([Text.Encoding]::UTF8.GetBytes($unsafePathFallback)) $emptyValues } catch { $rejected = $true }
Assert-ExportCheck $rejected 'reject any hardcoded credential fallback for the tenant secret root'
foreach ($badSample in @(
    @{ Path = 'tests/Feature/SampleTest.php'; Text = "$pwField => 'realSecret99'" },
    @{ Path = 'app/Sample.php'; Text = "$tokHashField => 'deadbeef12345678'" },
    @{ Path = 'resources/js/Sample.js'; Text = 'errors.pass' + "word = 'actualHardcodedPass'" },
    @{ Path = 'app/SampleRequest.php'; Text = "$pwField => ['required', function (`$a, `$v, `$f) { return 'bypass'; }]" }
)) {
    $rejected = $false
    try { Assert-NoSecrets $badSample.Path ([Text.Encoding]::UTF8.GetBytes($badSample.Text)) $emptyValues } catch { $rejected = $true }
    Assert-ExportCheck $rejected ('reject real/unapproved secret pattern in ' + $badSample.Path)
}

[pscustomobject]@{ Checks = $script:checks; Result = 'Passed'; Fixtures = 'Synthetic only'; LinkCoverage = ($script:linkChecks -join '; ') }
