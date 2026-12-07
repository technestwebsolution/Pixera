<?php

namespace App\Modules\Finance\Services;

final class QuotationPermissions
{
    public const ALL = ['quotations.view' => 'View quotations', 'quotations.create' => 'Create quotations', 'quotations.update' => 'Edit draft quotations', 'quotations.lifecycle' => 'Issue, revise and cancel quotations', 'quotations.pdf' => 'Generate and download private quotation PDFs', 'quotations.import' => 'Import quotation PDFs', 'quotations.templates' => 'Manage quotation templates', 'quotations.archive' => 'Archive draft quotations', 'quotations.decide' => 'Record manual quotation acceptance or decline'];
}
