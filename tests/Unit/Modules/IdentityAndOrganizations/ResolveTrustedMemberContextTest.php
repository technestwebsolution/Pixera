<?php

declare(strict_types=1);

use App\Modules\IdentityAndOrganizations\Actions\ResolveMemberSessionContext;
use App\Modules\IdentityAndOrganizations\Actions\ResolveTrustedMemberContext;
use App\Modules\IdentityAndOrganizations\Contracts\MembershipAccess;
use App\Modules\IdentityAndOrganizations\DTOs\MemberCandidate;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Enums\MemberAuthenticationFailure as Failure;

function trustedContextResolver(Closure $query): ResolveTrustedMemberContext
{
    return new ResolveTrustedMemberContext(new class($query) implements MembershipAccess
    {
        public function __construct(private Closure $query) {}

        public function candidatesForPrincipal(int $principalReference): array
        {
            return ($this->query)($principalReference);
        }
    }, new ResolveMemberSessionContext);
}

test('identity-only and absent principals do not query membership persistence', function (mixed $principal) {
    $resolver = trustedContextResolver(function (): never {
        throw new LogicException('Must not query.');
    });
    expect($resolver->execute($principal)->context)->toBeNull();
})->with([null, 7, '7']);

test('repository failures and invalid return types never retain context', function (Closure $query) {
    $decision = trustedContextResolver($query)->execute(7, 'agency-a', new MemberContext(7, 'agency-a', 'member-a'));
    expect($decision->failure)->toBe(Failure::QueryFailure);
    expect($decision->context)->toBeNull();
})->with([fn () => throw new RuntimeException('Synthetic failure.'), fn () => 'not-an-array']);

test('trusted query results still undergo all principal shape and ambiguity checks', function (array $rows, Failure $failure) {
    $decision = trustedContextResolver(fn () => $rows)->execute(7, 'agency-a');
    expect($decision->failure)->toBe($failure);
    expect($decision->context)->toBeNull();
})->with([
    [[new MemberCandidate(8, 'agency-a', 'member-a', true)], Failure::ForeignPrincipal],
    [[new stdClass], Failure::InvalidInput],
    [[new MemberCandidate(7, 'agency-a', 'member-a', true), new MemberCandidate(7, 'agency-a', 'member-b', true)], Failure::AmbiguousEvidence],
]);

test('revalidation retrieves fresh evidence on every call and rejects replacement membership', function () {
    $calls = 0;
    $resolver = trustedContextResolver(function (int $principal) use (&$calls): array {
        $calls++;

        return [new MemberCandidate($principal, 'agency-a', $calls === 1 ? 'member-a' : 'member-b', true)];
    });
    $first = $resolver->execute(7, 'agency-a');
    $second = $resolver->execute(7, 'agency-a', $first->context);
    expect($calls)->toBe(2);
    expect($second->failure)->toBe(Failure::StaleContext);
    expect($second->context)->toBeNull();
});
