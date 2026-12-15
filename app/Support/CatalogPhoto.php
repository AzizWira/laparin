<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class CatalogPhoto
{
    public static function url(string $path): string
    {
        if (str_starts_with($path, 'images/catalog/')) {
            return asset($path);
        }

        if (str_starts_with($path, 'azure/')) {
            return AzureBlobStorage::url($path);
        }

        return route('catalog.photo', [
            'filename' => basename($path),
        ]);
    }

    public static function save(
        ?UploadedFile $upload,
        ?string $previous,
        Closure $persist
    ): void {
        if ($upload === null) {
            $persist($previous);

            return;
        }

        if (config('filesystems.catalog_disk') === 'azure') {
            $path = AzureBlobStorage::upload($upload);
        } else {
            $path = Storage::disk('public')
                ->putFile('catalog', $upload);
        }

        if ($path === false) {
            throw new RuntimeException(
                'Foto katalog gagal disimpan.'
            );
        }

        try {
            $persist($path);
        } catch (Throwable $exception) {
            self::delete($path);

            throw $exception;
        }

        if ($previous !== null && $previous !== $path) {
            self::delete($previous);
        }
    }

    private static function delete(string $path): void
    {
        if (str_starts_with($path, 'azure/')) {
            AzureBlobStorage::delete($path);
        } elseif (str_starts_with($path, 'catalog/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
