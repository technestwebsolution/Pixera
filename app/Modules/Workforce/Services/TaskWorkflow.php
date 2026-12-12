<?php

namespace App\Modules\Workforce\Services;

use DomainException;

final class TaskWorkflow
{
    public const STATES = ['todo', 'in_progress', 'submitted', 'approved'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public function transition(string $current, string $action): string
    {
        $next = match ([$current, $action]) {
            ['todo', 'start'], ['submitted', 'request_revision'] => 'in_progress',
            ['in_progress', 'submit'] => 'submitted',
            ['submitted', 'approve'] => 'approved',
            default => null,
        };
        if ($next === null) {
            throw new DomainException('This action is unavailable in the current task state.');
        }

        return $next;
    }
}
