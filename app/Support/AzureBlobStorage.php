<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class AzureBlobStorage
{
    public static function upload(UploadedFile $upload): string
    {
        $filename = Str::uuid().'.'.$upload->extension();
        $path = 'catalog/'.$filename;

        try {
            $response = Http::timeout(30)
                ->withHeaders([
                    'x-ms-blob-type' => 'BlockBlob',
                    'x-ms-version' => '2023-11-03',
                ])
                ->withBody(
                    $upload->get(),
                    $upload->getMimeType() ?: 'application/octet-stream'
                )
                ->put(self::signedUrl($path));
        } catch (Throwable) {
            throw new RuntimeException(
                'Koneksi upload Azure Blob Storage gagal.'
            );
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                'Upload Azure Blob Storage gagal. HTTP '.$response->status()
            );
        }

        return 'azure/'.$path;
    }

    public static function url(string $path): string
    {
        $account = config('filesystems.disks.azure.account');
        $container = config('filesystems.disks.azure.container');

        $path = preg_replace('#^azure/#', '', $path);
        $path = implode('/', array_map('rawurlencode', explode('/', $path)));

        return "https://{$account}.blob.core.windows.net/{$container}/{$path}";
    }

    private static function signedUrl(string $path): string
    {
        $token = ltrim(
            (string) config('filesystems.disks.azure.sas_token'),
            '?'
        );

        if (! config('filesystems.disks.azure.account') ||
            ! config('filesystems.disks.azure.container') ||
            $token === '') {
            throw new RuntimeException(
                'Konfigurasi Azure Blob Storage belum lengkap.'
            );
        }

        return self::url($path).'?'.$token;
    }

    public static function delete(string $path): bool
    {
        try {
            $response = Http::timeout(30)
                ->withHeaders([
                    'x-ms-version' => '2023-11-03',
                    'x-ms-delete-snapshots' => 'include',
                ])
                ->delete(self::signedUrl($path));

            return $response->successful()
                || $response->status() === 404;
        } catch (Throwable) {
            return false;
        }
    }
}
