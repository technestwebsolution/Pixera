<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use UnexpectedValueException;

/** Canonical new writes, with unambiguous lookup of unchanged legacy identities. */
final class IdentityEmails
{
    public static function canonical(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** @return list<string> */
    public static function validationRules(): array
    {
        return ['string', 'max:254', 'email:rfc,strict', 'regex:/\A[^@\s]+@(?:[^@\s.]+\.)+[^@\s.]{2,}\z/'];
    }

    /** @return Builder<User> */
    public static function matching(string $email): Builder
    {
        return User::query()->whereRaw('LOWER(email) = ?', [self::canonical($email)]);
    }

    public static function find(string $email, bool $lock = false): ?User
    {
        $matches = self::matching($email)->when($lock, fn ($query) => $query->lockForUpdate())->limit(2)->get();
        if ($matches->count() > 1) {
            throw new UnexpectedValueException('Ambiguous global identity lookup.');
        }

        $identity = $matches->first();
        if ($identity !== null && $identity->id < 1) {
            throw new UnexpectedValueException('Invalid global identity reference.');
        }

        return $identity;
    }

    public static function principal(string $email): ?int
    {
        try {
            return self::find($email)?->id;
        } catch (UnexpectedValueException) {
            return null;
        }
    }
}
