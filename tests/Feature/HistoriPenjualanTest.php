<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HistoriPenjualanTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_shows_total_units_for_each_invoice(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        Invoice::create([
            'referensi' => 'INV/00001',
            'tanggal' => '2026-12-01',
            'jatuh_tempo' => '2026-12-08',
            'nama_pelanggan' => 'Pelanggan Uji',
            'items' => [],
            'pembelian_data' => [[
                'nama_barang' => 'Barang Uji',
                'detail_imei' => "IMEI-1\nIMEI-2",
                'total_modal' => 100,
                'harga_jual' => 150,
                'nama_toko' => 'Toko Uji',
                'file_lampiran' => ['lampiran_pembelian/gambar.png'],
            ], [
                'nama_barang' => 'Aksesori Uji',
                'detail_imei' => '-',
                'kuantitas' => 3,
                'total_modal' => 20,
                'harga_jual' => 30,
                'nama_toko' => 'Toko Uji',
            ]],
            'subtotal' => 300,
            'total' => 300,
            'terbilang' => 'Tiga ratus rupiah',
        ]);

        $this->actingAs($user)
            ->get(route('penjualan.histori'))
            ->assertOk()
            ->assertSee('Total Unit')
            ->assertSee('5 unit')
            ->assertSee('/penjualan/lampiran/gambar.png', false);
    }

    public function test_history_attachment_route_serves_files_from_public_storage(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'permissions' => ['histori_penjualan'],
        ]);
        Storage::disk('public')->put('lampiran_pembelian/gambar.png', 'image-content');

        $this->actingAs($user)
            ->get(route('penjualan.lampiran', ['filename' => 'gambar.png']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }
}
