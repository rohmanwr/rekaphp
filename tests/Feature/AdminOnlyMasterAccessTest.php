<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\Toko;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOnlyMasterAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_users_cannot_access_master_data_or_user_management(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'permissions' => null,
        ]);

        $this->actingAs($user)
            ->get(route('barang.index'))
            ->assertForbidden();
        $this->get(route('toko.index'))->assertForbidden();
        $this->get(route('user.index'))->assertForbidden();

        $this->post(route('barang.store'), [
            'nama_barang' => 'Barang Tanpa Izin',
            'harga_jual' => 100,
        ])->assertForbidden();
        $this->post(route('toko.store'), [
            'nama_toko' => 'Toko Tanpa Izin',
        ])->assertForbidden();
        $this->post(route('user.store'), [
            'name' => 'User Tanpa Izin',
            'username' => 'user_tanpa_izin',
            'email' => 'tanpa-izin@example.com',
            'password' => 'abc',
            'password_confirmation' => 'abc',
            'role' => 'admin',
        ])->assertForbidden();

        $this->assertDatabaseMissing('barangs', ['nama_barang' => 'Barang Tanpa Izin']);
        $this->assertDatabaseMissing('tokos', ['nama_toko' => 'Toko Tanpa Izin']);
        $this->assertDatabaseMissing('users', ['username' => 'user_tanpa_izin']);

        $this->get(route('dashboard'))
            ->assertDontSee(route('barang.index'))
            ->assertDontSee(route('toko.index'))
            ->assertDontSee(route('user.index'));
    }

    public function test_purchase_page_uses_the_admin_shared_master_catalog(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        Barang::create([
            'kode_barang' => 'ADMIN-BARANG-1',
            'nama_barang' => 'Barang Master Admin',
            'harga_jual' => 1200000,
        ]);
        Toko::create([
            'kode_toko' => 'ADMIN-TOKO-1',
            'nama_toko' => 'Toko Master Admin',
        ]);

        $user = User::factory()->create([
            'role' => 'user',
            'permissions' => null,
        ]);

        $this->actingAs($user);
        $this->assertSame(['Barang Master Admin'], Barang::pluck('nama_barang')->all());
        $this->assertSame(['Toko Master Admin'], Toko::pluck('nama_toko')->all());

        $this->get(route('pembelian.create'))
            ->assertOk()
            ->assertSee('Barang Master Admin')
            ->assertSee('Toko Master Admin');
    }

    public function test_regular_purchase_entry_does_not_add_a_store_to_the_master_catalog(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'permissions' => null,
        ]);

        $this->actingAs($user)
            ->post(route('pembelian.store'), [
                'items' => [[
                    'nama_barang' => 'Barang Transaksi',
                    'nama_toko' => 'Toko Input User',
                    'via' => 'Shopee',
                    'tanggal_beli' => '2026-12-09',
                    'total_modal' => '1500000',
                    'titipan' => 'Tidak',
                    'status' => 'Belum Ready',
                ]],
            ])
            ->assertRedirect(route('pembelian.index'));

        $this->assertDatabaseHas('pembelians', ['nama_toko' => 'Toko Input User']);
        $this->assertDatabaseMissing('tokos', ['nama_toko' => 'Toko Input User']);
    }
}
