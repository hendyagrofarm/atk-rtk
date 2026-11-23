<?php

namespace App\Support;

use App\Models\Request as Pengajuan;

/**
 * Nomor pengajuan berurutan per hari: PGJ-YYYYMMDD-0001.
 *
 * Harus dipanggil di dalam DB::transaction; baris terakhir dikunci dan kolom
 * request_number unik, sehingga dua pengajuan bersamaan tidak mendapat nomor sama.
 */
class RequestNumber
{
    public static function next(): string
    {
        $date = now()->format('Ymd');

        $lastRequest = Pengajuan::query()
            ->where('request_number', 'like', 'PGJ-' . $date . '-%')
            ->lockForUpdate()
            ->orderByDesc('request_number')
            ->first();

        $nextNumber = $lastRequest
            ? ((int) substr($lastRequest->request_number, -4)) + 1
            : 1;

        return 'PGJ-' . $date . '-' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
}
