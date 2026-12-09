<?php

namespace Tests\Feature;

use App\Models\Pembelian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PembelianStatusFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_can_filter_by_multiple_statuses(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (['Belum Ready', 'Sudah Ready', 'Sudah Diambil', 'Bermasalah'] as $index => $status) {
            Pembelian::create([
                'kode_otomatis' => 'TRX-' . $index,
                'nama_barang' => 'Barang ' . $status,
                'nama_toko' => 'Toko Uji',
                'via' => 'Tokopedia',
                'tanggal_beli' => '2026-12-05',
                'total_modal' => 1000000,
                'status' => $status,
            ]);
        }

        $response = $this->actingAs($admin)->get(route('pembelian.index', [
            'status' => ['Belum Ready', 'Sudah Ready', 'Sudah Diambil'],
        ]));

        $response->assertOk()
            ->assertViewHas('pembelians', function ($pembelians): bool {
                return $pembelians->pluck('status')->sort()->values()->all()
                    === ['Belum Ready', 'Sudah Diambil', 'Sudah Ready'];
            })
            ->assertViewHas('selectedStatuses', ['Belum Ready', 'Sudah Ready', 'Sudah Diambil']);
    }
}
