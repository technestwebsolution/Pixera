<?php

namespace App\Modules\Bookings\Services;

use App\Modules\CRM\Contracts\ClientCatalog;
use App\Modules\Finance\Contracts\PaymentAccounts;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\IdentityAndOrganizations\Services\WorkforceDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final class ProjectLifecycle
{
    public function __construct(private BookingAccess $access, private ClientCatalog $clients) {}

    public function review(MemberContext $actor, string $id): array
    {
        $open = DB::table('booking_requirements as r')->join('booking_events as e', function ($join): void {
            $join->on('e.id', '=', 'r.event_id')->on('e.agency_id', '=', 'r.agency_id');
        })->where('r.agency_id', $actor->agencyReference)->where('e.project_id', $id)->where('e.status', '!=', 'cancelled')->whereRaw('r.quantity > (SELECT COUNT(*) FROM booking_assignments a WHERE a.agency_id = r.agency_id AND a.event_id = r.event_id AND a.role = r.role AND a.removed_at IS NULL)')->count();

        return ['open_requirements' => $open, 'incomplete_shoots' => DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $id)->whereNotIn('status', ['completed', 'cancelled'])->count(),
            'incomplete_deliverables' => DB::table('booking_deliverables')->where('agency_id', $actor->agencyReference)->where('project_id', $id)->whereNull('archived_at')->whereNotIn('status', ['completed', 'delivered', 'cancelled'])->count(),
            'financial_settlement' => null, 'payment_tracking_available' => config('payments.enabled') === true];
    }

    public function transition(MemberContext $actor, string $id, array $input): void
    {
        $data = Validator::make($input, ['status' => ['required', 'in:confirmed,in_progress,post_production,completed,cancelled,draft,archive,restore'], 'expected_revision' => ['required', 'integer', 'min:1'], 'reason' => ['required_if:status,cancelled,draft', 'nullable', 'string', 'min:5', 'max:500']])->validate();
        $this->access->run($actor, $id, in_array($data['status'], ['archive', 'restore']) ? 'projects.archive' : 'projects.lifecycle', function (object $row) use ($actor, $id, $data): void {
            $this->access->revision($row, $data['expected_revision']);
            $target = $data['status'];
            if (in_array($target, ['archive', 'restore'], true)) {
                abort_unless(in_array($row->status, ['completed', 'cancelled', 'draft'], true), 409, 'Finish or cancel active operations before archival.');
                $values = ['archived_at' => $target === 'archive' ? now('UTC') : null];
            } else {
                abort_if($row->archived_at !== null, 409, 'Restore before changing status.');
                $allowed = ['draft' => ['confirmed', 'cancelled'], 'confirmed' => ['in_progress', 'cancelled'], 'in_progress' => ['post_production', 'cancelled'], 'post_production' => ['completed', 'cancelled'], 'completed' => ['draft'], 'cancelled' => ['draft']];
                abort_unless(in_array($target, $allowed[$row->status], true), 409, 'Unsupported Event transition.');
                if ($target === 'confirmed') {
                    abort_unless($row->client_id, 422, 'Select a client before confirmation.');
                    $client = $this->clients->resolve($actor, $row->client_id);
                    $first = DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $id)->where('status', '!=', 'cancelled')->min('starts_at');
                    $eventDate = $first ? CarbonImmutable::parse($first)->setTimezone(app(WorkforceDirectory::class)->timezone($actor))->toDateString() : null;
                    app(PaymentAccounts::class)->capture($actor, array_replace((array) $row, ['status' => 'confirmed', 'start_date' => $eventDate]), $client);
                    abort_unless(DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $id)->where('status', '!=', 'cancelled')->exists(), 422, 'Add at least one shoot before confirmation.');
                    DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $id)->where('status', 'draft')->update(['status' => 'scheduled', 'updated_at' => now('UTC'), 'revision' => DB::raw('revision + 1')]);
                }
                if ($target === 'completed') {
                    $review = $this->review($actor, $id);
                    abort_if($review['incomplete_shoots'] || $review['incomplete_deliverables'] || $review['open_requirements'], 409, 'Resolve incomplete shoots and deliverables first.');
                }
                if ($target === 'cancelled') {
                    DB::table('booking_events')->where('agency_id', $actor->agencyReference)->where('project_id', $id)->whereIn('status', ['draft', 'scheduled', 'in_progress'])->update(['status' => 'cancelled', 'revision' => DB::raw('revision + 1'), 'updated_at' => now('UTC')]);
                }
                $values = ['status' => $target];
                if ($target === 'cancelled') {
                    $values['cancellation_reason'] = $data['reason'];
                }
            }
            DB::table('booking_projects')->where('agency_id', $actor->agencyReference)->where('id', $id)->update($values + ['revision' => $row->revision + 1, 'updated_at' => now('UTC')]);
            $this->access->record($actor, $id, 'lifecycle.'.$target);
        });
    }
}
