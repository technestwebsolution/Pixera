<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\PaymentRequest;
use App\Modules\Finance\Services\PaymentAccess;
use App\Modules\Finance\Services\PaymentDocuments;
use App\Modules\Finance\Services\PaymentObligations;
use App\Modules\Finance\Services\PaymentPosting;
use App\Modules\Finance\Services\PaymentReports;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PaymentController
{
    public function __construct(private PaymentAccess $access, private PaymentReports $reports, private PaymentPosting $posting, private PaymentDocuments $documents, private PaymentObligations $accounts) {}

    public function index(PaymentRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $input = $request->validated();
        $this->access->authorize($actor);
        $data = match ($request->route('operation')) {
            'dashboard' => $this->reports->dashboard($actor, $input['period'] ?? 'Monthly'),
            'event' => $this->accounts->event($actor, $request->route('event')),
            'client' => $this->accounts->client($actor, $request->route('client'), $input['page'] ?? 1),
            default => $this->reports->listing($actor, $input),
        };

        return response()->json(['data' => $data]);
    }

    public function store(PaymentRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->posting->post($request->attributes->get(MemberContext::class), $request->validated())], 201);
    }

    public function adjustment(PaymentRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->posting->adjust($request->attributes->get(MemberContext::class), $request->route('payment'), $request->validated())], 201);
    }

    public function upload(PaymentRequest $request): JsonResponse
    {
        $this->documents->upload($request->attributes->get(MemberContext::class), $request->route('payment'), $request->file('file'));

        return response()->json(['data' => ['stored' => true]]);
    }

    public function proof(PaymentRequest $request): BinaryFileResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $file = $this->documents->proof($actor, $request->route('payment'));

        return response()->download($this->documents->verifiedPath($actor, $file), 'payment-proof', ['Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
