<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\PaymentRequest;
use App\Modules\Finance\Services\PaymentReceipts;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PaymentReceiptController
{
    public function __construct(private PaymentReceipts $receipts) {}

    public function store(PaymentRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->receipts->create($request->attributes->get(MemberContext::class), $request->route('payment'))], 201);
    }

    public function show(PaymentRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->receipts->snapshot($request->attributes->get(MemberContext::class), $request->route('receipt'))]);
    }

    public function download(PaymentRequest $request): BinaryFileResponse
    {
        return response()->download($this->receipts->download($request->attributes->get(MemberContext::class), $request->route('receipt')), 'payment-receipt.pdf', ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
