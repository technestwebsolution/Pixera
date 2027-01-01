<?php

use Symfony\Component\Process\Process;

it('rejects unapproved commands and arguments before accessing worker resources', function (string $command, string ...$arguments) {
    $process = new Process(['bash', base_path('scripts/pixera-production-worker'), $command, ...$arguments]);
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toBe('')
        ->and($process->getErrorOutput())->toBe('');
})->with([
    'unknown command' => ['shell'],
    'missing sha' => ['sync'],
    'path' => ['sync', '/tmp/release'],
    'ref' => ['cutover', 'refs/heads/production'],
    'extra argument' => ['verify', str_repeat('a', 40), '--force'],
    'run arguments' => ['run', 'anything'],
    'uppercase sha' => ['cutover', str_repeat('A', 40)],
])->skip(PHP_OS_FAMILY === 'Windows', 'The production helper requires Linux Bash.');
