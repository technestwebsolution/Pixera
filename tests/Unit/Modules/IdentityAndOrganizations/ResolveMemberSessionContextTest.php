<?php

declare(strict_types=1);

use App\Modules\IdentityAndOrganizations\Actions\ResolveMemberSessionContext;
use App\Modules\IdentityAndOrganizations\DTOs\MemberCandidate;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Enums\MemberAuthenticationFailure as Failure;
use App\Modules\IdentityAndOrganizations\Enums\MemberSessionState as State;

test('a supplied identity without explicit selection remains identity-only even with one eligible candidate', function () {
    $decision = (new ResolveMemberSessionContext)->execute(7, null, [new MemberCandidate(7, 'agency-a', 'member-a', true)]);

    expect($decision->state)->toBe(State::IdentityOnly);
    expect($decision->principalReference)->toBe(7);
    expect($decision->context)->toBeNull();
    expect($decision->failure)->toBe(Failure::MissingAgencySelection);
});

test('missing or malformed principals cannot retain supplied context', function (mixed $principal, Failure $failure) {
    $decision = (new ResolveMemberSessionContext)->execute($principal, 'agency-a', [], new MemberContext(7, 'agency-a', 'member-a'));

    expect($decision->state)->toBe(State::Unauthenticated);
    expect($decision->principalReference)->toBeNull();
    expect($decision->context)->toBeNull();
    expect($decision->failure)->toBe($failure);
})->with([[null, Failure::MissingPrincipal], [0, Failure::InvalidInput], [-1, Failure::InvalidInput], ['7', Failure::InvalidInput], [7.0, Failure::InvalidInput], [true, Failure::InvalidInput], [[], Failure::InvalidInput]]);

test('explicit selection returns only exact references and does not mutate the supplied evidence', function () {
    $candidates = [new MemberCandidate(7, 'agency-a', 'member-a', true), new MemberCandidate(7, ' agency-b ', ' member-b ', true)];
    $decision = (new ResolveMemberSessionContext)->execute(7, ' agency-b ', $candidates);

    expect($decision->state)->toBe(State::Selected);
    expect($decision->failure)->toBeNull();
    expect(get_object_vars($decision->context))->toBe(['principalReference' => 7, 'agencyReference' => ' agency-b ', 'membershipReference' => ' member-b ']);
    expect($candidates[0]->agencyReference)->toBe('agency-a');
});

test('malformed evidence and selections drop context', function (mixed $agency, mixed $candidates, Failure $failure) {
    $decision = (new ResolveMemberSessionContext)->execute(7, $agency, $candidates);

    expect($decision->state)->toBe(State::InvalidContext);
    expect($decision->context)->toBeNull();
    expect($decision->failure)->toBe($failure);
})->with([
    [123, [], Failure::InvalidInput], [[], [], Failure::InvalidInput], ['agency-a', null, Failure::InvalidInput],
    ['agency-a', 'not-evidence', Failure::InvalidInput], ['agency-a', [2 => new MemberCandidate(7, 'agency-a', 'member-a', true)], Failure::InvalidInput],
    ['agency-a', [new stdClass], Failure::InvalidInput], ['agency-a', [], Failure::NoEligibleMembership],
    ['agency-b', [new MemberCandidate(7, 'agency-a', 'member-a', true)], Failure::InvalidSelection],
    ['', [new MemberCandidate(7, 'agency-a', 'member-a', true)], Failure::InvalidSelection],
    ['agency-a', [new MemberCandidate(8, 'agency-a', 'member-a', true)], Failure::ForeignPrincipal],
    ['agency-a', [new MemberCandidate(7, 'agency-a', 'member-a', false)], Failure::IneligibleMembership],
    ['agency-b', [new MemberCandidate(7, 'agency-a', 'member-a', false)], Failure::NoEligibleMembership],
]);

test('foreign evidence cannot be hidden beside a valid selected membership', function () {
    $decision = (new ResolveMemberSessionContext)->execute(7, 'agency-a', [new MemberCandidate(7, 'agency-a', 'member-a', true), new MemberCandidate(8, 'agency-b', 'member-b', true)]);

    expect($decision->failure)->toBe(Failure::ForeignPrincipal);
    expect($decision->context)->toBeNull();
});

test('duplicate or ambiguous membership evidence is never silently discarded', function (array $candidates) {
    $decision = (new ResolveMemberSessionContext)->execute(7, 'agency-a', $candidates);

    expect($decision->failure)->toBe(Failure::AmbiguousEvidence);
    expect($decision->context)->toBeNull();
})->with([
    [[new MemberCandidate(7, 'agency-a', 'member-a', true), new MemberCandidate(7, 'agency-a', 'member-a', true)]],
    [[new MemberCandidate(7, 'agency-a', 'member-a', true), new MemberCandidate(7, 'agency-a', 'other-member', true)]],
    [[new MemberCandidate(7, 'agency-a', 'member-a', true), new MemberCandidate(7, 'agency-a', 'other-member', false)]],
    [[new MemberCandidate(7, 'agency-a', 'member-a', true), new MemberCandidate(7, 'agency-b', 'member-b', true), new MemberCandidate(7, 'agency-b', 'other-member', true)]],
]);

test('fresh matching evidence validates a previously selected reference', function () {
    $previous = new MemberContext(7, 'agency-a', 'member-a');
    $decision = (new ResolveMemberSessionContext)->execute(7, 'agency-a', [new MemberCandidate(7, 'agency-a', 'member-a', true)], $previous);

    expect($decision->state)->toBe(State::Selected);
    expect($decision->context)->not->toBe($previous);
    expect($decision->context->membershipReference)->toBe('member-a');
});

test('stale or revoked context is removed instead of retained', function (mixed $agency, array $candidates, mixed $previous, Failure $failure) {
    $decision = (new ResolveMemberSessionContext)->execute(7, $agency, $candidates, $previous);

    expect($decision->state)->toBe(State::InvalidContext);
    expect($decision->context)->toBeNull();
    expect($decision->failure)->toBe($failure);
})->with([
    ['agency-a', [], new MemberContext(8, 'agency-a', 'member-a'), Failure::StaleContext],
    ['agency-b', [new MemberCandidate(7, 'agency-b', 'member-b', true)], new MemberContext(7, 'agency-a', 'member-a'), Failure::StaleContext],
    ['agency-a', [new MemberCandidate(7, 'agency-a', 'replacement-member', true)], new MemberContext(7, 'agency-a', 'member-a'), Failure::StaleContext],
    ['agency-a', [new MemberCandidate(7, 'agency-a', 'member-a', false)], new MemberContext(7, 'agency-a', 'member-a'), Failure::IneligibleMembership],
    ['agency-a', [], new MemberContext(7, 'agency-a', 'member-a'), Failure::NoEligibleMembership],
    [null, [], new MemberContext(7, 'agency-a', 'member-a'), Failure::MissingAgencySelection],
    ['agency-a', [], ['untrusted' => 'context'], Failure::InvalidInput],
]);

test('one resolver cannot retain a prior successful context after revocation or a new identity-only decision', function () {
    $resolver = new ResolveMemberSessionContext;
    $first = $resolver->execute(7, 'agency-a', [new MemberCandidate(7, 'agency-a', 'member-a', true)]);
    $revoked = $resolver->execute(7, 'agency-a', [new MemberCandidate(7, 'agency-a', 'member-a', false)], $first->context);
    $identityOnly = $resolver->execute(7);

    expect($first->state)->toBe(State::Selected);
    expect($revoked->context)->toBeNull();
    expect($identityOnly->state)->toBe(State::IdentityOnly);
    expect($identityOnly->context)->toBeNull();
});
