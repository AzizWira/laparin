<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Support\AzureBlobStorage;
use App\Support\CatalogPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\CreatesLaparinData;
use Tests\TestCase;

class AzureBlobStorageTest extends TestCase
{
    use CreatesLaparinData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.catalog_disk' => 'azure',
            'filesystems.disks.azure.account' => 'stkel04laparin',
            'filesystems.disks.azure.container' => 'menu-images',
            'filesystems.disks.azure.sas_token' => 'test-token',
        ]);

        Http::preventStrayRequests();
    }

    public function test_photo_can_be_uploaded_to_azure(): void
    {
        Http::fake([
            'https://stkel04laparin.blob.core.windows.net/*'
                => Http::response('', 201),
        ]);

        $photo = UploadedFile::fake()->image('menu.jpg');

        $path = AzureBlobStorage::upload($photo);

        $this->assertStringStartsWith('azure/catalog/', $path);

        Http::assertSent(fn (Request $request) =>
            $request->method() === 'PUT'
            && $request->hasHeader('x-ms-blob-type', 'BlockBlob')
            && str_contains($request->url(), '/menu-images/catalog/')
        );
    }

    public function test_azure_photo_url_does_not_expose_sas_token(): void
    {
        $url = CatalogPhoto::url('azure/catalog/menu.jpg');

        $this->assertSame(
            'https://stkel04laparin.blob.core.windows.net/menu-images/catalog/menu.jpg',
            $url
        );

        $this->assertStringNotContainsString('test-token', $url);
    }

    public function test_photo_upload_failure_is_handled(): void
    {
        Http::fake([
            'https://stkel04laparin.blob.core.windows.net/*'
                => Http::response('', 403),
        ]);

        $this->expectException(RuntimeException::class);

        AzureBlobStorage::upload(
            UploadedFile::fake()->image('menu.jpg')
        );
    }

    public function test_azure_photo_can_be_deleted(): void
    {
        Http::fake([
            'https://stkel04laparin.blob.core.windows.net/*'
                => Http::response('', 202),
        ]);

        $this->assertTrue(
            AzureBlobStorage::delete('azure/catalog/menu.jpg')
        );

        Http::assertSent(fn (Request $request) =>
            $request->method() === 'DELETE'
        );
    }

    public function test_local_storage_remains_supported(): void
    {
        config(['filesystems.catalog_disk' => 'public']);

        Storage::fake('public');
        Http::fake();

        CatalogPhoto::save(
            UploadedFile::fake()->image('menu.jpg'),
            null,
            function ($path): void {
                $this->assertStringStartsWith('catalog/', $path);
                Storage::disk('public')->assertExists($path);
            }
        );

        Http::assertNothingSent();
    }

    public function test_tenant_can_create_menu_with_azure_photo(): void
    {
        Http::fake([
            'https://stkel04laparin.blob.core.windows.net/*'
                => Http::response('', 201),
        ]);

        $tenant = $this->tenant();

        $this->actingAs($this->tenantAccount($tenant));

        $this->post(route('tenant.menu.store'), [
            'name' => 'Ikan Bakar Azure',
            'price' => '25.000',
            'initial_stock' => 10,
            'photo' => UploadedFile::fake()->image('ikan.jpg'),
        ])->assertRedirect(route('dashboard.tenant'));

        $item = MenuItem::query()->sole();

        $this->assertSame($tenant->id, $item->tenant_id);
        $this->assertStringStartsWith('azure/catalog/', $item->photo_path);

        $this->assertStringStartsWith(
            'https://stkel04laparin.blob.core.windows.net/menu-images/catalog/',
            CatalogPhoto::url($item->photo_path)
        );

        Http::assertSent(fn (Request $request) =>
            $request->method() === 'PUT'
        );
    }

    public function test_uploaded_photo_is_deleted_when_persistence_fails(): void
    {
        Http::fake([
            'https://stkel04laparin.blob.core.windows.net/*'
                => Http::sequence()
                    ->push('', 201)
                    ->push('', 202),
        ]);

        try {
            CatalogPhoto::save(
                UploadedFile::fake()->image('menu.jpg'),
                null,
                function ($path): void {
                    throw new RuntimeException('Database failure');
                }
            );

            $this->fail('Expected persistence failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Database failure',
                $exception->getMessage()
            );
        }

        Http::assertSentCount(2);

        Http::assertSent(fn (Request $request) =>
            $request->method() === 'DELETE'
        );
    }
}
