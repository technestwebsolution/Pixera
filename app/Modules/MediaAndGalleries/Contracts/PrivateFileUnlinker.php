<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Contracts;

/**
 * Provides safe, containment-verified physical deletion of temporary private files
 * so M07 owns biometric temp metadata without leaking paths into M06.
 */
interface PrivateFileUnlinker
{
    /**
     * @return array{0: bool, 1: ?string}
     */
    public function deleteContainedFile(string $disk, string $relativePath): array;
}
