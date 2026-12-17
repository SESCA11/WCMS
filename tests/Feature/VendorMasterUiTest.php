<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VendorMasterUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_logo_url_uses_the_active_site_origin_and_existing_storage_path(): void
    {
        Storage::fake('public');
        $path = 'vendors/current-host.png';
        Storage::disk('public')->put($path, 'image-bytes');
        $vendor = Vendor::create(['name' => 'Current Host Vendor', 'code' => 'HOST', 'logo_path' => $path, 'active' => true]);

        $this->assertSame('/storage/vendors/current-host.png', $vendor->logoUrl());
    }


    public function test_vendor_master_uses_bootstrap_modals_and_edit_preserves_existing_logo(): void
    {
        Storage::fake('public');
        $logoPath = 'vendors/master-logo.png';
        Storage::disk('public')->put($logoPath, 'existing-logo');
        $vendor = Vendor::create([
            'name' => 'IDX Express',
            'code' => 'IDX',
            'logo_path' => $logoPath,
            'active' => true,
        ]);
        $vm = User::factory()->create(['role' => 'vm']);

        $page = $this->actingAs($vm)->get(route('vendors.index'))
            ->assertOk()
            ->assertSee('Tambah 3PL')
            ->assertSee('id="vendorCreateModal"', false)
            ->assertSee('id="vendorEditModal"', false)
            ->assertSee('data-bs-toggle="modal"', false)
            ->assertSee('data-update-url="'.route('vendors.update', $vendor).'"', false)
            ->assertSee('data-vendor-name="IDX Express"', false)
            ->assertSee('data-vendor-code="IDX"', false)
            ->assertSee('data-vendor-logo="'.e($vendor->logoUrl()).'"', false)
            ->assertSee('vendorEditLogoPreview', false)
            ->assertSee('data-bs-dismiss="modal"', false);

        $this->patch(route('vendors.update', $vendor), [
            'name' => 'IDX Express Baru',
            'code' => 'IDX-NEW',
        ])->assertRedirect(route('vendors.index'));

        $this->assertDatabaseCount('vendors', 1);
        $this->assertDatabaseHas('vendors', [
            'id' => $vendor->id,
            'name' => 'IDX Express Baru',
            'code' => 'IDX-NEW',
            'logo_path' => $logoPath,
        ]);
        Storage::disk('public')->assertExists($logoPath);

        $replacementLogo = UploadedFile::fake()->createWithContent(
            'new-logo.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/7M8AAAAASUVORK5CYII=')
        );
        $this->patch(route('vendors.update', $vendor), [
            'name' => 'IDX Express Baru',
            'code' => 'IDX-NEW',
            'logo' => $replacementLogo,
        ])->assertRedirect(route('vendors.index'));
        $newLogoPath = $vendor->fresh()->logo_path;
        $this->assertNotSame($logoPath, $newLogoPath);
        Storage::disk('public')->assertExists($newLogoPath);

        $this->post(route('vendors.store'), [
            'name' => 'Vendor Baru',
            'code' => 'BARU',
        ])->assertRedirect(route('vendors.index'));
        $this->assertDatabaseHas('vendors', ['name' => 'Vendor Baru', 'code' => 'BARU']);
        $this->assertDatabaseCount('vendors', 2);
    }

    public function test_vendor_master_search_and_pagination_apply_to_the_same_database_list(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        foreach (range(1, 12) as $number) {
            Vendor::create([
                'name' => sprintf('Vendor %02d', $number),
                'code' => sprintf('V%02d', $number),
                'active' => true,
            ]);
        }

        $this->actingAs($vm)->get(route('vendors.index', ['per_page' => 10]))
            ->assertOk()
            ->assertSee('Menampilkan 1–10 dari 12 vendor')
            ->assertSee('Vendor 01')
            ->assertDontSee('Vendor 12');

        $this->get(route('vendors.index', ['search' => 'Vendor 12', 'per_page' => 25]))
            ->assertOk()
            ->assertSee('name="search" value="Vendor 12"', false)
            ->assertSee('Vendor 12')
            ->assertDontSee('Vendor 11')
            ->assertSee('Menampilkan 1–1 dari 1 vendor');
    }
}
