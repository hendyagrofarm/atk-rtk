<?php

namespace App\Support;

use App\Models\ItemStock;
use App\Models\Request as Pengajuan;
use App\Models\RequestDetail;

/**
 * Pembuatan pengajuan barang dari stok (status pending).
 *
 * Dipakai oleh form staff, halaman scan barcode, dan halaman tanpa login agar
 * semuanya mencatat data yang sama. Harus dipanggil di dalam DB::transaction.
 *
 * Jumlah pengajuan tidak dibatasi stok lokasi: barang kosong atau tanpa baris
 * stok tetap boleh diajukan. Stok saat pengajuan dicatat untuk laporan KPI,
 * dan approver hanya dapat menyetujui sebesar stok tersedia.
 */
class StockRequest
{
    /**
     * @param  array<string, mixed>  $attributes  entity_id, warehouse_id, dan kolom pengajuan lain
     * @param  array<int, array{item_id:int|string, quantity:int|string, note?:string|null}>  $items
     */
    public static function create(array $attributes, array $items): Pengajuan
    {
        $pengajuan = Pengajuan::create(array_merge([
            'request_number' => RequestNumber::next(),
            'request_date' => now()->toDateString(),
            'request_type' => 'stock',
            'approver_id' => null,
            'status' => 'pending',
            'estimated_total' => null,
            'approver_note' => null,
            'approved_at' => null,
        ], $attributes));

        foreach ($items as $item) {
            $stockAtRequest = (int) ItemStock::query()
                ->where('entity_id', $pengajuan->entity_id)
                ->where('warehouse_id', $pengajuan->warehouse_id)
                ->where('item_id', $item['item_id'])
                ->value('current_stock');

            RequestDetail::create([
                'request_id' => $pengajuan->id,
                'item_id' => $item['item_id'],
                'custom_item_name' => null,
                'custom_category' => null,
                'specification' => null,
                'quantity' => $item['quantity'],
                'stock_at_request' => $stockAtRequest,
                'shortage_quantity' => max(0, (int) $item['quantity'] - $stockAtRequest),
                'approved_quantity' => 0,
                'unit' => null,
                'estimated_price' => null,
                'product_url' => null,
                'note' => $item['note'] ?? null,
            ]);
        }

        return $pengajuan;
    }
}
