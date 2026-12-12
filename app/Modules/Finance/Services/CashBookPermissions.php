<?php

namespace App\Modules\Finance\Services;

final class CashBookPermissions
{
    public const ALL = ['cashbook.view' => 'View Cash Book', 'cashbook.record' => 'Record business expenses', 'cashbook.correct' => 'Reverse business expenses', 'cashbook.documents' => 'Manage private expense receipts'];
}
