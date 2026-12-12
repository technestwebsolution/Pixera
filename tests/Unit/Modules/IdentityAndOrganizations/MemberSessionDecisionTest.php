<?php

declare(strict_types=1);

use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\DTOs\MemberSessionDecision;
use App\Modules\IdentityAndOrganizations\Enums\MemberAuthenticationFailure as Failure;
use App\Modules\IdentityAndOrganizations\Enums\MemberSessionState as State;

test('unauthenticated factories reject failures that require an authenticated identity', function (Failure $failure) {
    expect(fn () => MemberSessionDecision::unauthenticated($failure))->toThrow(InvalidArgumentException::class);
})->with([
    Failure::MissingAgencySelection, Failure::NoEligibleMembership, Failure::InvalidSelection,
    Failure::ForeignPrincipal, Failure::IneligibleMembership, Failure::AmbiguousEvidence, Failure::StaleContext,
]);

test('an invalid-context decision cannot claim that its supplied principal is missing', function () {
    expect(fn () => MemberSessionDecision::invalid(7, Failure::MissingPrincipal))->toThrow(InvalidArgumentException::class);
});

test('unauthenticated decisions preserve supported failures without a principal or context', function (Failure $failure) {
    $decision = MemberSessionDecision::unauthenticated($failure);

    expect($decision->state)->toBe(State::Unauthenticated);
    expect($decision->principalReference)->toBeNull();
    expect($decision->context)->toBeNull();
    expect($decision->failure)->toBe($failure);
})->with([Failure::MissingPrincipal, Failure::InvalidInput]);

test('invalid-context decisions retain identity only and never tenant context', function (Failure $failure) {
    $decision = MemberSessionDecision::invalid(7, $failure);

    expect($decision->state)->toBe(State::InvalidContext);
    expect($decision->principalReference)->toBe(7);
    expect($decision->context)->toBeNull();
    expect($decision->failure)->toBe($failure);
})->with([
    Failure::InvalidInput, Failure::MissingAgencySelection, Failure::NoEligibleMembership, Failure::InvalidSelection,
    Failure::ForeignPrincipal, Failure::IneligibleMembership, Failure::AmbiguousEvidence, Failure::StaleContext,
]);

test('identity-only and invalid-context factories reject nonpositive principals', function (int $principal, string $factory) {
    expect(fn () => $factory === 'identityOnly'
        ? MemberSessionDecision::identityOnly($principal)
        : MemberSessionDecision::invalid($principal, Failure::StaleContext))->toThrow(InvalidArgumentException::class);
})->with([[0, 'identityOnly'], [-1, 'identityOnly'], [0, 'invalid'], [-1, 'invalid']]);

test('selected decision construction retains exact references without a failure classification', function () {
    $context = new MemberContext(7, ' agency-a ', ' member-a ');
    $decision = MemberSessionDecision::selected($context);

    expect($decision->state)->toBe(State::Selected);
    expect($decision->principalReference)->toBe(7);
    expect($decision->context)->toBe($context);
    expect($decision->failure)->toBeNull();
});
