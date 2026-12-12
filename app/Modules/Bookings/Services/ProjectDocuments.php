<?php

namespace App\Modules\Bookings\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ProjectDocuments
{
    public function __construct(private BookingAccess $access) {}

    public function upload(MemberContext $actor, string $project, UploadedFile $file, string $label): string
    {
        Validator::make(['file' => $file, 'label' => $label], ['file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,txt'], 'label' => ['required', 'string', 'max:200']])->validate();
        $id = (string) Str::uuid();
        $path = 'bookings/'.$actor->agencyReference.'/'.$project.'/'.$id.'.'.$file->extension();
        try {
            return $this->access->run($actor, $project, 'projects.documents.manage', function (object $parent) use ($actor, $project, $file, $label, $path, $id): string {
                $this->access->editable($parent);
                abort_unless($file->storeAs(dirname($path), basename($path), 'local'), 500);
                DB::table('booking_documents')->insert(['id' => $id, 'agency_id' => $actor->agencyReference, 'project_id' => $project, 'label' => $label, 'path' => $path, 'mime' => $file->getMimeType(), 'bytes' => $file->getSize(), 'checksum' => hash_file('sha256', Storage::disk('local')->path($path)), 'created_by' => $actor->principalReference, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
                $this->access->record($actor, $project, 'document.uploaded', ['document_id' => $id]);

                return $id;
            });
        } catch (\Throwable $failure) {
            Storage::disk('local')->delete($path);
            throw $failure;
        }
    }

    public function download(MemberContext $actor, string $project, string $id): BinaryFileResponse
    {
        $this->access->authorize($actor, 'projects.documents.manage');
        $row = DB::table('booking_documents')->where('agency_id', $actor->agencyReference)->where('project_id', $project)->where('id', $id)->whereNull('archived_at')->firstOrFail();
        $path = Storage::disk('local')->path($row->path);
        abort_unless(is_file($path) && hash_equals($row->checksum, hash_file('sha256', $path)), 409);

        return response()->download($path, 'event-document-'.substr($id, 0, 8).'.'.pathinfo($path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function update(MemberContext $actor, string $project, string $id, array $input): void
    {
        $data = Validator::make($input, ['label' => ['required', 'string', 'max:200'], 'expected_revision' => ['required', 'integer'], 'archive' => ['sometimes', 'boolean']])->validate();
        $this->access->run($actor, $project, 'projects.documents.manage', function (object $parent) use ($actor, $project, $id, $data): void {
            $this->access->editable($parent);
            $query = DB::table('booking_documents')->where('agency_id', $actor->agencyReference)->where('project_id', $project)->where('id', $id);
            $row = (clone $query)->firstOrFail();
            $this->access->revision($row, $data['expected_revision']);
            $query->update(['label' => $data['label'], 'archived_at' => array_key_exists('archive', $data) ? ($data['archive'] ? now('UTC') : null) : $row->archived_at, 'revision' => $row->revision + 1, 'updated_at' => now('UTC')]);
            $this->access->record($actor, $project, 'document.updated', ['document_id' => $id]);
        });
    }
}
