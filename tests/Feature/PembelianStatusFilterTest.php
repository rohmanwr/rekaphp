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

        foreach (['Belum Ready', 'Sudah Ready', 'On Hand', 'Bermasalah'] as $index => $status) {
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
            'status' => ['Belum Ready', 'Sudah Ready', 'On Hand'],
        ]));

        $response->assertOk()
            ->assertSee('On Hand')
            ->assertDontSee('Sudah Diambil')
            ->assertViewHas('pembelians', function ($pembelians): bool {
                return $pembelians->pluck('status')->sort()->values()->all()
                    === ['Belum Ready', 'On Hand', 'Sudah Ready'];
            })
            ->assertViewHas('selectedStatuses', ['Belum Ready', 'Sudah Ready', 'On Hand']);
    }

    public function test_status_can_be_updated_to_on_hand(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pembelian = Pembelian::create([
            'kode_otomatis' => 'TRX-ON-HAND',
            'nama_barang' => 'Barang Uji',
            'nama_toko' => 'Toko Uji',
            'via' => 'Tokopedia',
            'tanggal_beli' => '2026-12-05',
            'total_modal' => 1000000,
            'status' => 'Belum Ready',
        ]);

        $this->actingAs($admin)
            ->patch(route('pembelian.updateStatus', $pembelian->id), ['status' => 'On Hand'])
            ->assertRedirect();

        $this->assertSame('On Hand', $pembelian->fresh()->status);
    }
}
