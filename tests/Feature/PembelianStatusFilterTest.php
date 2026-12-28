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

    public function test_regular_user_create_form_only_offers_belum_ready_and_sudah_ready_statuses(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get(route('pembelian.create'))
            ->assertOk()
            ->assertSee('value="Belum Ready"', false)
            ->assertSee('value="Sudah Ready"', false)
            ->assertDontSee('value="On Hand"', false)
            ->assertDontSee('value="Bermasalah"', false);
    }

    public function test_admin_create_form_keeps_extended_status_choices(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('pembelian.create'))
            ->assertOk()
            ->assertSee('value="On Hand"', false)
            ->assertSee('value="Bermasalah"', false);
    }

    public function test_create_rejects_statuses_not_offered_by_the_form(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->from(route('pembelian.create'))
            ->post(route('pembelian.store'), [
                'nama_toko' => 'Toko Uji',
                'nama_barang' => 'Barang Uji',
                'status' => 'On Hand',
            ])
            ->assertSessionHasErrors('status');
    }

    public function test_edit_rejects_statuses_not_offered_by_its_status_selector(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $pembelian = Pembelian::create([
            'user_id' => $user->id,
            'kode_otomatis' => 'TRX-EDIT-STATUS',
            'nama_barang' => 'Barang Uji',
            'nama_toko' => 'Toko Uji',
            'via' => 'Tokopedia',
            'tanggal_beli' => '2026-12-05',
            'total_modal' => 1000000,
            'titipan' => 'Tidak',
            'status' => 'Belum Ready',
        ]);

        $this->actingAs($user)
            ->put(route('pembelian.update', $pembelian->id), [
                'nama_barang' => 'Barang Uji',
                'nama_toko' => 'Toko Uji',
                'via' => 'Tokopedia',
                'tanggal_beli' => '2026-12-05',
                'total_modal' => '1000000',
                'titipan' => 'Tidak',
                'status' => 'On Hand',
            ])
            ->assertSessionHasErrors('status');
    }

    public function test_admin_can_edit_purchase_to_on_hand(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pembelian = Pembelian::create([
            'kode_otomatis' => 'TRX-ADMIN-EDIT-STATUS',
            'nama_barang' => 'Barang Uji',
            'nama_toko' => 'Toko Uji',
            'via' => 'Tokopedia',
            'tanggal_beli' => '2026-12-05',
            'total_modal' => 1000000,
            'titipan' => 'Tidak',
            'status' => 'Belum Ready',
        ]);

        $this->actingAs($admin)
            ->put(route('pembelian.update', $pembelian->id), [
                'nama_barang' => 'Barang Uji',
                'nama_toko' => 'Toko Uji',
                'via' => 'Tokopedia',
                'tanggal_beli' => '2026-12-05',
                'total_modal' => '1000000',
                'titipan' => 'Tidak',
                'status' => 'On Hand',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('On Hand', $pembelian->fresh()->status);
    }

    public function test_index_shows_username_of_purchase_owner(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
            'username' => 'pemilik-pembelian',
        ]);

        Pembelian::create([
            'user_id' => $user->id,
            'kode_otomatis' => 'TRX-PEMILIK',
            'nama_barang' => 'Barang Uji',
            'nama_toko' => 'Toko Uji',
            'via' => 'Tokopedia',
            'tanggal_beli' => '2026-12-05',
            'total_modal' => 1000000,
            'status' => 'Belum Ready',
        ]);

        $this->actingAs($user)
            ->get(route('pembelian.index'))
            ->assertOk()
            ->assertSee('Username')
            ->assertSee('pemilik-pembelian');
    }

    public function test_admin_can_filter_purchases_by_username(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $selectedUser = User::factory()->create([
            'role' => 'user',
            'username' => 'filter-terpilih',
        ]);
        $otherUser = User::factory()->create([
            'role' => 'user',
            'username' => 'filter-lain',
        ]);

        foreach ([$selectedUser, $otherUser] as $index => $owner) {
            Pembelian::create([
                'user_id' => $owner->id,
                'kode_otomatis' => 'TRX-FILTER-' . $index,
                'nama_barang' => 'Barang Uji ' . $index,
                'nama_toko' => 'Toko Uji',
                'via' => 'Tokopedia',
                'tanggal_beli' => '2026-12-05',
                'total_modal' => 1000000,
                'status' => 'Belum Ready',
            ]);
        }

        $this->actingAs($admin)
            ->get(route('pembelian.index', ['user_id' => $selectedUser->id]))
            ->assertOk()
            ->assertViewHas('selectedUserId', $selectedUser->id)
            ->assertViewHas('pembelians', fn ($pembelians) => $pembelians->pluck('user_id')->all() === [$selectedUser->id]);
    }

    public function test_regular_user_cannot_use_username_filter_to_view_other_purchases(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $otherUser = User::factory()->create(['role' => 'user']);

        foreach ([$user, $otherUser] as $index => $owner) {
            Pembelian::create([
                'user_id' => $owner->id,
                'kode_otomatis' => 'TRX-OWNERSHIP-' . $index,
                'nama_barang' => 'Barang Uji ' . $index,
                'nama_toko' => 'Toko Uji',
                'via' => 'Tokopedia',
                'tanggal_beli' => '2026-12-05',
                'total_modal' => 1000000,
                'status' => 'Belum Ready',
            ]);
        }

        $this->actingAs($user)
            ->get(route('pembelian.index', ['user_id' => $otherUser->id]))
            ->assertOk()
            ->assertDontSee('id="filterUsername"', false)
            ->assertViewHas('pembelians', fn ($pembelians) => $pembelians->pluck('user_id')->all() === [$user->id]);
    }
}
