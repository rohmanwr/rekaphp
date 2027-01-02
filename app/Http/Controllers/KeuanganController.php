<?php

namespace App\Http\Controllers;

use App\Models\Keuangan;
use App\Models\Invoice;
use App\Models\Barang;
use App\Models\Pembelian;
use App\Models\ReturBarang;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class KeuanganController extends Controller
{
    private const STATUS_ASET_HP = [
        'Belum Ready',
        'Sudah Ready',
        'On Hand',
        'Bermasalah',
    ];

    public function index(Request $request)
    {
        $tanggal = $request->input('tanggal', Carbon::now()->format('Y-m-d'));
        $targetUserId = $this->selectedOwnerId($request);

        if (
            $this->currentUserIsAdmin()
            && $request->has('tanggal')
            && !$request->exists('user_id')
            && !$this->whereOwner(Keuangan::query()->where('tanggal_input', $tanggal), $targetUserId)->exists()
            && Keuangan::query()->where('tanggal_input', $tanggal)->whereNull('user_id')->exists()
        ) {
            $targetUserId = null;
        }

        // Muat nilai tersimpan hanya saat tanggal dipilih secara eksplisit.
        $keuangan = $request->has('tanggal')
            ? $this->whereOwner(Keuangan::query()->where('tanggal_input', $tanggal), $targetUserId)->first()
            : null;

        /** @var \Illuminate\Database\Eloquent\Collection<int, Keuangan> $riwayatKeuangan */
        $riwayatKeuangan = Keuangan::query()->with('user:id,name')
            ->orderBy('tanggal_input', 'desc')
            ->get();

        // Master barang sebagai fallback jika harga jual di snapshot kosong
        $masterBarangs = Barang::sharedByAdmins()
            ->get()
            ->keyBy('nama_barang');

        // =========================================================================
        // Profit histori penjualan dikelompokkan berdasarkan tanggal pembayaran.
        // =========================================================================
        $profitSummary = $this->profitSummaryForPaymentDate($tanggal, $masterBarangs, $targetUserId);
        $jumlahUnit = $profitSummary['jumlahUnit'];
        $totalProfitNominal = $profitSummary['totalProfitNominal'];

        $riwayatPerPemilik = $riwayatKeuangan->groupBy(
            fn (Keuangan $row) => $row->getAttribute('user_id') ?? 'legacy'
        );

        foreach ($riwayatPerPemilik as $userRows) {
            $previousTotalBersihAset = null;
            foreach ($userRows->sortBy('tanggal_input') as $row) {
                $currentTotalBersihAset = (float) $row->getAttribute('total_bersih_aset');
                $row->setAttribute(
                    'total_profit_nominal',
                    $previousTotalBersihAset === null ? null : $currentTotalBersihAset - $previousTotalBersihAset
                );
                $previousTotalBersihAset = $currentTotalBersihAset;
            }
        }

        $monthlyHistory = $this->monthlyFinanceHistory($riwayatKeuangan);
        $riwayatKeuanganPerBulan = $monthlyHistory['rows'];
        $ringkasanKeuanganBulanan = $monthlyHistory['summaries'];

        // =========================================================================
        // Ambil aset handphone yang belum selesai dijual.
        // =========================================================================
        $asetHpItems = $this->whereOwner(
            Pembelian::query()->whereIn('status', self::STATUS_ASET_HP),
            $targetUserId
        )->get();
        $totalUnitAsetHp = $asetHpItems->count();
        $totalModalAsetHp = (float) $asetHpItems->sum('total_modal');

        if ($keuangan) {
            $totalModalAsetHp = $this->savedAssetTotal($keuangan);
            $totalUnitAsetHp = $keuangan->getAttribute('total_unit_aset_hp');
        }

        // Daftar Bank Dropdown
        $daftarBank = [
            'Bank Jago',
            'Bank BCA',
            'Bank UOB',
            'Bank Mandiri',
            'Bank BNI',
            'BSI',
            'SeaBank',
            'Blu by BCA',
            'GoPay / DANA / OVO'
        ];

        return view('keuangan.index', compact(
            'keuangan',
            'tanggal',
            'jumlahUnit',
            'totalProfitNominal',
            'totalUnitAsetHp',
            'totalModalAsetHp',
            'daftarBank',
            'riwayatKeuangan',
            'riwayatKeuanganPerBulan',
            'ringkasanKeuanganBulanan',
            'targetUserId'
        ));
    }

    public function storeOrUpdate(Request $request)
    {
        $targetUserId = $this->selectedOwnerId($request);
        $request->validate([
            'tanggal_input' => 'required|date',
            'bank_nama'     => 'required|array',
            'bank_nominal'  => 'required|array',
            'hutang_nama'   => 'nullable|array',
            'hutang_nominal' => 'nullable|array',
        ]);

        $tanggal = $request->input('tanggal_input');
        if (
            $this->currentUserIsAdmin()
            && !$request->exists('user_id')
            && !$this->whereOwner(Keuangan::query()->where('tanggal_input', $tanggal), $targetUserId)->exists()
            && Keuangan::query()->where('tanggal_input', $tanggal)->whereNull('user_id')->exists()
        ) {
            $targetUserId = null;
        }

        $tempatAset = [];
        $totalTempatAset = 0;
        if ($request->has('bank_nama')) {
            foreach ($request->input('bank_nama') as $index => $namaBank) {
                if (!empty($namaBank)) {
                    $nominal = str_replace('.', '', $request->input('bank_nominal')[$index] ?? 0);
                    $tempatAset[$namaBank] = (float) $nominal;
                    $totalTempatAset += (float) $nominal;
                }
            }
        }

        $hutang = [];
        $totalHutang = 0;
        if ($request->has('hutang_nama')) {
            foreach ($request->input('hutang_nama') as $index => $namaPemberi) {
                if (!empty($namaPemberi)) {
                    $nominalHutang = str_replace('.', '', $request->input('hutang_nominal')[$index] ?? 0);
                    $hutang[$namaPemberi] = (float) $nominalHutang;
                    $totalHutang += (float) $nominalHutang;
                }
            }
        }

        // =========================================================================
        $keuanganSebelumnya = $this->whereOwner(
            Keuangan::query()->where('tanggal_input', $tanggal),
            $targetUserId
        )->first();

        if ($targetUserId === null && !$keuanganSebelumnya) {
            return redirect()->back()->with('error', 'Data keuangan lama tanpa pemilik hanya dapat diperbarui jika sudah ada.');
        }

        // CEK APAKAH USER MENGKLIK TOMBOL DELETE ASET HP SEBELUM MENYIMPAN
        // =========================================================================
        $isAsetHpDeleted = $request->input('is_aset_hp_deleted', '0');
        if ($isAsetHpDeleted == '1' || $isAsetHpDeleted === 1) {
            $totalModalAsetHp = 0;
            $totalUnitAsetHp = 0;
        } elseif ($keuanganSebelumnya) {
            $totalModalAsetHp = $this->savedAssetTotal($keuanganSebelumnya);
            $totalUnitAsetHp = $keuanganSebelumnya->getAttribute('total_unit_aset_hp');
        } else {
            $asetHpItems = $this->whereOwner(
                Pembelian::query()->whereIn('status', self::STATUS_ASET_HP),
                $targetUserId
            )->get();
            $totalModalAsetHp = (float) $asetHpItems->sum('total_modal');
            $totalUnitAsetHp = $asetHpItems->count();
        }

        // Total bersih aset = modal aset HP + bank - hutang
        $totalBersihAset = $totalModalAsetHp + $totalTempatAset - $totalHutang;

        Keuangan::updateOrCreate(
            ['user_id' => $targetUserId, 'tanggal_input' => $tanggal],
            [
                'tempat_aset'       => $tempatAset,
                'hutang'            => $hutang,
                'total_bersih_aset' => $totalBersihAset,
                'total_modal_aset_hp' => $totalModalAsetHp,
                'total_unit_aset_hp' => $totalUnitAsetHp,
            ]
        );

        $redirectParameters = ['tanggal' => $tanggal];
        if ($targetUserId === null) {
            $redirectParameters['user_id'] = 'legacy';
        } elseif ($targetUserId !== Auth::id()) {
            $redirectParameters['user_id'] = $targetUserId;
        }

        return redirect()->route('keuangan.index', $redirectParameters)
            ->with('success', 'Progress keuangan tanggal ' . Carbon::parse($tanggal)->translatedFormat('d F Y') . ' berhasil disimpan!');
    }

    public function destroy(Request $request, int $id)
    {
        $targetUserId = $this->selectedOwnerId($request);
        $keuangan = $this->whereOwner(Keuangan::query(), $targetUserId)->findOrFail($id);
        $tanggal = (string) $keuangan->getAttribute('tanggal_input');
        $keuangan->delete();

        $redirectParameters = ['tanggal' => $tanggal];
        if ($this->currentUserIsAdmin()) {
            $redirectParameters['user_id'] = $targetUserId ?? 'legacy';
        }

        return redirect()->route('keuangan.index', $redirectParameters)
            ->with('success', 'Riwayat keuangan tanggal ' . Carbon::parse($tanggal)->translatedFormat('d F Y') . ' berhasil dihapus.');
    }

    private function monthlyFinanceHistory(
        \Illuminate\Database\Eloquent\Collection $riwayatKeuangan
    ): array
    {
        $riwayatPerPemilik = $riwayatKeuangan->groupBy(
            fn (Keuangan $row) => $row->getAttribute('user_id') ?? 'legacy'
        );
        $riwayatKeuanganPerBulan = $riwayatKeuangan->groupBy(
            fn (Keuangan $row) => Carbon::parse((string) $row->getAttribute('tanggal_input'))->format('Y-m')
        );
        $ringkasanKeuanganBulanan = [];

        foreach ($riwayatKeuanganPerBulan as $bulan => $barisBulanan) {
            $barisBulananPerPemilik = $barisBulanan->groupBy(
                fn (Keuangan $row) => $row->getAttribute('user_id') ?? 'legacy'
            );
            $tanggalAwalBulan = $bulan . '-01';

            foreach ($barisBulananPerPemilik as $pemilikId => $barisPemilikBulanan) {
                $barisPemilik = $riwayatPerPemilik->get($pemilikId);
                $saldoAwal = $barisPemilik
                    ->filter(fn (Keuangan $row) => (string) $row->getAttribute('tanggal_input') < $tanggalAwalBulan)
                    ->sortBy('tanggal_input')
                    ->last();
                $saldoAkhir = $barisPemilikBulanan->sortBy('tanggal_input')->last();
                $totalSaldoAwal = $saldoAwal
                    ? (float) $saldoAwal->getAttribute('total_bersih_aset')
                    : null;
                $totalSaldoAkhir = (float) $saldoAkhir->getAttribute('total_bersih_aset');
                $profitBulanan = 0;
                $lossBulanan = 0;
                $adaPembanding = false;

                foreach ($barisPemilikBulanan as $barisHarian) {
                    $perubahanHarian = $barisHarian->getAttribute('total_profit_nominal');
                    if ($perubahanHarian === null) {
                        continue;
                    }

                    $adaPembanding = true;
                    if ($perubahanHarian > 0) {
                        $profitBulanan += (float) $perubahanHarian;
                    } elseif ($perubahanHarian < 0) {
                        $lossBulanan += abs((float) $perubahanHarian);
                    }
                }

                $ringkasanKeuanganBulanan[$bulan][] = [
                    'pemilik' => $saldoAkhir->user?->name ?? 'Data lama tanpa pemilik',
                    'tanggal_saldo_awal' => $saldoAwal?->getAttribute('tanggal_input'),
                    'total_saldo_awal' => $totalSaldoAwal,
                    'tanggal_saldo_akhir' => $saldoAkhir->getAttribute('tanggal_input'),
                    'total_saldo_akhir' => $totalSaldoAkhir,
                    'profit_bulanan' => $adaPembanding ? $profitBulanan : null,
                    'loss_bulanan' => $adaPembanding ? $lossBulanan : null,
                    'profit_bersih_bulanan' => $adaPembanding ? $profitBulanan - $lossBulanan : null,
                ];
            }
        }

        return [
            'rows' => $riwayatKeuanganPerBulan,
            'summaries' => $ringkasanKeuanganBulanan,
        ];
    }

    private function profitSummaryForPaymentDate(string $tanggal, $masterBarangs, ?int $targetUserId): array
    {
        $invoices = $this->whereOwner(
            Invoice::query()->whereIn('status_payment', ['sudah', 'Sudah'])
                ->whereDate('tanggal_payment', $tanggal),
            $targetUserId
        )->get();

        $jumlahUnit = 0;
        $totalProfitNominal = 0;

        foreach ($invoices as $invoice) {
            $rawPembelianData = $invoice->pembelian_data;
            if (\is_string($rawPembelianData)) {
                $rawPembelianData = json_decode($rawPembelianData, true);
            }

            $rawItems = $invoice->items;
            if (\is_string($rawItems)) {
                $rawItems = json_decode($rawItems, true);
            }

            $sourceItems = !empty($rawPembelianData) && \is_array($rawPembelianData)
                ? $rawPembelianData
                : (\is_array($rawItems) ? $rawItems : []);

            foreach ($sourceItems as $item) {
                $namaBarang = $item['nama_barang'] ?? ($item['deskripsi'] ?? 'Barang');
                $hargaJual = 0;

                if (isset($item['harga_jual']) && is_numeric($item['harga_jual']) && $item['harga_jual'] > 0) {
                    $hargaJual = (float) $item['harga_jual'];
                } elseif (isset($item['harga']) && is_numeric($item['harga']) && $item['harga'] > 0) {
                    $hargaJual = (float) $item['harga'];
                } elseif (isset($item['jumlah'], $item['kuantitas']) && $item['kuantitas'] > 0) {
                    $hargaJual = (float) ($item['jumlah'] / $item['kuantitas']);
                } elseif (isset($item['jumlah']) && is_numeric($item['jumlah']) && $item['jumlah'] > 0) {
                    $hargaJual = (float) $item['jumlah'];
                } else {
                    $masterBarang = $masterBarangs[$namaBarang] ?? null;
                    $hargaJual = (float) ($masterBarang->harga_jual ?? ($masterBarang->harga ?? 0));
                }

                $modalItem = isset($item['total_modal']) ? (float) $item['total_modal'] : 0;
                $imeis = [];

                if (isset($item['imei_list']) && \is_array($item['imei_list']) && \count($item['imei_list']) > 0) {
                    $imeis = $item['imei_list'];
                } else {
                    $rawImei = $item['detail_imei'] ?? ($item['deskripsi_imei'] ?? ($item['imei'] ?? ''));
                    if (!empty($rawImei) && $rawImei !== '-') {
                        $cleaned = str_replace(["\r", ","], "\n", $rawImei);
                        foreach (explode("\n", $cleaned) as $line) {
                            $trimmed = trim($line);
                            if ($trimmed !== '') {
                                $imeis[] = $trimmed;
                            }
                        }
                    }
                }

                if (\count($imeis) > 1) {
                    $hargaSatuanUnit = $hargaJual / \count($imeis);
                    $totalProfitNominal += \count($imeis) * ($hargaSatuanUnit - $modalItem);
                    $jumlahUnit += \count($imeis);
                } else {
                    $totalProfitNominal += isset($item['total_profit'])
                        ? (float) $item['total_profit']
                        : ($hargaJual - $modalItem);
                    $jumlahUnit++;
                }
            }
        }

        $totalProfitNominal -= $this->returnProfitForPaymentDate($tanggal, $targetUserId);

        return [
            'jumlahUnit' => $jumlahUnit,
            'totalProfitNominal' => $totalProfitNominal,
        ];
    }

    private function savedAssetTotal(Keuangan $keuangan): float
    {
        $totalModalAsetHp = $keuangan->getAttribute('total_modal_aset_hp');
        if ($totalModalAsetHp !== null) {
            return (float) $totalModalAsetHp;
        }

        $totalTempatAset = array_sum($keuangan->getAttribute('tempat_aset') ?? []);
        $totalHutang = array_sum($keuangan->getAttribute('hutang') ?? []);

        return (float) $keuangan->getAttribute('total_bersih_aset') - $totalTempatAset + $totalHutang;
    }

    private function returnProfitForPaymentDate(string $tanggal, ?int $targetUserId): float
    {
        return (float) ReturBarang::query()->whereHas('invoice', function ($query) use ($tanggal, $targetUserId) {
            $this->whereOwner($query, $targetUserId)->whereDate('tanggal_payment', $tanggal);
        })
            ->get()
            ->sum(fn($return) => (float) $return->nilai_retur - (float) $return->nilai_modal);
    }

    private function selectedOwnerId(Request $request): ?int
    {
        if (!$request->exists('user_id') || !$this->currentUserIsAdmin()) {
            return (int) Auth::id();
        }

        $owner = $request->input('user_id', Auth::id());
        if ($owner === 'legacy') {
            return null;
        }

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        return (int) $validated['user_id'];
    }

    private function currentUserIsAdmin(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && strtolower((string) $user->getAttribute('role')) === 'admin';
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     * @param Builder<TModel> $query
     * @return Builder<TModel>
     */
    private function whereOwner(Builder $query, ?int $ownerId): Builder
    {
        return $ownerId === null
            ? $query->whereNull('user_id')
            : $query->where('user_id', $ownerId);
    }
}
