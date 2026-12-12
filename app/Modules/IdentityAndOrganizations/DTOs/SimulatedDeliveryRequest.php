<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\DTOs;

use InvalidArgumentException;

final readonly class SimulatedDeliveryRequest
{
    public string $purpose;

    public string $agencyReference;

    public string $recipientLabel;

    public string $correlationReference;

    public function __construct(mixed $purpose, mixed $agencyReference, mixed $recipientLabel, mixed $correlationReference)
    {
        if (! is_string($purpose) || ! in_array($purpose, ['invitation', 'recovery'], true)) {
            throw new InvalidArgumentException('Unsupported simulated purpose.');
        }
        foreach ([$agencyReference, $recipientLabel, $correlationReference] as $reference) {
            if (! is_string($reference) || preg_match('/\A(?![\s\p{Z}]*\z)[^\p{Cc}]+\z/u', $reference) !== 1) {
                throw new InvalidArgumentException('Invalid simulation references.');
            }
        }
        $this->purpose = $purpose;
        $this->agencyReference = $agencyReference;
        $this->recipientLabel = $recipientLabel;
        $this->correlationReference = $correlationReference;
    }
}
