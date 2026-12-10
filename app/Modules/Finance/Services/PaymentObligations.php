<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Contracts\PaymentAccounts;
use App\Modules\Finance\Repositories\PaymentRecords;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Str;

final class PaymentObligations implements PaymentAccounts
{
    public function __construct(private PaymentRecords $records, private PaymentAccess $access) {}

    /** Called inside Bookings' authorized tenant transaction; quotations never create obligations. */
    public function capture(MemberContext $actor, array $event, array $client): void
    {
        if (! config('payments.enabled') || empty($event['commercial_snapshot'])) {
            return;
        }
        $this->access->assertTenantRuntime();
        abort_unless(in_array($event['status'] ?? null, ['confirmed', 'in_progress', 'post_production', 'completed'], true), 409, 'Only a confirmed commercial Event can create a payment obligation.');
        if ($this->frozen($actor, $event['id'])) {
            return;
        }
        $commercial = is_array($event['commercial_snapshot']) ? $event['commercial_snapshot'] : json_decode($event['commercial_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        $total = $commercial['totals']['total_minor'] ?? null;
        abort_unless(is_int($total) && $total >= 0 && $total <= 99999999999, 422, 'The agreed Event amount is invalid.');
        $snapshot = ['event' => array_intersect_key($event, array_flip(['id', 'title', 'number', 'start_date', 'end_date', 'quotation_id', 'quotation_revision'])), 'client' => $client, 'commercial' => $commercial];
        $id = (string) Str::uuid();
        DB::table('finance_payment_obligations')->insert(['id' => $id, 'agency_id' => $actor->agencyReference, 'event_id' => $event['id'], 'client_id' => $client['id'], 'currency' => $commercial['currency'], 'amount_minor' => $total, 'event_title' => $event['title'], 'event_number' => $event['number'] ?? null, 'event_date' => $event['start_date'] ?? null, 'client_name' => $client['name'], 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'committed_at' => now('UTC')]);
        $amounts = $commercial['totals']['instalments'] ?? [];
        $schedule = $commercial['definition']['payments'] ?? $commercial['payments'] ?? [];
        if (! $amounts || array_sum($amounts) !== $total) {
            $amounts = [$total];
            $schedule = [['label' => 'Agreed balance', 'due_date' => null]];
        }
        foreach ($amounts as $position => $amount) {
            DB::table('finance_payment_milestones')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'obligation_id' => $id, 'position' => $position, 'label' => $schedule[$position]['label'] ?? 'Instalment '.($position + 1), 'due_date' => $schedule[$position]['due_date'] ?? $schedule[$position]['date'] ?? null, 'amount_minor' => $amount]);
        }
        $this->access->record($actor, 'obligation_created', $id, ['event_id' => $event['id'], 'amount_minor' => $total, 'currency' => $commercial['currency']]);
    }

    public function frozen(MemberContext $actor, string $event): bool
    {
        $this->access->assertTenantRuntime();
        if (config('tenancy.enabled') && config('tenancy.schema_version') < 2) {
            return false;
        }

        return $this->records->obligations($actor)->where('event_id', $event)->exists();
    }

    public function event(MemberContext $actor, string $event): array
    {
        $this->access->authorize($actor);
        $row = $this->records->obligations($actor)->where('event_id', $event)->first();
        if (! $row) {
            return ['tracking_available' => true, 'obligation' => null, 'message' => 'Confirm an Event with agreed pricing to create its payment obligation.'];
        }
        $received = $this->records->received($actor, $row->id);

        return ['tracking_available' => true, 'obligation' => $this->present($row, $received), 'milestones' => $this->records->milestones($actor, $row->id), 'history' => app(PaymentReports::class)->history($actor, ['event_id' => $event], 'all')];
    }

    public function present(object $row, int $received): array
    {
        $snapshot = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);

        return ['id' => $row->id, 'event_id' => $row->event_id, 'client_id' => $row->client_id, 'event_title' => $snapshot['event']['title'], 'event_number' => $snapshot['event']['number'] ?? null, 'event_date' => $snapshot['event']['start_date'] ?? null, 'client_name' => $snapshot['client']['name'], 'currency' => $row->currency, 'total_minor' => (int) $row->amount_minor, 'received_minor' => $received, 'pending_minor' => (int) $row->amount_minor - $received, 'status' => $received === 0 && $row->amount_minor > 0 ? 'unpaid' : ($received < $row->amount_minor ? 'partially_paid' : 'fully_paid')];
    }

    public function client(MemberContext $actor, string $client, int $page = 1): array
    {
        $this->access->authorize($actor);

        return app(PaymentReports::class)->listing($actor, ['client_id' => $client, 'page' => $page, 'section' => 'all']);
    }
}
