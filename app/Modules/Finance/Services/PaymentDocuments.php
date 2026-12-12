<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Repositories\PaymentRecords;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class PaymentDocuments
{
    public function __construct(private PaymentAccess $access, private PaymentRecords $records) {}

    public function upload(MemberContext $actor, string $payment, UploadedFile $file): void
    {
        $this->access->authorize($actor, 'payments.proofs');
        $this->records->payment($actor, $payment);
        $path = $file->storeAs('payments/'.$actor->agencyReference.'/proofs', (string) Str::uuid(), 'local');
        abort_unless($path, 503, 'Private proof storage is unavailable.');
        try {
            $this->access->run($actor, 'payments.proofs', function () use ($actor, $payment, $path, $file): void {
                $old = DB::table('finance_payment_documents')->where('agency_id', $actor->agencyReference)->where('payment_id', $payment)->where('kind', 'proof')->first();
                if ($old) {
                    abort_unless(hash_equals($old->sha256, hash_file('sha256', $file->getRealPath())), 409, 'A different immutable proof already exists.');
                    Storage::disk('local')->delete($path);

                    return;
                }
                DB::table('finance_payment_documents')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'payment_id' => $payment, 'kind' => 'proof', 'path' => $path, 'mime' => $file->getMimeType(), 'size_bytes' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'created_at' => now('UTC')]);
                chmod(Storage::disk('local')->path($path), 0600);
                $this->access->record($actor, 'proof_attached', $payment, []);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
    }

    public function proof(MemberContext $actor, string $payment): object
    {
        $this->access->authorize($actor, 'payments.proofs');

        return DB::table('finance_payment_documents')->where('agency_id', $actor->agencyReference)->where('payment_id', $payment)->where('kind', 'proof')->firstOrFail();
    }

    public function verifiedPath(MemberContext $actor, object $file): string
    {
        abort_unless($file->agency_id === $actor->agencyReference && str_starts_with($file->path, 'payments/'.$actor->agencyReference.'/') && ! str_contains($file->path, '..'), 404);
        $path = Storage::disk('local')->path($file->path);
        $root = realpath(Storage::disk('local')->path('payments/'.$actor->agencyReference));
        $real = realpath($path);
        abort_unless($root && $real && str_starts_with($real, $root.DIRECTORY_SEPARATOR) && ! is_link($path) && is_file($real) && hash_equals($file->sha256, hash_file('sha256', $real)), 404, 'Private payment document unavailable.');

        return $real;
    }
}
