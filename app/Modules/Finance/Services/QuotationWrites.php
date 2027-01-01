<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Repositories\QuotationRepository;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\QuotationBranding;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class QuotationWrites
{
    public function __construct(private QuotationAccess $access, private QuotationRepository $records, private QuotationCalculator $calculator, private QuotationContacts $contacts, private QuotationDocuments $documents, private QuotationBranding $branding) {}

    private function fields(array $input, array $contacts = []): array
    {
        $d = $input['definition'];
        $d['currency'] = 'INR';
        $d['payments'] = [];
        $d['payment_mode'] = 'percent';
        $t = $this->calculator->calculate($d);

        $contact = $contacts['client'] ?? $contacts['lead'] ?? [];

        return ['client_name' => $contact['name'] ?? null, 'contact_search' => mb_strtolower(implode(' ', array_filter([$contact['name'] ?? null, $contact['phone'] ?? null, $contact['email'] ?? null]))), 'title' => $d['title'], 'currency' => 'INR', 'event_date' => $d['event_date'] ?? null, 'valid_until' => $d['valid_until'] ?? null, 'definition' => json_encode($d), 'totals' => json_encode($t), 'total_minor' => $t['total_minor'], 'client_id' => $input['client_id'] ?? null, 'lead_id' => $input['lead_id'] ?? null];
    }

    private function checkDocument(MemberContext $actor, array $definition): void
    {
        if (! empty($definition['source_document_id']) || $definition['pdf_mode'] !== 'native') {
            $this->access->authorize($actor, 'quotations.import');
            abort_unless(! empty($definition['source_document_id']), 422, 'Choose an imported source PDF.');
            $row = $this->documents->find($actor, $definition['source_document_id']);
            abort_unless(in_array($row->kind, ['original', 'template'], true), 422);
            $this->documents->mappedFields(['definition' => $definition, 'totals' => $this->calculator->calculate($definition), 'number' => 'Draft'], json_decode($row->inspection, true));
        }
    }

    public function create(MemberContext $actor, array $input): string
    {
        return $this->access->run($actor, 'quotations.create', function () use ($actor, $input) {
            $ordered = $input;
            ksort($ordered);
            $hash = hash('sha256', json_encode($ordered));
            $old = $this->records->query($actor)->where('request_key', $input['request_key'])->first();
            if ($old) {
                abort_unless(hash_equals($old->request_hash, $hash), 409);

                return $old->id;
            }
            $contacts = $this->contacts->snapshots($actor, $input['client_id'] ?? null, $input['lead_id'] ?? null);
            if (empty($input['client_id']) && ! empty($contacts['client']['id'])) {
                $input['client_id'] = $contacts['client']['id'];
            }
            $this->checkDocument($actor, $input['definition']);
            $year = (int) substr($this->records->today($actor), 0, 4);
            $counter = DB::table('finance_quote_sequences')->where('agency_id', $actor->agencyReference)->where('year', $year)->first();
            $serial = $counter->next_number ?? 1;
            DB::table('finance_quote_sequences')->updateOrInsert(['agency_id' => $actor->agencyReference, 'year' => $year], ['next_number' => $serial + 1]);
            $id = (string) Str::uuid();
            DB::table('finance_quotations')->insert($this->fields($input, $contacts) + ['id' => $id, 'agency_id' => $actor->agencyReference, 'number' => sprintf('QT-%d-%04d', $year, $serial), 'request_key' => $input['request_key'], 'request_hash' => $hash, 'created_by' => $actor->principalReference, 'updated_by' => $actor->principalReference, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $this->access->audit($actor, 'created', $id);

            return $id;
        });
    }

    public function update(MemberContext $actor, string $id, array $input): void
    {
        $this->access->run($actor, 'quotations.update', function () use ($actor, $id, $input) {
            $row = $this->records->find($actor, $id);
            $this->revision($row, $input);
            abort_unless($row->status === 'draft' && $row->archived_at === null, 409, 'Create a new revision to edit an issued quotation.');
            $contacts = $this->contacts->snapshots($actor, $input['client_id'] ?? null, $input['lead_id'] ?? null);
            if (empty($input['client_id']) && ! empty($contacts['client']['id'])) {
                $input['client_id'] = $contacts['client']['id'];
            }
            if ($row->valid_until && ! array_key_exists('valid_until', $input['definition'])) {
                if ($input['definition']['issue_date'] > $row->valid_until) {
                    throw ValidationException::withMessages(['definition.issue_date' => 'Choose an issue date on or before the original validity date of '.$row->valid_until.'.']);
                }
                $input['definition']['valid_until'] = $row->valid_until;
            }
            $this->checkDocument($actor, $input['definition']);
            $this->records->query($actor)->where('id', $id)->update($this->fields($input, $contacts) + ['revision' => $row->revision + 1, 'updated_by' => $actor->principalReference, 'updated_at' => now('UTC')]);
            $this->access->audit($actor, 'draft_updated', $id);
        });
    }

    private function revision(object $row, array $input): void
    {
        abort_unless((int) $row->revision === (int) $input['expected_revision'], 409, 'This quotation changed. Reload before saving.');
    }

    public function snapshot(MemberContext $actor, object $row, bool $issue = false): array
    {
        $data = $this->records->decode($row);
        $data['version'] = $row->issued_version + ($issue ? 1 : 0);
        $data['status'] = $issue ? 'sent' : 'draft';
        $data['totals'] = $this->calculator->calculate($data['definition'], $issue);
        $data += $this->contacts->snapshots($actor, $row->client_id, $row->lead_id, true);
        $data['branding'] = $this->branding->profile($actor);

        return $data;
    }

    public function transition(MemberContext $actor, string $id, array $input): void
    {
        $action = $input['action'];
        $permission = match ($action) {
            'accept','decline' => 'quotations.decide','archive','restore' => 'quotations.archive',default => 'quotations.lifecycle'
        };
        $generated = null;
        try {
            $this->access->run($actor, $permission, function () use ($actor, $id, $input, $action, &$generated) {
                $row = $this->records->find($actor, $id);
                $this->revision($row, $input);
                $changes = [];
                if ($action === 'send') {
                    abort_unless($row->status === 'draft' && $row->archived_at === null, 409);
                    $d = json_decode($row->definition, true);
                    abort_unless($row->client_id || $row->lead_id, 422, 'Select a client or lead before issuance.');
                    abort_if($row->valid_until && $row->valid_until < $this->records->today($actor), 422, 'Validity is already past.');
                    if ($d['pdf_mode'] !== 'native') {
                        abort_unless(! empty($d['privacy_reviewed']) && ! empty($d['financial_reviewed']), 422, 'Review all retained original content and financial fields before issuance.');
                    }
                    $snapshot = $this->snapshot($actor, $row, true);
                    $generated = $this->documents->generate($actor, $snapshot);
                    DB::table('finance_quote_revisions')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'quotation_id' => $id, 'version' => $row->issued_version + 1, 'snapshot' => json_encode($snapshot), 'document_id' => $generated->id, 'actor_id' => $actor->principalReference, 'issued_at' => now('UTC')]);
                    if (! empty($input['update_lead']) && $row->lead_id) {
                        $this->contacts->quoted($actor, $row->lead_id);
                    }$currentContact = $snapshot['client'] ?? $snapshot['lead'] ?? [];
                    $changes = ['client_name' => $currentContact['name'] ?? null, 'contact_search' => mb_strtolower(implode(' ', array_filter([$currentContact['name'] ?? null, $currentContact['phone'] ?? null, $currentContact['email'] ?? null]))), 'status' => 'sent', 'issued_version' => $row->issued_version + 1];
                } elseif (in_array($action, ['accept', 'decline'], true)) {
                    abort_unless($row->status === 'sent' && (! $row->valid_until || $row->valid_until >= $this->records->today($actor)), 409, 'Only an unexpired Sent quotation can receive a decision.');
                    abort_unless(($input['issued_version'] ?? 0) === $row->issued_version, 409, 'Select the exact issued revision.');
                    $changes = ['status' => $action === 'accept' ? 'accepted' : 'declined'];
                } elseif ($action === 'link-client') {
                    abort_unless($row->status === 'accepted' && $row->lead_id, 409, 'An accepted Lead quotation is required.');
                    $contacts = $this->contacts->snapshots($actor, null, $row->lead_id, true);
                    $client = $contacts['client']['id'] ?? null;
                    abort_unless($client, 422, 'Complete the existing authorized Lead-to-Client conversion first.');
                    abort_if($row->client_id && $row->client_id !== $client, 409);
                    $changes = ['client_id' => $client];
                } elseif ($action === 'revise') {
                    abort_if($row->status === 'draft' || $row->archived_at !== null, 409);
                    $changes = ['status' => 'draft'];
                } elseif ($action === 'cancel') {
                    abort_if($row->status === 'cancelled' || $row->archived_at !== null, 409);
                    $changes = ['status' => 'cancelled'];
                } else {
                    abort_unless($row->status === 'draft', 409, 'Only drafts can be archived or restored.');
                    $changes = ['archived_at' => $action === 'archive' ? now('UTC') : null];
                }
                $this->records->query($actor)->where('id', $id)->update($changes + ['revision' => $row->revision + 1, 'updated_by' => $actor->principalReference, 'updated_at' => now('UTC')]);
                $this->access->audit($actor, $action, $id, ['issued_version' => $changes['issued_version'] ?? $row->issued_version, 'staff_recorded' => in_array($action, ['accept', 'decline'], true)]);
            });
        } catch (\Throwable $e) {
            if ($generated) {
                @unlink($this->documents->path($generated));
            }throw $e;
        }
    }

    public function duplicate(MemberContext $actor, string $id, array $input): string
    {
        $row = $this->records->find($actor, $id);
        $this->revision($row, $input);

        return $this->create($actor, ['definition' => json_decode($row->definition, true), 'client_id' => $row->client_id, 'lead_id' => $row->lead_id, 'request_key' => $input['request_key']]);
    }

    public function pdf(MemberContext $actor, string $id, ?int $version = null): object
    {
        return $this->access->run($actor, 'quotations.pdf', function () use ($actor, $id, $version) {
            $row = $this->records->find($actor, $id);
            if ($version || $row->status !== 'draft') {
                $revision = DB::table('finance_quote_revisions')->where('agency_id', $actor->agencyReference)->where('quotation_id', $id)->where('version', $version ?? $row->issued_version)->firstOrFail();

                return $this->documents->find($actor, $revision->document_id);
            }

            return $this->documents->generate($actor, $this->snapshot($actor, $row));
        });
    }
}
