<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\DTOs;

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use InvalidArgumentException;
use JsonSerializable;
use LogicException;
use SensitiveParameter;
use SensitiveParameterValue;

/** Input only; never an authenticated identity or session. */
final readonly class SignInInput implements JsonSerializable
{
    private SensitiveParameterValue $email;

    private SensitiveParameterValue $password;

    public function __construct(
        #[SensitiveParameter] mixed $email = null,
        #[SensitiveParameter] mixed $password = null,
    ) {
        if (! is_string($email) || ! is_string($password) || $password === '') {
            throw new InvalidArgumentException('Invalid sign-in input.');
        }

        $validator = new Factory(new Translator(new ArrayLoader, 'en'));
        if ($validator->make(['email' => $email], ['email' => ['required', 'email:rfc']])->fails()) {
            throw new InvalidArgumentException('Invalid sign-in input.');
        }

        $this->email = new SensitiveParameterValue($email);
        $this->password = new SensitiveParameterValue($password);
    }

    public function email(): string
    {
        return $this->email->getValue();
    }

    /** Explicit access for the future native Laravel credential verifier only. */
    public function password(): string
    {
        return $this->password->getValue();
    }

    /** @return array{redacted: true} */
    public function jsonSerialize(): array
    {
        return ['redacted' => true];
    }

    /** @return array{redacted: true} */
    public function __debugInfo(): array
    {
        return ['redacted' => true];
    }

    /** @return array<never, never> */
    public function __serialize(): array
    {
        throw new LogicException('Sign-in input cannot be serialized.');
    }
}
