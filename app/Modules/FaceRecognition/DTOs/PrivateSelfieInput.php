<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use InvalidArgumentException;
use JsonSerializable;
use SensitiveParameterValue;

final class PrivateSelfieInput implements JsonSerializable
{
    private SensitiveParameterValue $protectedPath;

    public function __construct(
        public readonly string $agencyId,
        public readonly string $galleryId,
        public readonly string $subjectId,
        #[\SensitiveParameter] string $localFilePath,
        public readonly string $mimeType,
        public readonly int $byteSize,
        int $maxSelfieBytes = 10485760,
        public readonly ?string $sourceContentChecksum = null,
    ) {
        foreach ([$agencyId, $galleryId, $subjectId, $localFilePath, $mimeType] as $field) {
            if (trim($field) === '') {
                throw new InvalidArgumentException('Selfie input fields cannot be empty.');
            }
        }
        if ($byteSize <= 0 || $byteSize > $maxSelfieBytes) {
            throw new InvalidArgumentException('Selfie byte size out of allowed bounds.');
        }

        $this->protectedPath = new SensitiveParameterValue($localFilePath);
    }

    public function localFilePath(): string
    {
        return (string) $this->protectedPath->getValue();
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'agencyId' => $this->agencyId,
            'galleryId' => $this->galleryId,
            'subjectId' => $this->subjectId,
            'mimeType' => $this->mimeType,
            'byteSize' => $this->byteSize,
            'protectedPath' => '[redacted]',
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'agencyId' => $this->agencyId,
            'galleryId' => $this->galleryId,
            'subjectId' => $this->subjectId,
            'mimeType' => $this->mimeType,
            'byteSize' => $this->byteSize,
        ];
    }
}
