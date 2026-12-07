<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;

test('provider photo id is deterministic, opaque, URL-safe, and scoped by collection, generation, gallery, and version', function () {
    $file = tempnam(sys_get_temp_dir(), 'px_pid_');
    file_put_contents($file, 'synthetic-image');

    try {
        $size = filesize($file);
        $col1 = new ProviderCollectionKey('ag-1', 'gal-1', 1);
        $col2Gen = new ProviderCollectionKey('ag-1', 'gal-1', 2);
        $colOtherGal = new ProviderCollectionKey('ag-1', 'gal-2', 1);

        $base = new ProviderPhotoInput('ag-1', 'gal-1', 'asset-1', 1, $col1->externalCollectionId, 1, $file, 'image/jpeg', $size);
        $retry = new ProviderPhotoInput('ag-1', 'gal-1', 'asset-1', 1, $col1->externalCollectionId, 1, $file, 'image/jpeg', $size);
        $diffVersion = new ProviderPhotoInput('ag-1', 'gal-1', 'asset-1', 2, $col1->externalCollectionId, 1, $file, 'image/jpeg', $size);
        $diffGen = new ProviderPhotoInput('ag-1', 'gal-1', 'asset-1', 1, $col2Gen->externalCollectionId, 2, $file, 'image/jpeg', $size);
        $replacementCol = new ProviderPhotoInput('ag-1', 'gal-1', 'asset-1', 1, 'px_replacement_col_99', 1, $file, 'image/jpeg', $size);
        $diffGallery = new ProviderPhotoInput('ag-1', 'gal-2', 'asset-1', 1, $colOtherGal->externalCollectionId, 1, $file, 'image/jpeg', $size);

        expect($base->providerPhotoId)->toBe($retry->providerPhotoId);
        expect($base->providerPhotoId)->toMatch('/\A[A-Za-z0-9_]+\z/');
        expect(strlen($base->providerPhotoId))->toBeLessThanOrEqual(64);
        expect($base->providerPhotoId)->not->toContain('ag-1')->not->toContain('gal-1')->not->toContain('asset-1');

        expect($diffVersion->providerPhotoId)->not->toBe($base->providerPhotoId);
        expect($diffGen->providerPhotoId)->not->toBe($base->providerPhotoId);
        expect($replacementCol->providerPhotoId)->not->toBe($base->providerPhotoId);
        expect($diffGallery->providerPhotoId)->not->toBe($base->providerPhotoId);
    } finally {
        @unlink($file);
    }
});
