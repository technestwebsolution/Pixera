<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Repositories\CashBookRecords;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ExpenseDocuments
{
    public function __construct(private CashBookAccess $access, private CashBookRecords $records) {}

    public function upload(MemberContext $actor, string $expense, UploadedFile $file): void
    {
        $this->access->authorize($actor, 'cashbook.documents');
        $this->records->expense($actor, $expense);
        $path = $file->storeAs('cashbook/'.$actor->agencyReference.'/proofs', (string) Str::uuid(), 'local');
        abort_unless($path, 503, 'Private proof storage is unavailable.');
        try {
            $this->access->run($actor, 'cashbook.documents', function () use ($actor, $expense, $path, $file): void {
                $old = DB::table('finance_expense_documents')->where('agency_id', $actor->agencyReference)->where('expense_id', $expense)->first();
                if ($old) {
                    abort_unless(hash_equals($old->sha256, hash_file('sha256', $file->getRealPath())), 409, 'A different immutable proof already exists.');
                    Storage::disk('local')->delete($path);

                    return;
                }
                DB::table('finance_expense_documents')->insert(['id' => (string) Str::uuid(), 'agency_id' => $actor->agencyReference, 'expense_id' => $expense, 'path' => $path, 'mime' => $file->getMimeType(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'created_by' => $actor->principalReference, 'created_at' => now('UTC')]);
                chmod(Storage::disk('local')->path($path), 0600);
                app(AgencyAudit::class)->record($actor, 'cashbook.proof_attached', 'expense', $expense, []);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
    }

    public function proof(MemberContext $actor, string $expense): object
    {
        $this->access->authorize($actor, 'cashbook.documents');

        return DB::table('finance_expense_documents')->where('agency_id', $actor->agencyReference)->where('expense_id', $expense)->firstOrFail();
    }

    public function verifiedPath(MemberContext $actor, object $file): string
    {
        abort_unless($file->agency_id === $actor->agencyReference && str_starts_with($file->path, 'cashbook/'.$actor->agencyReference.'/') && ! str_contains($file->path, '..'), 404);
        $path = Storage::disk('local')->path($file->path);
        $root = realpath(Storage::disk('local')->path('cashbook/'.$actor->agencyReference));
        $real = realpath($path);
        abort_unless($root && $real && str_starts_with($real, $root.DIRECTORY_SEPARATOR) && ! is_link($path) && is_file($real) && hash_equals($file->sha256, hash_file('sha256', $real)), 404, 'Private expense document unavailable.');

        return $real;
    }
}
