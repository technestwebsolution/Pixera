<?php

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantSecrets;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Question\Question;

require dirname(__DIR__).'/vendor/autoload.php';

try {
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $kind = $argv[1] ?? '';
    if (PHP_SAPI !== 'cli' || ! stream_isatty(STDIN) || app()->environment() !== 'production'
        || ! config('tenancy.shared_runtime_vault') || ! config('tenancy.provisioning.enabled')
        || ! in_array($kind, ['provisioner', 'migrator', 'backup'], true)) {
        throw new RuntimeException;
    }
    $reference = config('tenancy.provisioning.'.$kind.'_reference');
    $helper = new QuestionHelper;
    $input = new ArgvInput;
    $output = new ConsoleOutput;
    $username = $helper->ask($input, $output, new Question('Existing PostgreSQL role: '));
    $question = (new Question('Existing role password: '))->setHidden(true)->setHiddenFallback(false);
    $password = $helper->ask($input, $output, $question);
    if (! is_string($username) || ! preg_match('/\Apixera_[a-z0-9_]+\z/', $username)
        || ! is_string($password) || $password === '' || ! is_string($reference)) {
        throw new RuntimeException;
    }
    app(TenantSecrets::class)->createOperational($reference, ['username' => $username, 'password' => $password, 'database' => 'postgres']);
    echo "Operational secret installed.\n";
} catch (Throwable) {
    fwrite(STDERR, "Operational secret installation failed.\n");
    exit(1);
}
