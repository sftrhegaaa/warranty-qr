<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;


class Warranty extends Model
{

    use HasFactory;
    protected $table = 'warranties'; // ⬅️ WAJIB (jaga-jaga)


    protected $fillable = [
        'produk_qr_log_id',
        'nama',
        'email',
        'tanggal_lahir',
        'gender',
        'country_code',
        'province',
        'city',
        'district',
        'village',
        'address',
        'state',
        'global_city',
        'nota',
    ];

    public function produk()
    {
    return $this->belongsTo(
            ProdukQrLog::class,
            'produk_qr_log_id',
            'id'
        );    }

    /**
     * Lama garansi (bulan): ambil dari produk, fallback data lama RGB = 3, lainnya 6.
     */
    public function garansiBulan(): int
    {
        $produk = $this->produk;

        if (!$produk) {
            return 6;
        }

        if ($produk->garansi_bulan !== null) {
            return (int) $produk->garansi_bulan;
        }

        $kode = strtoupper($produk->kode_barang ?? '');

        return str_contains($kode, 'RGB') ? 3 : 6;
    }

    public function expiredAt(): ?\Carbon\Carbon
    {
        return $this->created_at?->copy()->addMonths($this->garansiBulan());
    }

    public function isActive(): bool
    {
        $expired = $this->expiredAt();

        return $expired !== null && now()->lte($expired);
    }
}


