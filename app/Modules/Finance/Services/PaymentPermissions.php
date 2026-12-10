<?php

namespace App\Modules\Finance\Services;

final class PaymentPermissions
{
    public const ALL = ['payments.view' => 'View payments and balances', 'payments.record' => 'Record client payments', 'payments.correct' => 'Correct and reverse payments', 'payments.refund' => 'Record client refunds', 'payments.receipts' => 'Generate and download payment receipts', 'payments.proofs' => 'Upload and download private payment proofs'];
}
