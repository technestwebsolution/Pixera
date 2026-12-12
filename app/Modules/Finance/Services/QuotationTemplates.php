<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Repositories\QuotationRepository;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\QuotationBranding;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

final class QuotationTemplates
{
    public function __construct(private QuotationAccess $access, private QuotationCalculator $calculator, private QuotationDocuments $documents) {}

    public function query(MemberContext $actor): Builder
    {
        return DB::table('finance_quote_templates')->where('agency_id', $actor->agencyReference);
    }

    public function find(MemberContext $actor, string $id): array
    {
        $r = (array) $this->query($actor)->where('id', $id)->firstOrFail();
        $r['definition'] = json_decode($r['definition'], true);
        unset($r['agency_id']);

        return $r;
    }

    public function listing(MemberContext $actor, array $input): array
    {
        return $this->query($actor)->when(! empty($input['archived']), fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))->orderByDesc('is_default')->orderBy('name')->paginate(20, ['id', 'name', 'kind', 'revision', 'is_default', 'archived_at'], 'page', $input['page'] ?? 1)->toArray();
    }

    private function defaults(array $d): array
    {
        $d['title'] = 'Quotation';
        foreach (['event_name', 'event_date', 'valid_until', 'location'] as $key) {
            $d[$key] = null;
        }$d['issue_date'] = '2000-01-01';
        $d['privacy_reviewed'] = false;
        $d['financial_reviewed'] = false;
        foreach ($d['mappings'] as &$field) {
            $field['custom_text'] = '';
        }unset($field);
        if ($d['pdf_mode'] === 'native') {
            $d['source_document_id'] = null;
        }

        return $d;
    }

    public function save(MemberContext $actor, array $input, ?string $id = null): string
    {
        return $this->access->run($actor, 'quotations.templates', function () use ($actor, $input, $id) {
            $d = $this->defaults($input['definition']);
            $this->calculator->calculate($d);
            if ($input['kind'] === 'pdf') {
                $this->access->authorize($actor, 'quotations.import');
                $source = $this->documents->find($actor, $d['source_document_id'] ?? '');
                abort_unless(in_array($source->kind, ['original', 'template'], true) && $d['pdf_mode'] === 'mapped', 422, 'Choose an imported PDF with mapped fields.');
                $d['source_document_id'] = $this->documents->blankTemplate($actor, $d['source_document_id'], $d);
            } else {
                abort_unless($d['pdf_mode'] === 'native', 422);
            }
            $old = $id ? $this->find($actor, $id) : null;
            if ($old) {
                abort_unless(($input['expected_revision'] ?? 0) === $old['revision'], 409);
            }$version = ($old['revision'] ?? 0) + 1;
            $id ??= (string) Str::uuid();
            $fields = ['name' => $input['name'], 'kind' => $input['kind'], 'definition' => json_encode($d), 'revision' => $version, 'updated_at' => now('UTC')];
            if ($old) {
                $this->query($actor)->where('id', $id)->update($fields);
            } else {
                DB::table('finance_quote_templates')->insert($fields + ['id' => $id, 'agency_id' => $actor->agencyReference, 'created_at' => now('UTC')]);
            }
            DB::table('finance_quote_template_versions')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'template_id' => $id, 'version' => $version, 'definition' => json_encode($d), 'actor_id' => $actor->principalReference, 'created_at' => now('UTC')]);
            $this->access->audit($actor, $old ? 'template_updated' : 'template_created', $id);

            return $id;
        });
    }

    public function preview(MemberContext $actor, string $id): object
    {
        return $this->access->run($actor, 'quotations.templates', function () use ($actor, $id) {
            $template = $this->find($actor, $id);
            $definition = $template['definition'];
            $definition['issue_date'] = app(QuotationRepository::class)->today($actor);

            return $this->documents->generate($actor, ['id' => $id, 'number' => 'TEMPLATE-PREVIEW', 'version' => $template['revision'], 'status' => 'draft', 'definition' => $definition, 'totals' => $this->calculator->calculate($definition), 'client' => null, 'lead' => null, 'branding' => app(QuotationBranding::class)->profile($actor)]);
        });
    }

    public function action(MemberContext $actor, string $id, array $input): string
    {
        return $this->access->run($actor, 'quotations.templates', function () use ($actor, $id, $input) {
            $old = $this->find($actor, $id);
            abort_unless($old['revision'] === $input['expected_revision'], 409);
            $action = $input['action'];
            if ($action === 'duplicate') {
                return $this->save($actor, ['definition' => $old['definition'], 'name' => $old['name'].' copy', 'kind' => $old['kind'], 'privacy_reviewed' => true]);
            }
            if ($action === 'default') {
                abort_if($old['archived_at'] !== null, 422);
                $this->query($actor)->where('kind', $old['kind'])->update(['is_default' => false]);
                $fields = ['is_default' => true];
            } else {
                $fields = ['archived_at' => $action === 'archive' ? now('UTC') : null, 'is_default' => false];
            }
            $this->query($actor)->where('id', $id)->update($fields + ['revision' => $old['revision'] + 1, 'updated_at' => now('UTC')]);
            $this->access->audit($actor, 'template_'.$action, $id);

            return $id;
        });
    }
}
