<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\Keuangan;
use App\Models\Pembelian;
use App\Models\ReturBarang;
use App\Models\Toko;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserDataIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_records_are_private_to_the_owner_and_visible_to_admin(): void
    {
        $userA = User::factory()->create(['role' => 'user']);
        $userB = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin);
        $masterBarang = Barang::create([
            'kode_barang' => 'BARANG-SHARED',
            'nama_barang' => 'Barang Bersama',
            'harga_jual' => 100,
        ]);
        Device::create(['kode_device' => 'MODEL-SHARED', 'nama_device' => 'Model Bersama']);
        Toko::create(['kode_toko' => 'TOKO-SHARED', 'nama_toko' => 'Toko Bersama']);

        $this->actingAs($userA);
        $purchaseA = $this->createPurchase('OWNER-A');
        $invoiceA = $this->createInvoice('INV/OWNER-A');
        ReturBarang::create([
            'invoice_id' => $invoiceA->id,
            'item_index' => 0,
            'nama_barang' => 'Barang A',
            'kuantitas' => 1,
            'harga_satuan' => 100,
            'nilai_retur' => 100,
            'nilai_modal' => 50,
            'alasan' => 'Cacat atau rusak',
            'kondisi' => 'Rusak',
            'tanggal_retur' => '2026-12-01',
        ]);

        $this->actingAs($userB);
        $purchaseB = $this->createPurchase('OWNER-B');
        $invoiceB = $this->createInvoice('INV/OWNER-B');
        ReturBarang::create([
            'invoice_id' => $invoiceB->id,
            'item_index' => 0,
            'nama_barang' => 'Barang B',
            'kuantitas' => 1,
            'harga_satuan' => 200,
            'nilai_retur' => 200,
            'nilai_modal' => 100,
            'alasan' => 'Cacat atau rusak',
            'kondisi' => 'Rusak',
            'tanggal_retur' => '2026-12-01',
        ]);

        Keuangan::create(['tanggal_input' => '2026-12-01', 'total_bersih_aset' => 10]);
        $this->actingAs($userA);
        Keuangan::create(['tanggal_input' => '2026-12-01', 'total_bersih_aset' => 20]);

        $this->assertSame([$purchaseA->id], Pembelian::pluck('id')->all());
        $this->assertSame([$masterBarang->id], Barang::pluck('id')->all());
        $this->assertSame(['Model Bersama'], Device::pluck('nama_device')->all());
        $this->assertSame(['Toko Bersama'], Toko::pluck('nama_toko')->all());
        $this->assertSame([$invoiceA->id], Invoice::pluck('id')->all());
        $this->assertCount(1, ReturBarang::all());
        $this->assertSame(20.0, (float) Keuangan::firstOrFail()->total_bersih_aset);

        $this->actingAs($userB);
        $this->assertSame([$masterBarang->id], Barang::pluck('id')->all());
        $this->assertSame(['Model Bersama'], Device::pluck('nama_device')->all());
        $this->assertSame(['Toko Bersama'], Toko::pluck('nama_toko')->all());

        $this->actingAs($admin);
        $this->assertCount(2, Pembelian::all());
        $this->assertCount(1, Barang::all());
        $this->assertCount(1, Device::all());
        $this->assertCount(1, Toko::all());
        $this->assertCount(2, Invoice::all());
        $this->assertCount(2, ReturBarang::all());
        $this->assertCount(2, Keuangan::all());
        $this->assertNotNull(Pembelian::find($purchaseB->id));
        $this->assertNotNull(Barang::find($masterBarang->id));
        $this->assertNotNull(Invoice::find($invoiceB->id));
    }

    public function test_legacy_unowned_records_are_only_visible_to_admin(): void
    {
        $legacyBarang = Barang::create([
            'kode_barang' => 'BARANG-LEGACY',
            'nama_barang' => 'Barang Lama',
            'harga_jual' => 300,
        ]);
        $user = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)->assertNull(Barang::find($legacyBarang->id));
        $this->actingAs($admin);
        $this->assertNotNull(Barang::find($legacyBarang->id));
        $legacyInvoice = Invoice::create([
            'user_id' => null,
            'referensi' => 'INV/LEGACY',
            'tanggal' => '2026-12-01',
            'jatuh_tempo' => '2026-12-08',
            'nama_pelanggan' => 'Pelanggan',
            'items' => [],
            'subtotal' => 0,
            'total' => 0,
            'terbilang' => 'Nol rupiah',
        ]);
        $this->assertNull($legacyInvoice->user_id);
        $this->actingAs($user)->assertNull(Invoice::find($legacyInvoice->id));
    }

    public function test_user_cannot_update_another_users_purchase(): void
    {
        $userA = User::factory()->create([
            'role' => 'user',
            'permissions' => ['pembelian'],
        ]);
        $userB = User::factory()->create(['role' => 'user']);

        $this->actingAs($userB);
        $purchase = $this->createPurchase('OWNER-ROUTE');

        $this->actingAs($userA)
            ->patch(route('pembelian.updateStatus', $purchase->id), ['status' => 'Jual'])
            ->assertNotFound();

        $this->assertSame(
            'On Hand',
            Pembelian::withoutGlobalScope('current_user')->findOrFail($purchase->id)->status
        );
    }

    public function test_invoice_cannot_mix_purchase_owners_and_keeps_the_owner(): void
    {
        $userA = User::factory()->create([
            'role' => 'user',
            'permissions' => ['penjualan'],
        ]);
        $userB = User::factory()->create(['role' => 'user']);

        $this->actingAs($userA);
        $purchaseA = $this->createPurchase('OWNER-INVOICE-A');
        $this->actingAs($userB);
        $purchaseB = $this->createPurchase('OWNER-INVOICE-B');

        $invoiceData = [
            'tanggal' => '2026-12-01',
            'jatuh_tempo' => '2026-12-08',
            'nama_pelanggan' => 'Pelanggan',
            'items' => [[
                'pembelian_ids' => [$purchaseA->id, $purchaseB->id],
                'jumlah' => 200,
            ]],
        ];

        $this->actingAs($userA)
            ->post(route('invoice.store'), $invoiceData + ['referensi' => 'INV/OWNER-MIXED'])
            ->assertSessionHas('error');
        $this->assertDatabaseMissing('invoices', ['referensi' => 'INV/OWNER-MIXED']);

        $invoiceData['items'][0]['pembelian_ids'] = [$purchaseA->id];
        $this->post(route('invoice.store'), $invoiceData + ['referensi' => 'INV/OWNER-VALID'])
            ->assertRedirect();

        $invoice = Invoice::where('referensi', 'INV/OWNER-VALID')->firstOrFail();
        $this->assertSame($userA->id, $invoice->user_id);
        $this->assertSame('Selesai', Pembelian::findOrFail($purchaseA->id)->status);
        $this->assertSame(
            'On Hand',
            Pembelian::withoutGlobalScope('current_user')->findOrFail($purchaseB->id)->status
        );
    }

    private function createPurchase(string $code): Pembelian
    {
        return Pembelian::create([
            'kode_otomatis' => $code,
            'nama_barang' => 'Barang ' . $code,
            'nama_toko' => 'Toko Uji',
            'via' => 'Offline',
            'tanggal_beli' => '2026-12-01',
            'total_modal' => 100,
            'status' => 'On Hand',
        ]);
    }

    private function createInvoice(string $reference): Invoice
    {
        return Invoice::create([
            'referensi' => $reference,
            'tanggal' => '2026-12-01',
            'jatuh_tempo' => '2026-12-08',
            'nama_pelanggan' => 'Pelanggan',
            'items' => [[
                'nama_barang' => 'Barang',
                'kuantitas' => 1,
                'harga' => 100,
            ]],
            'subtotal' => 100,
            'total' => 100,
            'terbilang' => 'Seratus rupiah',
        ]);
    }
}
