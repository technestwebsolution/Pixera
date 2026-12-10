<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Contracts\AcceptedQuotation;
use App\Modules\Finance\Repositories\QuotationRepository;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;

final class AcceptedQuoteSnapshot implements AcceptedQuotation
{
    public function __construct(private QuotationAccess $access, private QuotationRepository $records) {}

    public function snapshot(MemberContext $actor, string $id, int $version): array
    {
        $this->access->authorize($actor, 'quotations.view');
        $quote = $this->records->find($actor, $id);
        abort_unless($quote->status === 'accepted' && $quote->issued_version === $version, 409, 'Select the current accepted revision.');
        $row = DB::table('finance_quote_revisions')->where('agency_id', $actor->agencyReference)->where('quotation_id', $id)->where('version', $version)->firstOrFail();
        $snapshot = json_decode($row->snapshot, true);

        return ['terms' => $snapshot['definition']['terms'] ?? [], 'event_name' => $snapshot['definition']['event_name'] ?? null, 'event_date' => $snapshot['definition']['event_date'] ?? null, 'location' => $snapshot['definition']['location'] ?? null, 'quotation_id' => $id, 'number' => $quote->number, 'version' => $version, 'client_id' => $quote->client_id, 'lead_id' => $quote->lead_id, 'currency' => $quote->currency, 'totals' => $snapshot['totals'], 'services' => $snapshot['definition']['services'], 'deliverables' => $snapshot['definition']['deliverables'] ?? [], 'payments' => $snapshot['definition']['payments'], 'instalments' => $snapshot['totals']['instalments'], 'document_reference' => $row->document_id];
    }
}
