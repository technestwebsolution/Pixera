<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Contracts\QuotationReads;
use App\Modules\Finance\Http\Requests\QuotationRequest;
use App\Modules\Finance\Services\QuotationAccess;
use App\Modules\Finance\Services\QuotationCalculator;
use App\Modules\Finance\Services\QuotationContacts;
use App\Modules\Finance\Services\QuotationDocuments;
use App\Modules\Finance\Services\QuotationPdf;
use App\Modules\Finance\Services\QuotationTemplates;
use App\Modules\Finance\Services\QuotationWrites;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyPreferences;
use App\Modules\IdentityAndOrganizations\Services\QuotationBranding;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class QuotationController
{
    public function __construct(private QuotationReads $records, private QuotationAccess $access, private QuotationWrites $writes, private QuotationTemplates $templates, private QuotationDocuments $documents) {}

    public function read(QuotationRequest $r): JsonResponse
    {
        $a = $r->attributes->get(MemberContext::class);
        $input = $r->validated();
        $data = match ($r->route('operation')) {
            'summary' => $this->records->summary($a),'show' => $this->view($a, $r->route('quotation')),
            'options' => [
                'branding' => app(QuotationBranding::class)->profile($a),
                'currencies' => AgencyPreferences::CURRENCIES,
                'pdf_available' => app(QuotationPdf::class)->available(),
                'pdf_import_available' => app(QuotationPdf::class)->importsAvailable(),
                'google_drive_available' => false,
                'receipts_available' => config('payments.enabled') === true,
            ],
            'catalog' => app(QuotationBranding::class)->catalog($a, $input['category'] ?? 'crew_roles', $input['page'] ?? 1),
            'prefill' => app(QuotationContacts::class)->snapshots($a, $input['client_id'] ?? null, $input['lead_id'] ?? null),
            'templates' => $this->templates->listing($a, $input),'template' => $this->templates->find($a, $r->route('template')),
            'document' => $this->documentMetadata($a, $r->route('document')),
            default => $this->records->listing($a, $input),
        };

        return response()->json(['data' => $data]);
    }

    private function view(MemberContext $a, string $id): array
    {
        $data = $this->records->detail($a, $id);
        if ($data['status'] !== 'draft' && $data['issued_version'] > 0) {
            $revision = DB::table('finance_quote_revisions')->where('agency_id', $a->agencyReference)->where('quotation_id', $id)->where('version', $data['issued_version'])->firstOrFail();
            $data['snapshot'] = json_decode($revision->snapshot, true);
        } else {
            $data['snapshot'] = $this->writes->snapshot($a, $this->records->find($a, $id));
        }

        return $data;
    }

    private function documentMetadata(MemberContext $a, string $id): array
    {
        $this->access->authorize($a, 'quotations.import');

        return $this->documents->metadata($this->documents->find($a, $id));
    }

    public function write(QuotationRequest $r): JsonResponse
    {
        $a = $r->attributes->get(MemberContext::class);
        $input = $r->validated();
        if (isset($input['definition'])) {
            $input['definition']['deliverables'] = array_values(array_filter(
                $input['definition']['deliverables'],
                static fn (array $row): bool => filled($row['heading'] ?? null),
            ));
        }
        $id = $r->route('quotation');
        $operation = $r->route('operation');
        if ($operation === 'calculate') {
            $this->access->authorize($a, 'quotations.create');

            return response()->json(['data' => app(QuotationCalculator::class)->calculate($input['definition'])]);
        }
        if ($operation === 'review') {
            return response()->json(['data' => $this->documents->review($a, $r->route('document'), $input)]);
        }
        if ($operation === 'upload') {
            return response()->json(['data' => $this->documents->upload($a, $r->file('file'))], 201);
        }
        if (str_starts_with($operation, 'template-')) {
            $template = match ($operation) {
                'template-action' => $this->templates->action($a, $r->route('template'), $input),default => $this->templates->save($a, $input, $r->route('template'))
            };

            return response()->json(['data' => $this->templates->find($a, $template)]);
        }
        if ($operation === 'create') {
            $id = $this->writes->create($a, $input);
        } elseif ($operation === 'update') {
            $this->writes->update($a, $id, $input);
        } elseif ($operation === 'duplicate') {
            $id = $this->writes->duplicate($a, $id, $input);
        } else {
            $this->writes->transition($a, $id, $input);
        }

        return response()->json(['data' => $this->records->detail($a, $id)], $operation === 'create' ? 201 : 200);
    }

    public function templatePdf(QuotationRequest $r): Response
    {
        $a = $r->attributes->get(MemberContext::class);
        $row = $this->templates->preview($a, $r->route('template'));

        return response()->file($this->documents->path($row), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'"]);
    }

    public function pdf(QuotationRequest $r): Response
    {
        $a = $r->attributes->get(MemberContext::class);
        $input = $r->validated();
        $row = $this->writes->pdf($a, $r->route('quotation'), $input['version'] ?? null);

        return response()->file($this->documents->path($row), ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$row->filename.'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'"]);
    }

    public function document(QuotationRequest $r): Response
    {
        $a = $r->attributes->get(MemberContext::class);
        $this->access->authorize($a, 'quotations.import');
        $row = $this->documents->find($a, $r->route('document'));
        $input = $r->validated();
        if ($r->route('operation') === 'preview') {
            $output = app(QuotationPdf::class)->preview($this->documents->path($row), (int) ($input['page'] ?? 1));

            return response()->file($output, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'])->deleteFileAfterSend(true);
        }

        return response()->download($this->documents->path($row), 'original-'.$row->id.'.pdf', ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
