<?php

namespace Tests\Feature;

use App\Models\Pembelian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PembelianAveragePriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_shows_average_purchase_price_for_each_product_color_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $purchases = [
            ['nama_barang' => 'iPhone 15 Pro - Natural Titanium', 'total_modal' => 10000000, 'status' => 'Belum Ready'],
            ['nama_barang' => 'iPhone 15 Pro - Natural Titanium', 'total_modal' => 12000000, 'status' => 'Sudah Ready'],
            ['nama_barang' => 'iPhone 15 Pro - Blue Titanium', 'total_modal' => 14000000, 'status' => 'Sudah Ready'],
            ['nama_barang' => 'iPhone 15 Pro - Blue Titanium', 'total_modal' => 16000000, 'status' => 'Selesai'],
            ['nama_barang' => 'iPhone 15 Pro - Black Titanium', 'total_modal' => 8000000, 'status' => 'Retur'],
        ];

        foreach ($purchases as $index => $purchase) {
            Pembelian::create(array_merge($purchase, [
                'kode_otomatis' => 'TRX-AVERAGE-' . $index,
                'nama_toko' => 'Toko Uji',
                'via' => 'Tokopedia',
                'tanggal_beli' => '2026-12-05',
            ]));
        }

        $this->actingAs($admin)
            ->get(route('pembelian.index'))
            ->assertOk()
            ->assertSee('Average')
            ->assertSee('Belum Ready')
            ->assertSee('Sudah Ready')
            ->assertSee('Sudah Diambil')
            ->assertSee('Bermasalah')
            ->assertSee('iPhone 15 Pro - Natural Titanium')
            ->assertSee('Rp 11.000.000')
            ->assertViewHas('rataRataModalPerStatus', function ($averages): bool {
                $allProducts = $averages['Semua'];
                $naturalTitanium = $allProducts->firstWhere('nama_barang', 'iPhone 15 Pro - Natural Titanium');
                $blueTitanium = $allProducts->firstWhere('nama_barang', 'iPhone 15 Pro - Blue Titanium');
                $blackTitanium = $allProducts->firstWhere('nama_barang', 'iPhone 15 Pro - Black Titanium');
                $belumReadyProducts = $averages['Belum Ready'];

                return $allProducts->count() === 3
                    && (int) $naturalTitanium->jumlah_unit === 2
                    && (float) $naturalTitanium->rata_rata_modal === 11000000.0
                    && (int) $blueTitanium->jumlah_unit === 1
                    && (float) $blueTitanium->rata_rata_modal === 14000000.0
                    && (int) $blackTitanium->jumlah_unit === 1
                    && (int) $belumReadyProducts->firstWhere('nama_barang', 'iPhone 15 Pro - Natural Titanium')->jumlah_unit === 1
                    && $averages['Sudah Diambil']->isEmpty()
                    && $averages['Bermasalah']->isEmpty();
            });
    }
}
