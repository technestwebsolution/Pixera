<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    DB::connection()->beforeExecuting(static function (): void {
        throw new LogicException('P1-02 tests must not execute database queries.');
    });
});

function p102SyntheticIdentity(): User
{
    return User::factory()->make([
        'id' => 7,
        'name' => 'Synthetic Member',
        'email' => 'member@example.test',
        'password' => 'synthetic-password-input',
        'remember_token' => 'synthetic-remember-value',
        'email_verified_at' => Carbon::parse('2026-11-28 10:00:00', 'UTC'),
        'created_at' => Carbon::parse('2026-11-28 09:00:00', 'UTC'),
        'updated_at' => Carbon::parse('2026-11-28 11:00:00', 'UTC'),
    ]);
}

test('identity serialization exposes only existing public identity fields', function (string $path) {
    $user = p102SyntheticIdentity();
    $user->setRawAttributes(array_merge($user->getAttributes(), [
        'api_token' => 'synthetic-api-value',
        'recovery_secret' => 'synthetic-recovery-value',
        'two_factor_secret' => 'synthetic-factor-value',
        'private_metadata' => 'synthetic-private-value',
        'current_agency_id' => 'synthetic-agency',
        'roles' => 'synthetic-role',
        'permissions' => 'synthetic-permission',
        'is_admin' => true,
    ]));
    $user->setRelation('memberships', collect([['agency_id' => 'other-agency', 'secret' => 'synthetic-relation-value']]));

    $serialized = match ($path) {
        'attributesToArray' => $user->attributesToArray(),
        'toArray' => $user->toArray(),
        'jsonSerialize' => $user->jsonSerialize(),
        'toJson' => json_decode($user->toJson(), true, flags: JSON_THROW_ON_ERROR),
        'toPrettyJson' => json_decode($user->toPrettyJson(), true, flags: JSON_THROW_ON_ERROR),
        'json_encode' => json_decode(json_encode($user, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR),
        'collection' => $user->newCollection([$user])->toArray()[0],
    };

    ksort($serialized);

    expect($serialized)->toBe([
        'created_at' => '2026-11-28T09:00:00.000000Z',
        'email' => 'member@example.test',
        'email_verified_at' => '2026-11-28T10:00:00.000000Z',
        'id' => 7,
        'name' => 'Synthetic Member',
        'updated_at' => '2026-11-28T11:00:00.000000Z',
    ]);
})->with(['attributesToArray', 'toArray', 'jsonSerialize', 'toJson', 'toPrettyJson', 'json_encode', 'collection']);

test('Laravel identity and credential access remain compatible without authority effects', function () {
    $user = p102SyntheticIdentity();
    $attributesBefore = $user->getAttributes();

    $identity = $user->toArray();

    expect($user)->toBeInstanceOf(Authenticatable::class);
    expect($user->getAuthIdentifierName())->toBe('id');
    expect($user->getAuthIdentifier())->toBe(7);
    expect(Hash::check('synthetic-password-input', $user->getAuthPassword()))->toBeTrue();
    expect($user->getRememberToken())->toBe('synthetic-remember-value');
    expect($user->email_verified_at)->toBeInstanceOf(Carbon::class);
    expect($user->getAttributes())->toBe($attributesBefore);
    expect($user->getRelations())->toBe([]);
    expect($user->exists)->toBeFalse();
    expect($identity)->not->toHaveKeys(['agency_id', 'current_agency_id', 'memberships', 'roles', 'permissions', 'authorized', 'is_admin']);
});

test('unverified factory identities remain unverified after serialization', function () {
    $user = User::factory()->unverified()->make([
        'name' => 'Synthetic Unverified Member',
        'email' => 'unverified@example.test',
        'password' => 'synthetic-password-input',
    ]);

    $serialized = $user->toArray();

    expect($serialized['email_verified_at'])->toBeNull();
    expect($user->email_verified_at)->toBeNull();
    expect($user->exists)->toBeFalse();
    expect(Hash::check('synthetic-password-input', $user->getAuthPassword()))->toBeTrue();
});

test('mass assignment cannot add tenant or privilege attributes', function () {
    $user = new User([
        'name' => 'Synthetic Member',
        'email' => 'member@example.test',
        'password' => 'synthetic-password-input',
        'agency_id' => 'other-agency',
        'current_agency_id' => 'other-agency',
        'is_admin' => true,
        'roles' => ['platform-admin'],
        'permissions' => ['all'],
    ]);

    expect(array_keys($user->getAttributes()))->toBe(['name', 'email', 'password']);
    expect(Hash::check('synthetic-password-input', $user->getAuthPassword()))->toBeTrue();
    expect($user->toArray())->toBe(['name' => 'Synthetic Member', 'email' => 'member@example.test']);
});

test('additional explicit identity redaction remains compatible', function () {
    $user = p102SyntheticIdentity();
    $user->makeHidden(['email']);

    $serialized = $user->toArray();

    expect($serialized)->not->toHaveKeys(['email', 'password', 'remember_token']);
    expect($serialized['id'])->toBe(7);
    expect($user->email)->toBe('member@example.test');
});

test('an empty global identity gains no fields or memberships through serialization', function () {
    $user = new User;

    expect($user->toArray())->toBe([]);
    expect($user->getAttributes())->toBe([]);
    expect($user->getRelations())->toBe([]);
    expect($user->exists)->toBeFalse();
});
