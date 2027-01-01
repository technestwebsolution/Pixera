<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Repositories\CashBookRecords;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ExpensePosting
{
    public const CATEGORIES = ['travel', 'employee', 'equipment', 'editing', 'album', 'marketing', 'office', 'other'];

    public function __construct(private CashBookAccess $access, private CashBookRecords $records, private QuotationCalculator $money, private WorkforceDirectory $directory, private AgencyAudit $audit) {}

    public function post(MemberContext $actor, array $input, ?string $original = null): array
    {
        return $this->access->run($actor, $original ? 'cashbook.correct' : 'cashbook.record', function () use ($actor, $input, $original): array {
            ksort($input);
            $hash = hash('sha256', json_encode([$original, $input], JSON_THROW_ON_ERROR));
            if ($old = $this->records->expenses($actor)->where('request_key', $input['request_key'])->first()) {
                abort_unless(hash_equals($old->request_hash, $hash), 409, 'This operation key already belongs to different details.');

                return (array) $old;
            }
            $date = $input['expense_date'];
            if ($date > CarbonImmutable::now($this->directory->timezone($actor))->toDateString()) {
                throw ValidationException::withMessages(['expense_date' => 'Do not record a future expense or reversal.']);
            }
            $base = $original ? $this->records->expense($actor, $original) : null;
            if ($base) {
                abort_unless($base->kind === 'expense' && ! $this->records->expenses($actor)->where('original_id', $original)->exists(), 409, 'This expense has already been reversed.');
                if ($date < $base->expense_date) {
                    throw ValidationException::withMessages(['expense_date' => 'A reversal cannot predate its expense.']);
                }
            }
            $currency = $base->currency ?? 'INR';
            $amount = $base ? (int) $base->amount_minor : $this->money->decimal($input['amount'], 2, 'amount');
            if ($amount <= 0 || $amount > 99999999999) {
                throw ValidationException::withMessages(['amount' => 'Enter a positive supported expense amount.']);
            }
            $event = $base->event_id ?? ($input['event_id'] ?? null);
            if ($event) {
                DB::table('booking_projects')->where('agency_id', $actor->agencyReference)->where('id', $event)->firstOrFail();
            }
            $row = ['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'event_id' => $event,
                'kind' => $base ? 'reversal' : 'expense', 'amount_minor' => $amount, 'signed_minor' => $base ? $amount : -$amount,
                'currency' => $currency, 'expense_date' => $date, 'method' => $base->method ?? $input['method'],
                'category' => $base->category ?? $input['category'], 'payee' => $base->payee ?? $input['payee'],
                'notes' => $input['notes'] ?? null, 'reason' => $input['reason'] ?? null, 'original_id' => $original,
                'request_key' => $input['request_key'], 'request_hash' => $hash, 'created_by' => $actor->principalReference, 'created_at' => now('UTC')];
            DB::table('finance_expenses')->insert($row);
            $this->audit->record($actor, 'cashbook.'.$row['kind'].'_posted', 'expense', $row['id'], ['amount_minor' => $amount, 'currency' => $currency, 'original_id' => $original]);

            return $row;
        });
    }
}
