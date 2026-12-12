<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\IdentityAndOrganizations\Services\ProvisionPlatformAdministrator;
use Illuminate\Console\Command;

final class CreatePlatformAdministrator extends Command
{
    protected $signature = 'pixera:platform-admin:create';

    protected $description = 'Interactively provision the first platform administrator after operational approval';

    public function handle(ProvisionPlatformAdministrator $provision): int
    {
        if (! $this->input->isInteractive() || config('platform.provisioning_enabled') !== true) {
            $this->error('Interactive, explicitly enabled initial provisioning is required.');

            return self::FAILURE;
        }
        try {
            $name = $this->ask('Full name');
            $email = $this->ask('Email address');
            $password = $this->secret('Password');
            $confirmation = $this->secret('Confirm password');
            if (! is_string($name) || ! is_string($email) || ! is_string($password) || ! is_string($confirmation)) {
                throw new \RuntimeException;
            }
            $provision->execute($name, $email, $password, $confirmation);
            $this->info('Initial platform authority created. Email verification and runtime eligibility remain separate.');

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Provisioning was not completed. Review approved configuration and input privately.');

            return self::FAILURE;
        } finally {
            unset($password,$confirmation);
        }
    }
}
