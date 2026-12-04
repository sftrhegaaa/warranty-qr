<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Warranty;
use Yajra\DataTables\Facades\DataTables;
use Carbon\Carbon;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;



class HistoryUserController extends Controller
{
    public function index()
    {
        $warranties = Warranty::latest()->get();

        // Cache data provinsi selama 7 hari
        $provinces = Cache::remember(
            'indo_provinces',
            now()->addDays(7),
            function () {
                return Http::timeout(5)
                    ->get(url('/api/indo/provinces'))
                    ->json() ?? [];
            }
        );

        foreach ($warranties as $w) {

            // Default alamat
            $w->alamat_admin = $w->address ?? '-';

            if (
                $w->country_code === 'ID' &&
                $w->province &&
                $w->city &&
                $w->district &&
                $w->village
            ) {

                // Ambil data kota (cache)
                $regencies = Cache::remember(
                    'indo_regencies_' . $w->province,
                    now()->addDays(7),
                    function () use ($w) {
                        return Http::timeout(5)
                            ->get(url("/api/indo/regencies/{$w->province}"))
                            ->json() ?? [];
                    }
                );

                // Ambil data kecamatan (cache)
                $districts = Cache::remember(
                    'indo_districts_' . $w->city,
                    now()->addDays(7),
                    function () use ($w) {
                        return Http::timeout(5)
                            ->get(url("/api/indo/districts/{$w->city}"))
                            ->json() ?? [];
                    }
                );

                // Ambil data kelurahan (cache)
                $villages = Cache::remember(
                    'indo_villages_' . $w->district,
                    now()->addDays(7),
                    function () use ($w) {
                        return Http::timeout(5)
                            ->get(url("/api/indo/villages/{$w->district}"))
                            ->json() ?? [];
                    }
                );

                // Cari nama wilayah
                $prov = collect($provinces)
                    ->firstWhere('id', $w->province);

                $city = collect($regencies)
                    ->firstWhere('id', $w->city);

                $district = collect($districts)
                    ->firstWhere('id', $w->district);

                $village = collect($villages)
                    ->firstWhere('id', $w->village);

                // Susun alamat
                $w->alamat_admin =
                    ($w->address ?? '-') . '<br>' .
                    ($prov['name'] ?? '-') . ', ' .
                    ($city['name'] ?? '-') . '<br>' .
                    'Kec. ' . ($district['name'] ?? '-') .
                    ', Kel. ' . ($village['name'] ?? '-');

            } else {

                // Alamat luar negeri / alamat lama
                $w->alamat_admin =
                    ($w->address ?? '-') . '<br>' .
                    ($w->global_city ?? '-') . ', ' .
                    ($w->state ?? '-') . '<br>' .
                    ($w->country_code ?? '-');
            }
        }

        return view(
            'admin.user-history.index',
            compact('warranties')
        );
    }
}