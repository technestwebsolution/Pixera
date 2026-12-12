<?php

namespace App\Console\Commands;

use App\Modules\Bookings\Contracts\CommercialEvents;
use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\Finance\Contracts\PaymentAccounts;
use App\Modules\Finance\Services\PaymentAccess;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class InitializePaymentObligations extends Command
{
    protected $signature = 'payments:initialize-obligations {agency} {membership}';

    protected $description = 'Idempotently capture existing confirmed commercial Events using verified module contracts';

    public function handle(TenantContext $context, PaymentAccess $access, CommercialEvents $events, ClientCatalog $clients, PaymentAccounts $accounts): int
    {
        if (! Str::isUuid($this->argument('agency')) || ! Str::isUuid($this->argument('membership'))) {
            return self::FAILURE;
        }
        $count = 0;
        $after = null;
        try {
            $member = AgencyMembership::where('agency_id', $this->argument('agency'))->where('id', $this->argument('membership'))->firstOrFail();
            $actor = new MemberContext($member->user_id, $member->agency_id, $member->id);
            $context->select($actor);
            do {
                $rows = $access->run($actor, 'payments.record', function () use ($actor, $after, $events, $clients, $accounts, &$count): array {
                    $rows = $events->confirmed($actor, $after);
                    $snapshots = $clients->snapshots($actor, array_column($rows, 'client_id'));
                    foreach ($rows as $row) {
                        abort_unless(isset($snapshots[$row['client_id']]), 409, 'Reconcile the Event client before initializing its obligation.');
                        if (! $accounts->frozen($actor, $row['id'])) {
                            $accounts->capture($actor, $row, $snapshots[$row['client_id']]);
                            $count++;
                        }
                    }

                    return $rows;
                });
                $after = $rows ? end($rows)['id'] : $after;
            } while (count($rows) === 100);
            $this->info('Existing confirmed obligations captured: '.$count);

            return self::SUCCESS;
        } finally {
            $context->clear();
        }
    }
}
