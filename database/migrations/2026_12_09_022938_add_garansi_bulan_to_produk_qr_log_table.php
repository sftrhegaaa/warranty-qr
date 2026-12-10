<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('produk_qr_log', function (Blueprint $table) {
            $table->unsignedInteger('garansi_bulan')
                ->nullable()
                ->after('warna');
        });
    }

    public function down(): void
    {
        Schema::table('produk_qr_log', function (Blueprint $table) {
            $table->dropColumn('garansi_bulan');
        });
    }
};
