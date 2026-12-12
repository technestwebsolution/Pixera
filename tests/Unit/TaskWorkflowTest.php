<?php

use App\Modules\Workforce\Services\TaskWorkflow;

it('preserves the approved task submission review and revision lifecycle', function () {
    $workflow = new TaskWorkflow;
    $state = $workflow->transition('todo', 'start');
    expect($state)->toBe('in_progress');
    $state = $workflow->transition($state, 'submit');
    expect($state)->toBe('submitted');
    $state = $workflow->transition($state, 'request_revision');
    expect($state)->toBe('in_progress');
    $state = $workflow->transition($state, 'submit');
    expect($workflow->transition($state, 'approve'))->toBe('approved');
});
it('rejects skipped review and edits to approved task state', function () {
    $workflow = new TaskWorkflow;
    foreach ([['todo', 'approve'], ['in_progress', 'approve'], ['approved', 'start'], ['approved', 'submit'], ['submitted', 'start']] as [$state, $action]) {
        expect(fn () => $workflow->transition($state, $action))->toThrow(DomainException::class);
    }
});
