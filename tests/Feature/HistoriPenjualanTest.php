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

    public function test_history_attachment_route_serves_private_files_only_to_their_owner(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'permissions' => ['histori_penjualan'],
        ]);
        Storage::fake('local');
        Storage::disk('local')->put('lampiran_pembelian/gambar.png', 'image-content');

        $this->actingAs($user);
        Invoice::create([
            'referensi' => 'INV/ATTACHMENT',
            'tanggal' => '2026-12-01',
            'jatuh_tempo' => '2026-12-08',
            'nama_pelanggan' => 'Pelanggan Uji',
            'items' => [[
                'file_lampiran' => ['lampiran_pembelian/gambar.png'],
            ]],
            'subtotal' => 0,
            'total' => 0,
            'terbilang' => 'Nol rupiah',
        ]);

        $this->actingAs($user)
            ->get(route('penjualan.lampiran', ['filename' => 'gambar.png']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $otherUser = User::factory()->create([
            'role' => 'user',
            'permissions' => ['histori_penjualan'],
        ]);
        $this->actingAs($otherUser)
            ->get(route('penjualan.lampiran', ['filename' => 'gambar.png']))
            ->assertNotFound();
    }

    public function test_admin_can_unlock_invoice_and_edit_its_items_and_payment_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $invoice = Invoice::create([
            'referensi' => 'INV/UNLOCK',
            'tanggal' => '2026-12-01',
            'jatuh_tempo' => '2026-12-08',
            'nama_pelanggan' => 'Pelanggan Uji',
            'items' => [[
                'nama_barang' => 'Barang Lama',
                'nama_toko' => 'Toko Lama',
                'via' => 'Offline',
                'total_modal' => 100,
            ]],
            'subtotal' => 150,
            'total' => 150,
            'terbilang' => 'Seratus lima puluh rupiah',
            'status_payment' => 'sudah',
            'is_locked' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('penjualan.histori'))
            ->assertOk()
            ->assertSee(route('invoice.unlock', $invoice->id));

        $this->actingAs($admin)
            ->patch(route('invoice.unlock', $invoice->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertFalse($invoice->fresh()->is_locked);

        $this->actingAs($admin)
            ->put(route('penjualan.update-histori-item', $invoice->id), [
                'item_index' => 0,
                'nama_barang' => 'Barang Baru',
                'nama_device' => null,
                'nama_toko' => 'Toko Baru',
                'via' => 'Online',
                'detail_imei' => 'IMEI-1',
                'total_modal' => 120,
            ])
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->patch(route('penjualan.updatePaymentStatus', $invoice->id), [
                'status_payment' => 'belum',
            ])
            ->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame('Barang Baru', $invoice->items[0]['nama_barang']);
        $this->assertSame('belum', $invoice->status_payment);
    }

    public function test_non_admin_cannot_unlock_invoice_even_with_history_permission(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'permissions' => ['histori_penjualan'],
        ]);
        $invoice = Invoice::create([
            'referensi' => 'INV/ADMIN-ONLY',
            'tanggal' => '2026-12-01',
            'jatuh_tempo' => '2026-12-08',
            'nama_pelanggan' => 'Pelanggan Uji',
            'items' => [],
            'subtotal' => 100,
            'total' => 100,
            'terbilang' => 'Seratus rupiah',
            'status_payment' => 'sudah',
            'is_locked' => true,
        ]);

        $this->actingAs($user)
            ->get(route('penjualan.histori'))
            ->assertOk()
            ->assertDontSee(route('invoice.unlock', $invoice->id));

        $this->actingAs($user)
            ->patch(route('invoice.unlock', $invoice->id))
            ->assertForbidden();

        $this->assertTrue($invoice->fresh()->is_locked);
    }
}
