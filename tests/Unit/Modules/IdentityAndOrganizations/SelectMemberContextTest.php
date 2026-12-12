<?php

declare(strict_types=1);

use App\Modules\IdentityAndOrganizations\Actions\SelectMemberContext;
use App\Modules\IdentityAndOrganizations\DTOs\MemberCandidate;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;

test('explicit selection returns only the exact non-authorizing references', function (string $agency, string $membership) {
    $candidates = [
        new MemberCandidate(7, 'agency-a', 'membership-a', true),
        new MemberCandidate(7, 'agency-b', 'membership-b', true),
    ];

    $context = (new SelectMemberContext)->execute(7, $agency, $candidates);

    expect(get_object_vars($context))->toBe([
        'principalReference' => 7,
        'agencyReference' => $agency,
        'membershipReference' => $membership,
    ]);
})->with([
    'explicit agency A' => ['agency-a', 'membership-a'],
    'explicit agency B' => ['agency-b', 'membership-b'],
]);

test('selection is repeatable and independent of unrelated candidate ordering', function () {
    $candidates = [
        new MemberCandidate(7, 'agency-a', 'membership-a', false),
        new MemberCandidate(7, 'agency-b', 'membership-b', true),
    ];
    $original = $candidates;
    $selector = new SelectMemberContext;

    $first = $selector->execute(7, 'agency-b', $candidates);
    $second = $selector->execute(7, 'agency-b', array_reverse($candidates));
    $repeated = $selector->execute(7, 'agency-b', $candidates);

    expect(get_object_vars($first))->toBe(get_object_vars($second));
    expect(get_object_vars($repeated))->toBe(get_object_vars($first));
    expect($candidates)->toBe($original);
});

test('opaque references are preserved without database key assumptions or normalization', function () {
    $candidate = new MemberCandidate(PHP_INT_MAX, ' agency-ગુજરાતી ', ' membership-हिन्दी ', true);

    $context = (new SelectMemberContext)->execute(PHP_INT_MAX, ' agency-ગુજરાતી ', [$candidate]);

    expect(get_object_vars($context))->toBe([
        'principalReference' => PHP_INT_MAX,
        'agencyReference' => ' agency-ગુજરાતી ',
        'membershipReference' => ' membership-हिन्दी ',
    ]);
});

test('missing agency selection never selects even a single available candidate', function () {
    $selector = new SelectMemberContext;
    $candidate = new MemberCandidate(7, 'agency-a', 'membership-a', true);

    expect(fn () => $selector->execute(7, candidates: [$candidate]))
        ->toThrow(InvalidArgumentException::class);
});

test('missing required values reject instead of constructing partial state', function (string $operation) {
    $call = match ($operation) {
        'context' => fn () => new MemberContext,
        'candidate' => fn () => new MemberCandidate,
        'candidate active' => fn () => new MemberCandidate(7, 'agency-a', 'membership-a'),
        'selection' => fn () => (new SelectMemberContext)->execute(),
        'candidate list' => fn () => (new SelectMemberContext)->execute(7, 'agency-a'),
    };

    expect($call)->toThrow(InvalidArgumentException::class);
})->with(['context', 'candidate', 'candidate active', 'selection', 'candidate list']);

test('invalid opaque references reject at every relevant boundary', function (mixed $reference, string $boundary) {
    $candidate = new MemberCandidate(7, 'agency-a', 'membership-a', true);
    $call = match ($boundary) {
        'context agency' => fn () => new MemberContext(7, $reference, 'membership-a'),
        'context membership' => fn () => new MemberContext(7, 'agency-a', $reference),
        'candidate agency' => fn () => new MemberCandidate(7, $reference, 'membership-a', true),
        'candidate membership' => fn () => new MemberCandidate(7, 'agency-a', $reference, true),
        'selection agency' => fn () => (new SelectMemberContext)->execute(7, $reference, [$candidate]),
    };

    expect($call)->toThrow(InvalidArgumentException::class);
})->with([
    'empty' => [''],
    'spaces' => ['   '],
    'Unicode whitespace' => ["\u{00A0}\u{2003}"],
    'line break' => ["agency\nvalue"],
    'null byte' => ["agency\0value"],
    'tab' => ["agency\tvalue"],
    'delete control' => ["agency\x7Fvalue"],
    'Unicode control' => ["agency\u{0085}value"],
    'malformed UTF-8' => ["\xC3\x28"],
])->with(['context agency', 'context membership', 'candidate agency', 'candidate membership', 'selection agency']);

test('coercive PHP callers cannot turn wrong scalar types into valid facts', function (string $operation, array $arguments) {
    /** @var Closure(string, array): mixed $callFromWeakFile */
    $callFromWeakFile = eval('declare(strict_types=0); return static function (string $operation, array $arguments): mixed {
        return match ($operation) {
            "context" => new \\App\\Modules\\IdentityAndOrganizations\\DTOs\\MemberContext(...$arguments),
            "candidate" => new \\App\\Modules\\IdentityAndOrganizations\\DTOs\\MemberCandidate(...$arguments),
            "selection" => (new \\App\\Modules\\IdentityAndOrganizations\\Actions\\SelectMemberContext)->execute(...$arguments),
        };
    };');

    expect(fn () => $callFromWeakFile($operation, $arguments))->toThrow(InvalidArgumentException::class);
})->with([
    'context numeric-string principal' => ['context', ['7', 'agency-a', 'membership-a']],
    'context float principal' => ['context', [7.0, 'agency-a', 'membership-a']],
    'context boolean principal' => ['context', [true, 'agency-a', 'membership-a']],
    'context null principal' => ['context', [null, 'agency-a', 'membership-a']],
    'context numeric agency' => ['context', [7, 12, 'membership-a']],
    'context boolean membership' => ['context', [7, 'agency-a', true]],
    'context null membership' => ['context', [7, 'agency-a', null]],
    'context array agency' => ['context', [7, [], 'membership-a']],
    'candidate numeric-string principal' => ['candidate', ['7', 'agency-a', 'membership-a', true]],
    'candidate numeric membership' => ['candidate', [7, 'agency-a', 12, true]],
    'candidate integer active' => ['candidate', [7, 'agency-a', 'membership-a', 1]],
    'candidate string active' => ['candidate', [7, 'agency-a', 'membership-a', 'false']],
    'candidate float active' => ['candidate', [7, 'agency-a', 'membership-a', 0.0]],
    'candidate null active' => ['candidate', [7, 'agency-a', 'membership-a', null]],
    'selection numeric-string principal' => ['selection', ['7', 'agency-a', []]],
    'selection float principal' => ['selection', [7.0, 'agency-a', []]],
    'selection boolean agency' => ['selection', [7, true, []]],
    'selection null agency' => ['selection', [7, null, []]],
]);

test('nonpositive principals reject in DTOs and selection', function (int $principal) {
    expect(fn () => new MemberContext($principal, 'agency-a', 'membership-a'))->toThrow(InvalidArgumentException::class);
    expect(fn () => new MemberCandidate($principal, 'agency-a', 'membership-a', true))->toThrow(InvalidArgumentException::class);
    expect(fn () => (new SelectMemberContext)->execute($principal, 'agency-a', []))->toThrow(InvalidArgumentException::class);
})->with([0, -1]);

test('selection never normalizes or falls back to another agency', function (string $agency) {
    $candidates = [
        new MemberCandidate(7, 'agency-a', 'membership-a', true),
        new MemberCandidate(7, 'agency-b', 'membership-b', true),
    ];

    expect(fn () => (new SelectMemberContext)->execute(7, $agency, $candidates))
        ->toThrow(InvalidArgumentException::class);
})->with(['agency-missing', 'AGENCY-A', ' agency-a', 'agency-a ']);

test('empty candidate evidence cannot produce a context', function () {
    expect(fn () => (new SelectMemberContext)->execute(7, 'agency-a', []))
        ->toThrow(InvalidArgumentException::class);
});

test('inactive selected membership never falls back to an active different agency', function () {
    $candidates = [
        new MemberCandidate(7, 'agency-a', 'membership-a', false),
        new MemberCandidate(7, 'agency-b', 'membership-b', true),
    ];

    expect(fn () => (new SelectMemberContext)->execute(7, 'agency-a', $candidates))
        ->toThrow(InvalidArgumentException::class);
});

test('duplicate or ambiguous selected memberships reject regardless of order', function (string $membership, bool $active) {
    $first = new MemberCandidate(7, 'agency-a', 'membership-a', true);
    $second = new MemberCandidate(7, 'agency-a', $membership, $active);
    $selector = new SelectMemberContext;

    expect(fn () => $selector->execute(7, 'agency-a', [$first, $second]))->toThrow(InvalidArgumentException::class);
    expect(fn () => $selector->execute(7, 'agency-a', [$second, $first]))->toThrow(InvalidArgumentException::class);
})->with([
    'exact duplicate' => ['membership-a', true],
    'different selected membership' => ['membership-other', true],
    'active and inactive evidence' => ['membership-other', false],
]);

test('wrong-principal evidence is never ignored even outside the selected agency', function (string $foreignAgency) {
    $valid = new MemberCandidate(7, 'agency-a', 'membership-a', true);
    $foreign = new MemberCandidate(8, $foreignAgency, 'foreign-membership', true);
    $selector = new SelectMemberContext;

    expect(fn () => $selector->execute(7, 'agency-a', [$valid, $foreign]))->toThrow(InvalidArgumentException::class);
    expect(fn () => $selector->execute(7, 'agency-a', [$foreign, $valid]))->toThrow(InvalidArgumentException::class);
})->with(['agency-a', 'agency-b']);

test('malformed candidate entries reject before or after valid evidence', function (mixed $entry) {
    $valid = new MemberCandidate(7, 'agency-a', 'membership-a', true);
    $selector = new SelectMemberContext;

    expect(fn () => $selector->execute(7, 'agency-a', [$valid, $entry]))->toThrow(InvalidArgumentException::class);
    expect(fn () => $selector->execute(7, 'agency-a', [$entry, $valid]))->toThrow(InvalidArgumentException::class);
})->with([
    'null' => [null],
    'scalar' => [7],
    'string' => ['membership-a'],
    'untyped array' => [['principalReference' => 7, 'agencyReference' => 'agency-a']],
    'untyped object' => [new stdClass],
]);

test('candidate evidence must be a list rather than an alternate container', function (mixed $candidates) {
    expect(fn () => (new SelectMemberContext)->execute(7, 'agency-a', $candidates))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'null' => [null],
    'string' => ['membership-a'],
    'object' => [new stdClass],
    'associative array' => [['selected' => new MemberCandidate(7, 'agency-a', 'membership-a', true)]],
]);

test('DTO properties cannot be changed or extended with authority flags', function (string $kind, string $property, mixed $value) {
    $dto = $kind === 'context'
        ? new MemberContext(7, 'agency-a', 'membership-a')
        : new MemberCandidate(7, 'agency-a', 'membership-a', true);

    expect(function () use ($dto, $property, $value): void {
        $dto->{$property} = $value;
    })->toThrow(Error::class);
})->with([
    'context principal' => ['context', 'principalReference', 8],
    'context agency' => ['context', 'agencyReference', 'agency-b'],
    'context membership' => ['context', 'membershipReference', 'membership-b'],
    'context authority flag' => ['context', 'authorized', true],
    'candidate principal' => ['candidate', 'principalReference', 8],
    'candidate agency' => ['candidate', 'agencyReference', 'agency-b'],
    'candidate membership' => ['candidate', 'membershipReference', 'membership-b'],
    'candidate active' => ['candidate', 'active', false],
]);

test('exceptions never expose supplied reference values', function () {
    try {
        (new SelectMemberContext)->execute(7, 'synthetic-private-target', []);
        test()->fail('Invalid selection unexpectedly succeeded.');
    } catch (InvalidArgumentException $exception) {
        expect($exception->getMessage())->toBe('Invalid or ambiguous member selection.');
    }
});
