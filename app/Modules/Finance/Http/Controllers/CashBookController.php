<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\CashBookRequest;
use App\Modules\Finance\Repositories\CashBookRecords;
use App\Modules\Finance\Services\CashBookAccess;
use App\Modules\Finance\Services\ExpenseDocuments;
use App\Modules\Finance\Services\ExpensePosting;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class CashBookController
{
    public function __construct(private CashBookAccess $access, private CashBookRecords $records, private ExpensePosting $posting, private ExpenseDocuments $documents) {}

    public function index(CashBookRequest $request): JsonResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $this->access->authorize($actor);
        $input = $request->validated();
        $query = $this->records->movements($actor);
        foreach (['currency', 'method', 'event_id', 'source'] as $field) {
            if (! empty($input[$field])) {
                $query->where($field, $input[$field]);
            }
        }
        if (! empty($input['from'])) {
            $query->where('movement_date', '>=', $input['from']);
        }
        if (! empty($input['to'])) {
            $query->where('movement_date', '<=', $input['to']);
        }
        $totals = (clone $query)->selectRaw('currency, SUM(CASE WHEN signed_minor>0 THEN signed_minor ELSE 0 END) as incoming_minor, SUM(CASE WHEN signed_minor<0 THEN -signed_minor ELSE 0 END) as outgoing_minor, SUM(signed_minor) as net_minor')->groupBy('currency')->orderBy('currency')->get();

        return response()->json(['data' => ['summary' => $totals, 'records' => $query->orderByDesc('movement_date')->orderByDesc('created_at')->orderByDesc('id')->paginate(20, ['*'], 'page', $input['page'] ?? 1)->toArray()]]);
    }

    public function store(CashBookRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->posting->post($request->attributes->get(MemberContext::class), $request->validated(), $request->route('expense'))], 201);
    }

    public function upload(CashBookRequest $request): JsonResponse
    {
        $this->documents->upload($request->attributes->get(MemberContext::class), $request->route('expense'), $request->file('file'));

        return response()->json(['data' => ['stored' => true]]);
    }

    public function document(CashBookRequest $request): BinaryFileResponse
    {
        $actor = $request->attributes->get(MemberContext::class);
        $file = $this->documents->proof($actor, $request->route('expense'));

        return response()->download($this->documents->verifiedPath($actor, $file), 'expense-receipt', ['Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
