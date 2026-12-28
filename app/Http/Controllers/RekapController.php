<?php

namespace App\Http\Controllers;

use App\Models\Pembelian;
use App\Models\Invoice;
use App\Models\Keuangan;
use App\Models\ReturBarang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class RekapController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::today()->toDateString());

        if (Carbon::parse($endDate)->lt(Carbon::parse($startDate))) {
            return back()->withErrors(['end_date' => 'Tanggal akhir tidak boleh sebelum tanggal awal.'])->withInput();
        }

        $dateRange = static fn(string $metric): array => [
            $request->input("start_date_{$metric}", $startDate),
            $request->input("end_date_{$metric}", $endDate),
        ];

        [$startDatePembelian, $endDatePembelian] = $dateRange('pembelian');
        [$startDateNominal, $endDateNominal] = $dateRange('nominal');
        [$startDatePenjualan, $endDatePenjualan] = $dateRange('penjualan');
        [$startDateProfit, $endDateProfit] = $dateRange('profit');

        $statusPembelian = ['Belum Ready', 'Sudah Ready', 'On Hand', 'Bermasalah', 'Jual', 'Selesai', 'Retur'];
        $qtyPembelianPerStatus = Pembelian::whereBetween('tanggal_beli', [$startDatePembelian, $endDatePembelian])
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');
        $totalQtyPembelian = (int) $qtyPembelianPerStatus->sum();
        $qtyHistoriPembelian = collect($statusPembelian)->mapWithKeys(
            fn($status) => [$status => (int) $qtyPembelianPerStatus->get($status, 0)]
        );
        $qtyStatusLainnya = max(0, $totalQtyPembelian - $qtyHistoriPembelian->sum());
        if ($qtyStatusLainnya > 0) {
            $qtyHistoriPembelian->put('Lainnya', $qtyStatusLainnya);
        }

        $ringkasanPembelianPerStatus = Pembelian::whereBetween('tanggal_beli', [$startDateNominal, $endDateNominal])
            ->selectRaw('status, COUNT(*) as jumlah_unit, COALESCE(SUM(total_modal), 0) as total_modal')
            ->groupBy('status')
            ->get();
        $jumlahUnitPembelian = (int) $ringkasanPembelianPerStatus->sum('jumlah_unit');
        $totalNominalPembelian = (float) $ringkasanPembelianPerStatus->sum('total_modal');
        $unitTerjualPembelian = $ringkasanPembelianPerStatus->firstWhere('status', 'Selesai');
        $unitReturPembelian = $ringkasanPembelianPerStatus->firstWhere('status', 'Retur');
        $jumlahUnitTerjualPembelian = (int) ($unitTerjualPembelian->jumlah_unit ?? 0);
        $jumlahUnitReturPembelian = (int) ($unitReturPembelian->jumlah_unit ?? 0);
        $jumlahUnitProsesPembelian = max(0, $jumlahUnitPembelian - $jumlahUnitTerjualPembelian - $jumlahUnitReturPembelian);
        $rataRataModalPembelian = $jumlahUnitPembelian > 0
            ? $totalNominalPembelian / $jumlahUnitPembelian
            : 0;
        $rataRataModalPerBarang = Pembelian::whereBetween('tanggal_beli', [$startDateNominal, $endDateNominal])
            ->selectRaw('nama_barang, COUNT(*) as jumlah_unit, COALESCE(SUM(total_modal), 0) as total_modal')
            ->groupBy('nama_barang')
            ->orderBy('nama_barang')
            ->get()
            ->map(function ($barang) {
                $barang->jumlah_unit = (int) $barang->jumlah_unit;
                $barang->total_modal = (float) $barang->total_modal;
                $barang->rata_rata_modal = $barang->jumlah_unit > 0
                    ? $barang->total_modal / $barang->jumlah_unit
                    : 0;

                return $barang;
            });

        $invoicesPenjualan = Invoice::withSum('returns as retur_total_nilai', 'nilai_retur')
            ->withSum('returns as retur_total_quantity', 'kuantitas')
            ->whereBetween('tanggal', [$startDatePenjualan, $endDatePenjualan])
            ->get();
        $jumlahInvoicePenjualan = $invoicesPenjualan->count();
        $totalPenjualanKotor = (float) $invoicesPenjualan->sum('total');
        $totalPenjualan = $invoicesPenjualan->sum(fn($invoice) => max(
            0,
            (float) $invoice->total - (float) ($invoice->retur_total_nilai ?? 0)
        ));
        $totalRetur = $invoicesPenjualan->sum('retur_total_nilai');
        $ringkasanUnitPenjualan = $invoicesPenjualan->map(function ($invoice) {
            $snapshots = collect($invoice->pembelian_data ?? [])
                ->filter(fn($item) => is_array($item));
            $jumlahTerjual = $snapshots->isNotEmpty()
                ? $snapshots->count()
                : collect($invoice->items ?? [])->sum(fn($item) => (int) ($item['kuantitas'] ?? 0));
            $jumlahRetur = (int) ($invoice->retur_total_quantity ?? 0);

            return [
                'terjual' => $jumlahTerjual,
                'retur' => $jumlahRetur,
                'bersih' => max(0, $jumlahTerjual - $jumlahRetur),
            ];
        });
        $jumlahUnitTerjual = $ringkasanUnitPenjualan->sum('terjual');
        $jumlahUnitRetur = $ringkasanUnitPenjualan->sum('retur');
        $jumlahUnitPenjualanBersih = $ringkasanUnitPenjualan->sum('bersih');
        $totalTagihanBelumLunas = $invoicesPenjualan
            ->where('status_payment', 'belum')
            ->sum(fn($invoice) => max(0, (float) $invoice->total - (float) ($invoice->retur_total_nilai ?? 0)));
        $jumlahTagihanBelumLunas = $invoicesPenjualan->where('status_payment', 'belum')->count();

        $invoicesProfit = Invoice::withSum('returns as retur_total_nilai', 'nilai_retur')
            ->withSum('returns as retur_total_modal', 'nilai_modal')
            ->whereBetween('tanggal', [$startDateProfit, $endDateProfit])
            ->get();
        $totalModalTerjual = $invoicesProfit->sum(
            fn($invoice) => collect($invoice->pembelian_data ?? [])->sum(
                fn($item) => (float) ($item['total_modal'] ?? 0)
            )
        );
        $totalProfitSebelumRetur = $invoicesProfit->sum(
            fn($invoice) => collect($invoice->pembelian_data ?? [])->sum(
                fn($item) => (float) ($item['harga_jual'] ?? 0) - (float) ($item['total_modal'] ?? 0)
            )
        );
        $totalNilaiReturProfit = (float) $invoicesProfit->sum('retur_total_nilai');
        $totalModalRetur = (float) $invoicesProfit->sum('retur_total_modal');
        $totalProfit = $totalProfitSebelumRetur - $totalNilaiReturProfit + $totalModalRetur;

        $recentInvoices = Invoice::withSum('returns as retur_total_nilai', 'nilai_retur')
            ->whereBetween('tanggal', [$startDatePenjualan, $endDatePenjualan])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $trendStart = Carbon::now()->startOfMonth()->subMonths(5);
        $trendEnd = Carbon::now()->endOfMonth();
        $trendInvoices = Invoice::withSum('returns as retur_total_nilai', 'nilai_retur')
            ->withSum('returns as retur_total_modal', 'nilai_modal')
            ->whereBetween('tanggal', [$trendStart->toDateString(), $trendEnd->toDateString()])
            ->get();
        $trendMonths = collect(range(0, 5))->map(fn($offset) => $trendStart->copy()->addMonths($offset));
        $monthlyTotals = $trendMonths->mapWithKeys(fn($month) => [$month->format('Y-m') => ['sales' => 0, 'profit' => 0]])->all();

        foreach ($trendInvoices as $invoice) {
            $monthKey = Carbon::parse($invoice->tanggal)->format('Y-m');
            $profitSebelumRetur = collect($invoice->pembelian_data ?? [])->sum(
                fn($item) =>
                (float) ($item['harga_jual'] ?? 0) - (float) ($item['total_modal'] ?? 0)
            );
            $monthlyTotals[$monthKey]['sales'] += max(0, (float) $invoice->total - (float) ($invoice->retur_total_nilai ?? 0));
            $monthlyTotals[$monthKey]['profit'] += $profitSebelumRetur
                - (float) ($invoice->retur_total_nilai ?? 0)
                + (float) ($invoice->retur_total_modal ?? 0);
        }

        $trendData = [
            'labels' => $trendMonths->map(fn($month) => $month->format('M Y'))->values(),
            'sales' => collect($monthlyTotals)->pluck('sales')->values(),
            'profit' => collect($monthlyTotals)->pluck('profit')->values(),
        ];

        // ==========================================================
        // E. DATA DASHBOARD KEUANGAN (Total Bersih Aset & Tanggal Input)
        // ==========================================================
        $tanggalHariIni = Carbon::now()->format('Y-m-d');

        // Ambil data keuangan terbaru atau berdasarkan hari ini
        $dataKeuangan = Keuangan::where('user_id', Auth::id())
            ->where('tanggal_input', $tanggalHariIni)
            ->first();

        // Jika data hari ini belum ada, ambil data keuangan terakhir yang pernah diinput
        if (!$dataKeuangan) {
            $dataKeuangan = Keuangan::where('user_id', Auth::id())
                ->latest('tanggal_input')
                ->first();
        }

        $tanggalInput      = $dataKeuangan ? $dataKeuangan->tanggal_input : $tanggalHariIni;
        $totalBersihAset   = $dataKeuangan ? $dataKeuangan->total_bersih_aset : 0;

        return view('rekap.index', compact(
            'totalQtyPembelian',
            'qtyHistoriPembelian',
            'totalNominalPembelian',
            'jumlahUnitPembelian',
            'jumlahUnitTerjualPembelian',
            'jumlahUnitProsesPembelian',
            'jumlahUnitReturPembelian',
            'rataRataModalPembelian',
            'rataRataModalPerBarang',
            'totalPenjualan',
            'totalPenjualanKotor',
            'jumlahInvoicePenjualan',
            'jumlahUnitTerjual',
            'jumlahUnitRetur',
            'jumlahUnitPenjualanBersih',
            'totalProfit',
            'totalModalTerjual',
            'totalProfitSebelumRetur',
            'totalNilaiReturProfit',
            'totalModalRetur',
            'totalRetur',
            'totalTagihanBelumLunas',
            'jumlahTagihanBelumLunas',
            'recentInvoices',
            'trendData',
            'startDate',
            'endDate',
            'startDatePembelian',
            'endDatePembelian',
            'startDateNominal',
            'endDateNominal',
            'startDatePenjualan',
            'endDatePenjualan',
            'startDateProfit',
            'endDateProfit',
            'tanggalInput',
            'totalBersihAset'
        ));
    }
}
