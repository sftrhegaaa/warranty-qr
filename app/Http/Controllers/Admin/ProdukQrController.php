<?php

namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ProdukQrLog;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\ProdukQrImport;
use Barryvdh\DomPDF\Facade\Pdf;
use Yajra\DataTables\Facades\DataTables;
use App\Jobs\GenerateQrJob;


class ProdukQrController extends Controller
{
    public function index(Request $request)
    {
        $lastId = $request->query('last_id');

        $start = $request->query('start');
        $end   = $request->query('end');

        // Data tabel diambil lewat AJAX (server-side) di method data()
        return view('admin.produk-qr.index', compact('lastId', 'start', 'end'));
    }

    // Server-side DataTables: hanya ambil data per halaman, bukan seluruh tabel
    public function data()
    {
        $query = ProdukQrLog::query()
            ->select('produk_qr_log.*')
            ->withExists('warranties as is_scanned')
            ->orderBy('id', 'desc');

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('checkbox', function ($p) {
                return $p->is_scanned
                    ? '<input type="checkbox" class="form-check-input" disabled title="QR sudah di-scan customer, tidak bisa dihapus">'
                    : '<input type="checkbox" class="form-check-input row-check" value="' . $p->id . '">';
            })
            ->addColumn('qr_label', function ($p) {
                return '<div class="mt-2 small fw-bold">' . e($p->kode_barang) . '</div>';
            })
            ->addColumn('download', function ($p) {
                return '<a href="' . route('admin.produk_qr.svg', $p->id) . '" class="btn btn-outline-primary btn-sm d-block px-2 py-1" style="font-size:11px">Download QR</a><br>'
                    . '<a href="' . route('admin.stiker.download', $p->kode_barang) . '" class="btn btn-outline-primary btn-sm d-block px-2 py-1" style="font-size:11px">Download Stiker</a>';
            })
            ->addColumn('status_badge', function ($p) {
                $html = '<span class="badge bg-success">' . e($p->status ?? 'active') . '</span>';
                if ($p->is_scanned) {
                    $html .= '<br><span class="badge bg-info text-dark mt-1">Sudah di-scan</span>';
                }
                return $html;
            })
            ->addColumn('aksi', function ($p) {
                $html = '<a href="' . route('admin.produk_qr.edit', $p->id) . '" class="btn btn-warning btn-sm">Edit</a> ';
                if ($p->is_scanned) {
                    $html .= '<button class="btn btn-danger btn-sm" disabled title="QR sudah di-scan customer, tidak bisa dihapus">Hapus</button>';
                } else {
                    $html .= '<form action="' . route('admin.produk_qr.destroy', $p->id) . '" method="POST" class="d-inline" onsubmit="return confirm(\'Yakin hapus produk ini?\')">'
                        . csrf_field() . method_field('DELETE')
                        . '<button class="btn btn-danger btn-sm">Hapus</button></form>';
                }
                return $html;
            })
            ->rawColumns(['checkbox', 'qr_label', 'download', 'status_badge', 'aksi'])
            ->toJson();
    }

     public function create()
    {
        return view('admin.produk-qr.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'nama_produk' => 'required|string',
            'warna' => 'required|string',
            'nama_toko' => 'nullable|string|max:255',

        ]);

        // slug dari nama produk
        $slug = Str::upper(
            Str::slug($request->nama_produk, '-')
        );

        $warna = Str::upper($request->warna);


        // hitung urutan
        $count = ProdukQrLog::where('kode_barang', 'like', "{$slug}-{$warna}-%")->count() + 1;

        $kodeBarang = sprintf(
            '%s-%s-%s-%03d',
            $slug,
            $warna,
            $count
        );

        // URL QR
        $qrUrl = url('/warranty/' . $kodeBarang);

        ProdukQrLog::create([
            'kode_barang' => $kodeBarang,
            'nama_produk' => $request->nama_produk,
            'warna' => $warna,
            'nama_toko' => $request->nama_toko,
            'qr' => $qrUrl,
            'status' => 'active',
        ]);
        

        return redirect()->route('admin.produk_qr.index')
            ->with('success', 'Produk berhasil ditambahkan');
    }


    public function edit(ProdukQrLog $produk)
    {
        return view('admin.produk-qr.edit', compact('produk'));
    }


    public function update(Request $request, ProdukQrLog $produk)
    {
        $request->validate([
            'nama_produk' => 'required|string',
            'warna' => 'required|string',
            'nama_toko' => 'nullable|string|max:255',
        ]);


        $produk->update([
            'nama_produk' => $request->nama_produk,
            'warna' =>  Str::upper($request->warna),
            'nama_toko' => $request->nama_toko,
        ]);

        return redirect()->route('admin.produk_qr.index')
            ->with('success', 'Produk berhasil diupdate');
    }
    public function destroy(ProdukQrLog $produk)
    {
        // QR yang sudah di-scan (sudah ada data warranty customer) tidak boleh dihapus
        if ($produk->warranties()->exists()) {
            return redirect()->route('admin.produk_qr.index')
                ->with('error', 'Produk tidak bisa dihapus karena QR sudah di-scan customer.');
        }

        $produk->delete();

        return redirect()->route('admin.produk_qr.index')
            ->with('success', 'Produk berhasil dihapus');
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:produk_qr_log,id',
        ]);

        // hanya produk yang QR-nya BELUM di-scan (belum ada data warranty)
        $produk = ProdukQrLog::whereIn('id', $validated['ids'])
            ->whereDoesntHave('warranties')
            ->get();

        $skipped = count(array_unique($validated['ids'])) - $produk->count();

        // hapus file QR/stiker yang tersimpan
        $paths = $produk->pluck('qr_path')->filter()->all();
        if ($paths) {
            Storage::disk('public')->delete($paths);
        }

        $deleted = $produk->isEmpty()
            ? 0
            : ProdukQrLog::whereIn('id', $produk->pluck('id'))
                ->whereDoesntHave('warranties')
                ->delete();

        $message = "{$deleted} produk berhasil dihapus";
        if ($skipped > 0) {
            $message .= ", {$skipped} produk dilewati karena QR sudah di-scan customer";
        }

        if ($request->expectsJson()) {
            session()->flash('success', $message);
            return response()->json(['success' => true, 'deleted' => $deleted]);
        }

        return redirect()->route('admin.produk_qr.index')->with('success', $message);
    }


    //     /* GENERATE QR CODE */
   public function downloadSvg($id)
    {
        $produk = ProdukQrLog::findOrFail($id);

        // 1️⃣ Generate QR SVG
        $qrSvg = QrCode::format('svg')
            ->size(600)
            ->margin(2)
            ->generate($produk->qr);

        // 2️⃣ Hapus XML declaration & tag <svg>
        $qrSvg = preg_replace('/<\?xml.*?\?>/i', '', $qrSvg);
        $qrSvg = preg_replace('/<svg[^>]*>|<\/svg>/', '', $qrSvg);

        // 3️⃣ Canvas settings
        $canvasWidth  = 1000;
        $canvasHeight = 650;
        $qrSize       = 600;

        $qrX = ($canvasWidth - $qrSize) / 2;
        $qrY = 40;
        $textY = $qrY + $qrSize + 2;

        // 4️⃣ Gabungkan QR + teks
        $svg = '
        <svg xmlns="http://www.w3.org/2000/svg"
            width="'.$canvasWidth.'"
            height="'.$canvasHeight.'"
            viewBox="0 0 '.$canvasWidth.' '.$canvasHeight.'">

            <rect width="100%" height="100%" fill="#fff"/>

            <g transform="translate('.$qrX.','.$qrY.')">
                '.$qrSvg.'
            </g>

            <text x="'.($canvasWidth / 2).'"
                y="'.$textY.'"
                text-anchor="middle"
                font-size="22"
                font-family="Arial"
                fill="#000">
                '.$produk->kode_barang.'
            </text>

        </svg>';

        // 5️⃣ RETURN HARUS PALING AKHIR
        return response($svg)
            ->header('Content-Type', 'image/svg+xml')
            ->header(
                'Content-Disposition',
                'attachment; filename="QR-'.$produk->kode_barang.'.svg"'
            );
    }

    
    public function generateQr($id)
    {
       $produk = ProdukQrLog::findOrFail($id);

        $filename = "stiker-{$produk->kode_barang}.png";
        $path = "qr/" . $filename;

        Storage::disk('public')->makeDirectory('qr');

        $png = QrCode::format('png')
            ->size(250)
            ->margin(1)
            ->generate($produk->qr);

        Storage::disk('public')->put($path, $png);

        $produk->update([
            'qr_path' => $path
        ]);

        return true;
    }


    public function import(Request $request)
        {
            ini_set('memory_limit', '512M');

            set_time_limit(300);

             $lastId = ProdukQrLog::max('id') ?? 0;

            Excel::import(new ProdukQrImport, $request->file('file'));


            $newData = ProdukQrLog::where('id', '>', $lastId)->get();

            foreach ($newData as $item) {
                $this->generateQr($item->id);
            }
            return redirect()
                ->back()
                ->with('success', 'Data berhasil diimport')
                ->with('last_id', $lastId);
                
        }


    public function downloadA4Pdf($start, $end)
{
    $data = ProdukQrLog::whereBetween('id', [$start + 1, $end])
        ->orderBy('id')
        ->get();

    if ($data->isEmpty()) {
        return back()->with('error', 'Data tidak ditemukan.');
    }

    foreach ($data as $item) {

        $filename = "stiker-{$item->kode_barang}.png";
        $path = "qr/" . $filename;

        // 🔥 kalau belum ada file, generate
        if (!Storage::disk('public')->exists($path)) {

            Storage::disk('public')->makeDirectory('qr');

            $png = QrCode::format('png')
                ->size(300)
                ->margin(1)
                ->generate(url('/warranty/' . $item->kode_barang));

            Storage::disk('public')->put($path, $png);

            $item->update([
                'qr_path' => $path
            ]);
        }
    }

   $customPaper = [0, 0, 85.04, 56.69]; // 30mm x 20mm

    $pdf = PDF::loadView('admin.produk-qr.stiker-a4', [
        'stickers' => $data
    ]);

    $pdf->setPaper($customPaper, 'portrait');

    return $pdf->download('STIKER-A4.pdf');
}



public function importBatch(Request $request)
{
    try {

        $rows = $request->input('data');

        if (!$rows || !is_array($rows)) {
            return response()->json([
                'success' => false,
                'error' => 'Data Excel kosong.'
            ]);
        }

        // Ambil ID sebelum import
        $startId = $request->input('start_id');

        if (!$startId) {
            $startId = ProdukQrLog::max('id') ?? 0;
        }

        foreach ($rows as $row) {

            $namaLengkap = strtoupper(trim($row['nama_produk'] ?? ''));

            if (!$namaLengkap) continue;

            // Ambil garansi dari Excel
            $garansiBulan = $row['garansi_bulan'] ?? null;

            // Jika Excel tidak mengisi garansi,
            // gunakan aturan lama
            if ($garansiBulan === null || $garansiBulan === '') {
                $garansiBulan = str_contains($namaLengkap, 'RGB') ? 3 : 6;
            }

            // Validasi garansi
            if (!is_numeric($garansiBulan) || (int) $garansiBulan < 1) {
                throw new \Exception(
                    "Garansi tidak valid untuk produk: {$namaLengkap}"
                );
            }

            $garansiBulan = (int) $garansiBulan;

            // Pisahkan nama produk dan warna
            $parts = explode(' ', $namaLengkap);

            $warna = array_pop($parts);
            $namaProduk = implode(' ', $parts);

            $slug = strtoupper(Str::slug($namaProduk, '-'));

            // Cari nomor kode barang
            $existingNumbers = ProdukQrLog::pluck('kode_barang')
                ->map(function ($kode) {
                    return (int) substr($kode, strrpos($kode, '-') + 1);
                })
                ->filter(fn ($number) => $number > 0)
                ->unique()
                ->sort()
                ->values();

            $count = 1;

            while ($existingNumbers->contains($count)) {
                $count++;
            }

            $kodeBarang = sprintf(
                '%s-%s-%03d',
                $slug,
                $warna,
                $count
            );

            // Simpan produk dan durasi garansi
            $produk = ProdukQrLog::create([
                'kode_barang'   => 'TEMP',
                'nama_produk'   => $namaProduk,
                'warna'         => $warna,
                'garansi_bulan' => $garansiBulan,
                'qr'            => '',
                'status'        => 'active',
            ]);

            // Update kode barang dan URL QR
            $produk->update([
                'kode_barang' => $kodeBarang,
                'qr' => url('/warranty/' . $kodeBarang),
            ]);
        }

        $endId = ProdukQrLog::max('id');

        return response()->json([
            'success' => true,
            'start_id' => $startId,
            'end_id' => $endId
        ]);

    } catch (\Throwable $e) {

        return response()->json([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
}

    public function importFinish( $start, $end)
    {
        

        return redirect()->route('admin.produk_qr.index')->with('success', "Import selesai untuk ID {$start} sampai {$end}");
    }
    
}
