<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use RuntimeException;

/** A bounded, additive HBA plan. Applying it requires a verified operational backup. */
final class PixeraAuthenticationRules
{
    public const BEGIN = '# pixera-managed-authentication:start';

    public const END = '# pixera-managed-authentication:end';

    public function prefix(string $centralDatabase): string
    {
        if (! in_array($centralDatabase, ['pixera', 'storix_testing'], true)) {
            throw new RuntimeException('Unapproved central authentication target.');
        }
        $databases = [$centralDatabase, '"/^pixera_tenant_[a-f0-9]{32}$"'];
        $roles = '"/^pixera_(central_runtime|central_[a-f0-9]{8}|migrator(_[a-f0-9]{8})?|provisioner(_[a-f0-9]{8})?|backup(_[a-f0-9]{8})?|tr_[a-f0-9]{32})$"';
        $lines = [self::BEGIN];
        foreach ($databases as $database) {
            $lines[] = 'local '.$database.' all scram-sha-256';
            foreach (['127.0.0.1/32', '::1/128'] as $address) {
                $lines[] = 'host '.$database.' all '.$address.' scram-sha-256';
            }
        }
        $runtime = '"/^pixera_(central_runtime|central_[a-f0-9]{8}|tr_[a-f0-9]{32})$"';
        $lines[] = 'local all '.$runtime.' reject';
        foreach (['127.0.0.1/32', '::1/128'] as $address) {
            $lines[] = 'host all '.$runtime.' '.$address.' reject';
        }
        $lines[] = 'local all '.$roles.' scram-sha-256';
        foreach (['127.0.0.1/32', '::1/128'] as $address) {
            $lines[] = 'host all '.$roles.' '.$address.' scram-sha-256';
        }

        return implode("\n", [...$lines, self::END])."\n";
    }

    public function prepend(string $original, string $centralDatabase): string
    {
        if (str_contains($original, self::BEGIN) || str_contains($original, self::END)) {
            throw new RuntimeException('Existing managed authentication rules require explicit reconciliation.');
        }

        return $this->prefix($centralDatabase).$original;
    }
}
