<?php

namespace Tests\Feature;

use App\Models\Pembelian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PembelianManualTokoTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_store_name_is_saved_to_purchase_and_store_master(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->post(route('pembelian.store'), [
            'items' => [[
                'nama_barang' => 'iPhone Uji',
                'nama_toko' => '  Toko Manual Uji  ',
                'via' => 'Shopee',
                'tanggal_beli' => '2026-12-09',
                'total_modal' => '1500000',
                'titipan' => 'Tidak',
                'status' => 'Belum Ready',
            ]],
        ]);

        $response->assertRedirect(route('pembelian.index'));
        $this->assertDatabaseHas('pembelians', ['nama_toko' => 'Toko Manual Uji']);
        $this->assertDatabaseHas('tokos', [
            'kode_toko' => 'TK-00001',
            'nama_toko' => 'Toko Manual Uji',
        ]);
    }

    public function test_editing_purchase_with_manual_store_name_saves_it_to_master(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pembelian = Pembelian::create([
            'kode_otomatis' => 'TRX-MANUAL-001',
            'nama_barang' => 'iPhone Uji',
            'nama_toko' => 'Toko Lama',
            'via' => 'Shopee',
            'tanggal_beli' => '2026-12-09',
            'total_modal' => 1500000,
            'status' => 'Belum Ready',
        ]);

        $this->actingAs($admin)->get(route('pembelian.index'))
            ->assertOk()
            ->assertSee('value="__manual__" data-manual="true" selected', false)
            ->assertSee('value="Toko Lama"', false);

        $response = $this->actingAs($admin)->put(route('pembelian.update', $pembelian->id), [
            'nama_barang' => 'iPhone Uji',
            'nama_toko' => 'Toko Edit Manual',
            'via' => 'Shopee',
            'tanggal_beli' => '2026-12-09',
            'total_modal' => '1500000',
            'titipan' => 'Tidak',
            'status' => 'Belum Ready',
        ]);

        $response->assertRedirect(route('pembelian.index'));
        $this->assertDatabaseHas('pembelians', [
            'id' => $pembelian->id,
            'nama_toko' => 'Toko Edit Manual',
        ]);
        $this->assertDatabaseHas('tokos', ['nama_toko' => 'Toko Edit Manual']);
    }
}
