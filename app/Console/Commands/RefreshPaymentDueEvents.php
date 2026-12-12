<?php

namespace App\Console\Commands;

use App\Modules\Finance\Services\PaymentDueEvents;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Models\AgencyMembership;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class RefreshPaymentDueEvents extends Command
{
    protected $signature = 'payments:refresh-due {agency} {membership}';

    protected $description = 'Record idempotent due/overdue business facts for one verified studio; sends no notifications';

    public function handle(PaymentDueEvents $events, TenantContext $context): int
    {
        if (! config('payments.enabled') || ! Str::isUuid($this->argument('agency')) || ! Str::isUuid($this->argument('membership'))) {
            return self::FAILURE;
        }
        try {
            $member = AgencyMembership::where('agency_id', $this->argument('agency'))->where('id', $this->argument('membership'))->firstOrFail();
            $actor = new MemberContext($member->user_id, $member->agency_id, $member->id);
            $context->select($actor);
            $this->info('Verified unpaid milestones evaluated: '.$events->refresh($actor));

            return self::SUCCESS;
        } finally {
            $context->clear();
        }
    }
}
