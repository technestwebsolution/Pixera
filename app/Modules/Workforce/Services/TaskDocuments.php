<?php

namespace App\Modules\Workforce\Services;

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantDatabase as DB;
use App\Modules\Workforce\Repositories\TaskRecords;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class TaskDocuments
{
    public function __construct(private TaskAccess $access, private TaskRecords $records, private TaskWrites $writes) {}

    public function upload(MemberContext $actor, string $id, UploadedFile $file, int $revision): object
    {
        $this->access->authorize($actor, 'tasks.submit');
        $this->records->find($actor, $id);
        $path = $file->storeAs('tasks/'.$actor->agencyReference, (string) Str::uuid(), 'local');
        abort_unless($path, 503, 'Private photograph storage is unavailable.');
        try {
            return $this->access->run($actor, 'tasks.submit', function () use ($actor, $id, $file, $revision, $path): object {
                $task = $this->records->find($actor, $id, true);
                abort_unless($this->access->manages($actor) || $task->assigned_membership_id === $actor->membershipReference, 403);
                abort_unless((int) $task->revision === $revision && $task->status === 'in_progress', 409, 'Reload this task; photographs can only be added while work is in progress.');
                $document = (string) Str::uuid();
                DB::table('workforce_task_documents')->insert(['id' => $document, 'agency_id' => $actor->agencyReference, 'task_id' => $id,
                    'submission_round' => $this->writes->round($actor, $id), 'path' => $path, 'mime' => $file->getMimeType(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'created_by' => $actor->principalReference, 'created_at' => now('UTC')]);
                chmod(Storage::disk('local')->path($path), 0600);
                DB::table('workforce_tasks')->where('agency_id', $actor->agencyReference)->where('id', $id)->update(['revision' => $revision + 1, 'updated_at' => now('UTC')]);
                $task = $this->records->find($actor, $id);
                $this->writes->history($actor, $task, 'photograph_uploaded', $task->status, null);

                return $task;
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
    }

    public function download(MemberContext $actor, string $task, string $document): array
    {
        $this->access->authorize($actor);
        $this->records->find($actor, $task);
        $row = DB::table('workforce_task_documents')->where('agency_id', $actor->agencyReference)->where('task_id', $task)->where('id', $document)->firstOrFail();
        $root = realpath(Storage::disk('local')->path('tasks/'.$actor->agencyReference));
        $path = Storage::disk('local')->path($row->path);
        $real = realpath($path);
        abort_unless(str_starts_with($row->path, 'tasks/'.$actor->agencyReference.'/') && ! str_contains($row->path, '..') && $root && $real && str_starts_with($real, $root.DIRECTORY_SEPARATOR) && ! is_link($path) && is_file($real) && hash_equals($row->sha256, hash_file('sha256', $real)), 404);

        return ['path' => $real, 'mime' => $row->mime];
    }
}
