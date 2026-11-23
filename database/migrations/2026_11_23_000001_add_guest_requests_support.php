<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan tanpa login (halaman publik "Ambil Barang").
 *
 * - user_id boleh kosong: pengaju tidak punya akun.
 * - Nama pengaju disimpan di pic_name, divisi di department (kolom yang sudah ada).
 * - is_guest menandai pengajuan ini agar admin memverifikasi identitas saat ACC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->boolean('is_guest')->default(false)->after('request_type');
        });
    }

    public function down(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->dropColumn('is_guest');
        });

        // user_id tidak dikembalikan menjadi wajib: pengajuan tamu yang sudah ada
        // tidak memiliki user dan akan gagal bila kolom dibuat NOT NULL.
    }
};
