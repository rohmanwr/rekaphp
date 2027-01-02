<?php

namespace Tests\Feature;

use App\Models\Keuangan;
use App\Models\Pembelian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeuanganAssetTotalTest extends TestCase
{
    use RefreshDatabase;

    public function test_asset_total_includes_only_the_four_requested_purchase_statuses(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $statusAmounts = [
            'Belum Ready' => 100,
            'Sudah Ready' => 200,
            'On Hand' => 300,
            'Bermasalah' => 400,
            'Jual' => 500,
            'Selesai' => 600,
            'Retur' => 700,
        ];

        foreach ($statusAmounts as $status => $amount) {
            Pembelian::create([
                'user_id' => $admin->id,
                'kode_otomatis' => 'TRX-ASSET-' . $amount,
                'nama_barang' => 'Barang ' . $status,
                'nama_toko' => 'Toko Uji',
                'via' => 'Tokopedia',
                'tanggal_beli' => '2026-12-09',
                'total_modal' => $amount,
                'status' => $status,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('keuangan.index'))
            ->assertOk()
            ->assertViewHas('totalUnitAsetHp', 4)
            ->assertViewHas('totalModalAsetHp', fn ($total) => (float) $total === 1000.0)
            ->assertSee('Belum Ready, Sudah Ready, On Hand, dan Bermasalah')
            ->assertSee('name="bank_nominal[]" class="form-control input-rupiah" value=""', false);

        $this->actingAs($admin)->post(route('keuangan.store'), [
            'tanggal_input' => '2026-12-09',
            'bank_nama' => ['Bank Jago'],
            'bank_nominal' => ['2500'],
            'hutang_nama' => ['Pinjaman'],
            'hutang_nominal' => ['500'],
            'is_aset_hp_deleted' => '0',
        ])->assertRedirect(route('keuangan.index', ['tanggal' => '2026-12-09']));

        $savedFinance = Keuangan::firstOrFail();
        $this->assertSame(3000.0, (float) $savedFinance->total_bersih_aset);
        $this->assertSame(1000.0, (float) $savedFinance->total_modal_aset_hp);
        $this->assertSame(4, $savedFinance->total_unit_aset_hp);
    }

    public function test_editing_saved_date_uses_the_asset_snapshot_instead_of_current_purchase_statuses(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Keuangan::create([
            'user_id' => $admin->id,
            'tanggal_input' => '2026-12-09',
            'tempat_aset' => ['Bank BCA' => 1000],
            'hutang' => ['Pinjaman' => 500],
            'total_bersih_aset' => 1500,
            'total_modal_aset_hp' => 1000,
            'total_unit_aset_hp' => 4,
        ]);
        Pembelian::create([
            'user_id' => $admin->id,
            'kode_otomatis' => 'TRX-ASSET-CURRENT',
            'nama_barang' => 'Aset sekarang',
            'nama_toko' => 'Toko Uji',
            'via' => 'Tokopedia',
            'tanggal_beli' => '2026-12-12',
            'total_modal' => 9000,
            'status' => 'Belum Ready',
        ]);

        $this->actingAs($admin)
            ->get(route('keuangan.index', ['tanggal' => '2026-12-09']))
            ->assertOk()
            ->assertViewHas('totalUnitAsetHp', 4)
            ->assertViewHas('totalModalAsetHp', 1000.0)
            ->assertSee('Rp 1.000');

        $this->actingAs($admin)->post(route('keuangan.store'), [
            'tanggal_input' => '2026-12-09',
            'bank_nama' => ['Bank BCA'],
            'bank_nominal' => ['2000'],
            'hutang_nama' => ['Pinjaman'],
            'hutang_nominal' => ['500'],
            'is_aset_hp_deleted' => '0',
        ])->assertRedirect(route('keuangan.index', ['tanggal' => '2026-12-09']));

        $savedFinance = Keuangan::whereDate('tanggal_input', '2026-12-09')->firstOrFail();
        $this->assertSame(2500.0, (float) $savedFinance->total_bersih_aset);
        $this->assertSame(1000.0, (float) $savedFinance->total_modal_aset_hp);
        $this->assertSame(4, $savedFinance->total_unit_aset_hp);
    }

    public function test_legacy_saved_date_derives_asset_total_without_using_current_purchase_statuses(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Keuangan::create([
            'tanggal_input' => '2026-12-08',
            'tempat_aset' => ['Bank BCA' => 1000],
            'hutang' => ['Pinjaman' => 500],
            'total_bersih_aset' => 1500,
        ]);
        Pembelian::create([
            'kode_otomatis' => 'TRX-ASSET-LEGACY-CURRENT',
            'nama_barang' => 'Aset sekarang',
            'nama_toko' => 'Toko Uji',
            'via' => 'Tokopedia',
            'tanggal_beli' => '2026-12-12',
            'total_modal' => 9000,
            'status' => 'Belum Ready',
        ]);

        $this->actingAs($admin)
            ->get(route('keuangan.index', ['tanggal' => '2026-12-08']))
            ->assertOk()
            ->assertViewHas('totalModalAsetHp', 1000.0)
            ->assertViewHas('totalUnitAsetHp', null)
            ->assertSee('Rp 1.000')
            ->assertSee('— Unit Aset');
    }

    public function test_direct_menu_open_starts_with_empty_bank_and_debt_inputs(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tanggal = now()->toDateString();

        Keuangan::create([
            'user_id' => $admin->id,
            'tanggal_input' => $tanggal,
            'tempat_aset' => ['Bank BCA' => 12345],
            'hutang' => ['Pinjaman Uji' => 6789],
            'total_bersih_aset' => 5556,
        ]);

        $this->actingAs($admin)
            ->get(route('keuangan.index'))
            ->assertOk()
            ->assertSee('<option value="" disabled selected>-- Pilih Bank --</option>', false)
            ->assertSee('name="bank_nominal[]" class="form-control input-rupiah" value=""', false)
            ->assertSee('name="hutang_nama[]" class="form-control" placeholder="Nama Pemberi (Contoh: Ibu)"', false)
            ->assertDontSee('value="Pinjaman Uji"', false);

        $this->actingAs($admin)
            ->get(route('keuangan.index', ['tanggal' => $tanggal]))
            ->assertOk()
            ->assertSee('name="bank_nominal[]" class="form-control input-rupiah" value="12.345"', false)
            ->assertSee('value="Pinjaman Uji"', false)
            ->assertSee('value="6.789"', false);
    }

    public function test_history_separates_daily_profit_and_loss_between_asset_snapshots(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([
            ['2026-12-07', 1000],
            ['2026-12-08', 1500],
            ['2026-12-09', 1200],
        ] as [$date, $total]) {
            Keuangan::create([
                'user_id' => $admin->id,
                'tanggal_input' => $date,
                'total_bersih_aset' => $total,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('keuangan.index'))
            ->assertOk()
            ->assertSee('Data awal')
            ->assertSee('Profit')
            ->assertSee('Loss')
            ->assertDontSee('Growth Bersih')
            ->assertSee('Rp 500')
            ->assertSee('Rp 300');
    }

    public function test_monthly_history_sums_profit_and_loss_movements_per_owner(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $secondOwner = User::factory()->create();

        foreach ([
            [$admin, '2026-11-30', 1000],
            [$admin, '2026-12-01', 1300],
            [$admin, '2026-12-15', 1200],
            [$admin, '2026-12-31', 1600],
            [$admin, '2027-01-02', 1500],
            [$secondOwner, '2026-11-30', 500],
            [$secondOwner, '2026-12-31', 700],
            [$secondOwner, '2027-01-02', 650],
        ] as [$owner, $date, $total]) {
            Keuangan::create([
                'user_id' => $owner->id,
                'tanggal_input' => $date,
                'total_bersih_aset' => $total,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('keuangan.index'))
            ->assertOk()
            ->assertSee('Profit bulan')
            ->assertSee('Loss bulan')
            ->assertSee('Profit bersih bulan')
            ->assertDontSee('Growth Bersih')
            ->assertSee('Saldo akhir bulan (terakhir tersimpan)')
            ->assertSee('Rp 700')
            ->assertSee('Rp 100')
            ->assertSee('+Rp 600')
            ->assertSee('-Rp 100')
            ->assertSee('-Rp 50')
            ->assertViewHas('ringkasanKeuanganBulanan', function (array $summaries): bool {
                $decemberProfit = array_column($summaries['2026-12'], 'profit_bulanan');
                $decemberLoss = array_column($summaries['2026-12'], 'loss_bulanan');
                $decemberNet = array_column($summaries['2026-12'], 'profit_bersih_bulanan');
                $januaryProfit = array_column($summaries['2027-01'], 'profit_bulanan');
                $januaryLoss = array_column($summaries['2027-01'], 'loss_bulanan');
                $januaryNet = array_column($summaries['2027-01'], 'profit_bersih_bulanan');
                sort($decemberProfit);
                sort($decemberLoss);
                sort($decemberNet);
                sort($januaryProfit);
                sort($januaryLoss);
                sort($januaryNet);

                return $decemberProfit === [200.0, 700.0]
                    && $decemberLoss === [0, 100.0]
                    && $decemberNet === [200.0, 600.0]
                    && $januaryProfit === [0, 0]
                    && $januaryLoss === [50.0, 100.0]
                    && $januaryNet === [-100.0, -50.0];
            });
    }

    public function test_user_can_delete_only_their_own_finance_history(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownedRecord = Keuangan::create([
            'user_id' => $owner->id,
            'tanggal_input' => '2026-12-09',
            'total_bersih_aset' => 1000,
        ]);
        $otherRecord = Keuangan::create([
            'user_id' => $otherUser->id,
            'tanggal_input' => '2026-12-09',
            'total_bersih_aset' => 2000,
        ]);

        $this->actingAs($owner)
            ->delete(route('keuangan.destroy', $otherRecord->id))
            ->assertNotFound();

        $this->assertDatabaseHas('keuangans', ['id' => $otherRecord->id]);

        $this->actingAs($owner)
            ->delete(route('keuangan.destroy', $ownedRecord->id))
            ->assertRedirect(route('keuangan.index', ['tanggal' => '2026-12-09']));

        $this->assertDatabaseMissing('keuangans', ['id' => $ownedRecord->id]);
    }
}
