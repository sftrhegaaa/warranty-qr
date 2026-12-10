<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProdukQrLog;
use App\Models\Warranty;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    /** Pilihan periode: key => [label, jumlah hari (null = semua)] */
    private const PERIODS = [
        '7'   => ['7 hari', 7],
        '30'  => ['30 hari', 30],
        '90'  => ['90 hari', 90],
        '365' => ['12 bulan', 365],
        'all' => ['Semua', null],
    ];

    public function index(Request $request)
    {
        $period = array_key_exists($request->query('period'), self::PERIODS)
            ? $request->query('period')
            : '30';

        [$periodLabel, $days] = self::PERIODS[$period];
        $from = $days ? now()->subDays($days - 1)->startOfDay() : null;

        $warranties = Warranty::with('produk:id,kode_barang,nama_produk,garansi_bulan')
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->latest()
            ->get(['id', 'produk_qr_log_id', 'nama', 'email', 'tanggal_lahir', 'country_code', 'province', 'created_at']);

        $total  = $warranties->count();
        $aktif  = $warranties->filter->isActive()->count();

        // QR terpakai: dihitung sepanjang waktu (bukan per periode)
        $totalQr     = ProdukQrLog::count();
        $qrTerpakai  = Warranty::distinct()->count('produk_qr_log_id');

        $kpi = [
            'total'       => $total,
            'aktif'       => $aktif,
            'expired'     => $total - $aktif,
            'qr_terpakai' => $qrTerpakai,
            'total_qr'    => $totalQr,
            'qr_persen'   => $totalQr ? round($qrTerpakai / $totalQr * 100, 1) : 0,
        ];

        $trend = $this->trend($warranties, $from, $days);

        $topProduk = $this->rank(
            $warranties->groupBy(fn ($w) => $w->produk->nama_produk ?? '(Produk dihapus)')
        );

        $countryNames = $this->lookup('countries.json', 'code');
        $topNegara = $this->rank(
            $warranties->groupBy(fn ($w) => $countryNames[$w->country_code] ?? ($w->country_code ?: 'Tidak diisi'))
        );

        $provinceNames = $this->lookup('provinces.json', 'id');
        $topProvinsi = $this->rank(
            $warranties->where('country_code', 'ID')
                ->groupBy(fn ($w) => $provinceNames[$w->province] ?? ($w->province ?: 'Tidak diisi'))
        );

        $usia = $this->kelompokUsia($warranties);

        $terbaru = $warranties->take(10);

        return view('admin.dashboard', [
            'periods'     => self::PERIODS,
            'period'      => $period,
            'periodLabel' => $periodLabel,
            'kpi'         => $kpi,
            'trend'       => $trend,
            'topProduk'   => $topProduk,
            'topNegara'   => $topNegara,
            'topProvinsi' => $topProvinsi,
            'usia'        => $usia,
            'terbaru'     => $terbaru,
        ]);
    }

    /**
     * Jumlah registrasi per hari (periode <= 90 hari) atau per bulan, termasuk yang 0.
     */
    private function trend(Collection $warranties, ?Carbon $from, ?int $days): array
    {
        $perBulan = $days === null || $days > 90;

        if ($from === null) {
            $oldest = $warranties->min('created_at');
            $from = $oldest ? Carbon::parse($oldest) : now();
        }

        $format = $perBulan ? 'Y-m' : 'Y-m-d';
        $counts = $warranties->countBy(fn ($w) => $w->created_at->format($format));

        $labels = [];
        $values = [];
        $cursor = $perBulan ? $from->copy()->startOfMonth() : $from->copy()->startOfDay();
        $end    = now();

        while ($cursor->lte($end)) {
            $key = $cursor->format($format);
            $labels[] = $perBulan ? $cursor->translatedFormat('M Y') : $cursor->translatedFormat('d M');
            $values[] = $counts[$key] ?? 0;
            $perBulan ? $cursor->addMonth() : $cursor->addDay();
        }

        return [
            'labels' => $labels,
            'values' => $values,
            'unit'   => $perBulan ? 'bulan' : 'hari',
        ];
    }

    /**
     * Ubah hasil groupBy jadi top 8 (sisanya digabung ke "Lainnya").
     */
    private function rank(Collection $groups, int $limit = 8): Collection
    {
        $sorted = $groups->map->count()->sortDesc();

        if ($sorted->count() <= $limit) {
            return $sorted;
        }

        return $sorted->take($limit)
            ->put('Lainnya', $sorted->slice($limit)->sum());
    }

    /**
     * Jumlah customer per kelompok usia (dari tanggal_lahir), urut dari muda ke tua.
     */
    private function kelompokUsia(Collection $warranties): Collection
    {
        $bins = ['< 18' => 0, '18–24' => 0, '25–34' => 0, '35–44' => 0, '45–54' => 0, '55+' => 0, 'Tidak valid' => 0];

        foreach ($warranties as $w) {
            $age = $w->tanggal_lahir ? Carbon::parse($w->tanggal_lahir)->age : null;

            $key = match (true) {
                $age === null || $age < 0 || $age > 100 => 'Tidak valid',
                $age < 18 => '< 18',
                $age < 25 => '18–24',
                $age < 35 => '25–34',
                $age < 45 => '35–44',
                $age < 55 => '45–54',
                default   => '55+',
            };

            $bins[$key]++;
        }

        // Kelompok usia tetap ditampilkan walau 0 (biar urutannya konsisten), kecuali "Tidak valid"
        return collect($bins)->reject(fn ($n, $k) => $k === 'Tidak valid' && $n === 0);
    }

    /**
     * Baca resources/data/*.json jadi map key => name.
     */
    private function lookup(string $file, string $key): array
    {
        $path = resource_path('data/' . $file);

        if (!file_exists($path)) {
            return [];
        }

        return collect(json_decode(file_get_contents($path), true) ?: [])
            ->pluck('name', $key)
            ->all();
    }
}
