<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Repositories\PaymentRecords;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\QuotationBranding;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class PaymentReceipts
{
    public function __construct(private PaymentAccess $access, private PaymentRecords $records, private QuotationBranding $branding, private QuotationPdf $pdf) {}

    public function create(MemberContext $actor, string $payment): array
    {
        return $this->access->run($actor, 'payments.receipts', function () use ($actor, $payment): array {
            $row = $this->records->payment($actor, $payment);
            abort_unless($row->kind === 'collection', 422, 'A receipt records a collection, not a refund or reversal.');
            $old = DB::table('finance_payment_receipts')->where('agency_id', $actor->agencyReference)->where('payment_id', $payment)->first();
            if ($old) {
                return ['id' => $old->id, 'number' => $old->number];
            }
            $obligation = $this->records->obligations($actor)->where('id', $row->obligation_id)->firstOrFail();
            DB::table('finance_receipt_sequences')->insertOrIgnore(['agency_id' => $actor->agencyReference, 'next_number' => 1]);
            $sequence = DB::table('finance_receipt_sequences')->where('agency_id', $actor->agencyReference)->lockForUpdate()->firstOrFail();
            $number = 'RCP-'.str_pad((string) $sequence->next_number, 6, '0', STR_PAD_LEFT);
            DB::table('finance_receipt_sequences')->where('agency_id', $actor->agencyReference)->increment('next_number');
            $commercial = json_decode($obligation->snapshot, true, 512, JSON_THROW_ON_ERROR);
            $received = $this->records->received($actor, $obligation->id);
            $snapshot = ['number' => $number, 'studio' => $this->branding->profile($actor), 'client' => $commercial['client'], 'event' => $commercial['event'], 'payment' => array_intersect_key((array) $row, array_flip(['id', 'amount_minor', 'currency', 'payment_date', 'method', 'transaction_reference'])), 'package_minor' => (int) $obligation->amount_minor, 'received_minor' => $received, 'remaining_minor' => (int) $obligation->amount_minor - $received, 'captured_at' => now('UTC')->toIso8601String()];
            $id = (string) Str::uuid();
            DB::table('finance_payment_receipts')->insert(['id' => $id, 'agency_id' => $actor->agencyReference, 'payment_id' => $payment, 'number' => $number, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'created_at' => now('UTC')]);
            $this->access->record($actor, 'receipt_generated', $id, ['payment_id' => $payment, 'number' => $number]);

            return ['id' => $id, 'number' => $number];
        });
    }

    public function snapshot(MemberContext $actor, string $id): array
    {
        $this->access->authorize($actor, 'payments.receipts');
        $row = DB::table('finance_payment_receipts')->where('agency_id', $actor->agencyReference)->where('id', $id)->firstOrFail();

        return ['id' => $row->id, 'number' => $row->number, 'payment_id' => $row->payment_id, 'snapshot' => json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR)];
    }

    public function download(MemberContext $actor, string $id): string
    {
        $data = $this->snapshot($actor, $id);
        $row = DB::table('finance_payment_documents')->where('agency_id', $actor->agencyReference)->where('payment_id', $data['payment_id'])->where('kind', 'receipt')->first();
        if ($row) {
            return app(PaymentDocuments::class)->verifiedPath($actor, $row);
        }
        $relative = 'payments/'.$actor->agencyReference.'/receipts/'.$id.'.pdf';
        $absolute = Storage::disk('local')->path($relative);
        $directory = dirname($absolute);
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $temporary = $directory.'/'.Str::uuid().'.pdf';
        try {
            $this->pdf->renderHtml(view('payments.receipt', ['receipt' => $data['snapshot']])->render(), $temporary);
            $document = $this->access->run($actor, 'payments.receipts', function () use ($actor, $data, $relative, $absolute, $temporary): object {
                $existing = DB::table('finance_payment_documents')->where('agency_id', $actor->agencyReference)->where('payment_id', $data['payment_id'])->where('kind', 'receipt')->first();
                if ($existing) {
                    return $existing;
                }
                abort_unless(rename($temporary, $absolute), 503, 'Receipt file could not be finalized.');
                chmod($absolute, 0600);
                $record = ['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'payment_id' => $data['payment_id'], 'kind' => 'receipt', 'path' => $relative, 'mime' => 'application/pdf', 'size_bytes' => filesize($absolute), 'sha256' => hash_file('sha256', $absolute), 'created_at' => now('UTC')];
                DB::table('finance_payment_documents')->insert($record);

                return (object) $record;
            });
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        return app(PaymentDocuments::class)->verifiedPath($actor, $document);
    }
}
