<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Repositories\PaymentRecords;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PaymentPosting
{
    public function __construct(private PaymentAccess $access, private PaymentRecords $records, private QuotationCalculator $money, private PaymentReceipts $receipts, private WorkforceDirectory $directory) {}

    public function post(MemberContext $actor, array $input): array
    {
        return $this->access->run($actor, 'payments.record', function () use ($actor, $input): array {
            $hash = $this->hash($input);
            if ($old = $this->retry($actor, $input['request_key'], $hash)) {
                return $old;
            }
            $obligation = $this->records->obligation($actor, $input['event_id'], true);
            if ($obligation->client_id !== $input['client_id']) {
                throw ValidationException::withMessages(['client_id' => 'Select the client belonging to this Event.']);
            }
            $amount = $this->amount($input['amount'], $obligation->currency);
            $id = $this->collect($actor, $obligation, $input, $amount, $hash, $input['request_key']);
            $this->assertTimeline($actor, $obligation);

            return $this->result($actor, $id);
        });
    }

    public function adjust(MemberContext $actor, string $id, array $input): array
    {
        return $this->access->run($actor, $input['kind'] === 'refund' ? 'payments.refund' : 'payments.correct', function () use ($actor, $id, $input): array {
            $hash = $this->hash(['original' => $id] + $input);
            if ($old = $this->retry($actor, $input['request_key'], $hash)) {
                return $old;
            }
            $original = $this->records->payment($actor, $id);
            abort_unless($original->kind === 'collection', 409, 'Only a collection can be refunded or reversed.');
            $obligation = $this->records->obligation($actor, $this->records->obligations($actor)->where('id', $original->obligation_id)->value('event_id'), true);
            $refunded = (int) $this->records->payments($actor)->where('original_id', $id)->whereIn('kind', ['refund', 'reversal'])->sum('amount_minor');
            $remaining = (int) $original->amount_minor - $refunded;
            $amount = $input['kind'] === 'refund' ? $this->amount($input['amount'], $obligation->currency) : $remaining;
            abort_unless($amount > 0 && $amount <= $remaining, 409, 'The adjustment exceeds the unrefunded original amount.');
            abort_if($input['kind'] === 'correction' && $refunded > 0, 409, 'A partially refunded payment cannot be corrected; record a separate authorized adjustment.');
            $date = $this->date($actor, $input['payment_date']);
            if ($date < $original->payment_date) {
                throw ValidationException::withMessages(['payment_date' => 'An adjustment cannot predate its original collection.']);
            }
            $new = (string) Str::uuid();
            $this->insert($actor, $new, $obligation, ['payment_date' => $date, 'method' => $original->method, 'transaction_reference' => $input['transaction_reference'] ?? null, 'notes' => $input['notes'] ?? null, 'reason' => $input['reason']], $amount, $input['kind'] === 'refund' ? 'refund' : 'reversal', $hash, $input['request_key'], $input['request_key'], $id);
            $this->undoAllocations($actor, $original, $new, $amount);
            $this->access->record($actor, $input['kind'].'_posted', $new, ['original_id' => $id, 'amount_minor' => $amount, 'currency' => $obligation->currency]);
            if ($input['kind'] === 'correction') {
                $replacement = $input['replacement'];
                $replacement['request_key'] = (string) Str::uuid();
                $this->collect($actor, $obligation, $replacement, $this->amount($replacement['amount'], $obligation->currency), $hash, $input['request_key'], $id);
            }
            $this->assertTimeline($actor, $obligation);

            return $this->result($actor, $new);
        });
    }

    private function collect(MemberContext $actor, object $obligation, array $input, int $amount, string $hash, string $operation, ?string $original = null): string
    {
        $date = $this->date($actor, $input['payment_date']);
        if ($amount > (int) $obligation->amount_minor - $this->records->received($actor, $obligation->id)) {
            throw ValidationException::withMessages(['amount' => 'This payment would exceed the remaining Event balance.'])->status(409);
        }
        $allocation = $this->allocate($actor, $obligation, $amount, $input['allocations'] ?? []);
        $id = (string) Str::uuid();
        $this->insert($actor, $id, $obligation, $input + ['payment_date' => $date], $amount, 'collection', $hash, $input['request_key'], $operation, $original);
        foreach ($allocation as $milestone => $value) {
            $this->allocation($actor, $id, $obligation->id, $milestone, $value);
        }
        $received = $this->records->received($actor, $obligation->id);
        $this->access->record($actor, 'posted', $id, ['event_id' => $obligation->event_id, 'amount_minor' => $amount, 'currency' => $obligation->currency, 'source' => 'manual']);
        $this->access->outbox($actor->agencyReference, $received === (int) $obligation->amount_minor ? 'payment.full_received' : ($received === $amount ? 'payment.advance_received' : 'payment.partial_received'), $id, ['payment_id' => $id, 'event_id' => $obligation->event_id, 'amount_minor' => $amount, 'currency' => $obligation->currency]);
        if ($input['generate_receipt'] ?? false) {
            $this->receipts->create($actor, $id);
        }

        return $id;
    }

    private function allocate(MemberContext $actor, object $obligation, int $amount, array $input): array
    {
        $rows = collect($this->records->milestones($actor, $obligation->id))->keyBy('id');
        $result = [];
        if ($input) {
            foreach ($input as $allocation) {
                $row = $rows->get($allocation['milestone_id']);
                abort_unless($row, 404, 'Milestone not found in this Event.');
                if (isset($result[$row['id']])) {
                    throw ValidationException::withMessages(['allocations' => 'Select each milestone once.']);
                }
                $value = $this->amount($allocation['amount'], $obligation->currency);
                if ($value > $row['pending_minor']) {
                    throw ValidationException::withMessages(['allocations' => 'The allocation exceeds the milestone balance.'])->status(409);
                }
                $result[$row['id']] = $value;
            }
            if (array_sum($result) !== $amount) {
                throw ValidationException::withMessages(['allocations' => 'Milestone allocations must equal the payment amount.']);
            }
        } else {
            foreach ($rows->sortBy(fn ($row) => ($row['due_date'] ?? '9999-12-31').':'.str_pad((string) $row['position'], 5, '0', STR_PAD_LEFT)) as $row) {
                $value = min($amount, $row['pending_minor']);
                if ($value > 0) {
                    $result[$row['id']] = $value;
                    $amount -= $value;
                }if ($amount === 0) {
                    break;
                }
            }
            abort_unless($amount === 0, 409, 'The payment cannot be allocated to the agreed schedule.');
        }

        return $result;
    }

    private function undoAllocations(MemberContext $actor, object $original, string $id, int $amount): void
    {
        $prior = $this->records->payments($actor)->where('original_id', $original->id)->whereIn('kind', ['refund', 'reversal'])->pluck('id');
        $undone = DB::table('finance_payment_allocations')->where('agency_id', $actor->agencyReference)->whereIn('payment_id', $prior)->selectRaw('milestone_id,SUM(amount_minor) as amount')->groupBy('milestone_id')->pluck('amount', 'milestone_id');
        $rows = DB::table('finance_payment_allocations as a')->join('finance_payment_milestones as m', 'm.id', '=', 'a.milestone_id')->where('a.agency_id', $actor->agencyReference)->where('a.payment_id', $original->id)->orderByDesc('m.position')->get(['a.*']);
        foreach ($rows as $row) {
            $value = min($amount, (int) $row->amount_minor + (int) ($undone[$row->milestone_id] ?? 0));
            if ($value > 0) {
                $this->allocation($actor, $id, $original->obligation_id, $row->milestone_id, -$value);
                $amount -= $value;
            }
        }
        abort_unless($amount === 0, 409, 'Original allocations do not support this adjustment.');
    }

    private function allocation(MemberContext $actor, string $payment, string $obligation, string $milestone, int $amount): void
    {
        DB::table('finance_payment_allocations')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'payment_id' => $payment, 'obligation_id' => $obligation, 'milestone_id' => $milestone, 'amount_minor' => $amount]);
    }

    private function insert(MemberContext $actor, string $id, object $obligation, array $input, int $amount, string $kind, string $hash, string $key, string $operation, ?string $original): void
    {
        DB::table('finance_payments')->insert(['id' => $id, 'agency_id' => $actor->agencyReference, 'obligation_id' => $obligation->id, 'kind' => $kind, 'amount_minor' => $amount, 'signed_minor' => $kind === 'collection' ? $amount : -$amount, 'currency' => $obligation->currency, 'payment_date' => $input['payment_date'], 'method' => $input['method'], 'source' => 'manual', 'transaction_reference' => $input['transaction_reference'] ?? null, 'notes' => $input['notes'] ?? null, 'reason' => $input['reason'] ?? null, 'original_id' => $original, 'request_key' => $key, 'operation_id' => $operation, 'request_hash' => $hash, 'created_by' => $actor->principalReference, 'created_at' => now('UTC')]);
    }

    private function assertTimeline(MemberContext $actor, object $obligation): void
    {
        $days = $this->records->payments($actor)->where('obligation_id', $obligation->id)->selectRaw('payment_date,SUM(signed_minor) as movement')->groupBy('payment_date')->orderBy('payment_date')->get();
        $balance = 0;
        foreach ($days as $day) {
            $balance += (int) $day->movement;
            abort_unless($balance >= 0 && $balance <= (int) $obligation->amount_minor, 409, 'This payment date would create an invalid historical balance.');
        }
        $milestones = DB::table('finance_payment_milestones')->where('agency_id', $actor->agencyReference)->where('obligation_id', $obligation->id)->pluck('amount_minor', 'id');
        $rows = DB::table('finance_payment_allocations as a')->join('finance_payments as p', 'p.id', '=', 'a.payment_id')->where('a.agency_id', $actor->agencyReference)->where('a.obligation_id', $obligation->id)->selectRaw('a.milestone_id,p.payment_date,SUM(a.amount_minor) as movement')->groupBy('a.milestone_id', 'p.payment_date')->orderBy('p.payment_date')->get();
        $balances = [];
        foreach ($rows as $row) {
            $balances[$row->milestone_id] = ($balances[$row->milestone_id] ?? 0) + (int) $row->movement;
            if (! ($balances[$row->milestone_id] >= 0 && $balances[$row->milestone_id] <= (int) $milestones[$row->milestone_id])) {
                throw ValidationException::withMessages(['allocations' => 'This payment date would create an invalid historical milestone balance.'])->status(409);
            }
        }
    }

    private function amount(string $amount, string $currency): int
    {
        $value = $this->money->decimal($amount, $currency === 'JPY' ? 0 : 2, 'amount');
        if ($value <= 0 || $value > 99999999999) {
            throw ValidationException::withMessages(['amount' => 'Enter a positive supported payment amount.']);
        }

        return $value;
    }

    private function date(MemberContext $actor, string $date): string
    {
        if ($date > CarbonImmutable::now($this->directory->timezone($actor))->toDateString()) {
            throw ValidationException::withMessages(['payment_date' => 'Do not record a future collection or refund.']);
        }

        return $date;
    }

    private function hash(array $input): string
    {
        $sort = function (array &$value) use (&$sort): void {
            ksort($value);
            foreach ($value as &$item) {
                if (is_array($item)) {
                    $sort($item);
                }
            }
        };
        $sort($input);

        return hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
    }

    private function retry(MemberContext $actor, string $key, string $hash): ?array
    {
        $old = $this->records->payments($actor)->where('request_key', $key)->first();
        if (! $old) {
            return null;
        }abort_unless(hash_equals($old->request_hash, $hash), 409, 'This operation key was already used with different details.');

        return $this->result($actor, $old->id);
    }

    public function result(MemberContext $actor, string $id): array
    {
        $row = $this->records->payment($actor, $id);
        $receipt = DB::table('finance_payment_receipts')->where('agency_id', $actor->agencyReference)->where('payment_id', $id)->first(['id', 'number']);

        return ['payment' => (array) $row, 'related' => $this->records->payments($actor)->where('operation_id', $row->operation_id)->orderBy('created_at')->get()->all(), 'receipt' => $receipt ? (array) $receipt : null];
    }
}
