<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Pengajuan barang dari stok dengan scan barcode (kamera HP/laptop).
 *
 * Isi barcode = kode barang (items.code). Hasil scan dikumpulkan di keranjang,
 * lalu dikirim ke staff.requests.store sehingga menjadi pengajuan stok biasa
 * berstatus pending. Stok baru berkurang setelah pengajuan disetujui.
 */
class ScanRequestController extends Controller
{
    public function create()
    {
        $user = Auth::user();
        $isSuperAdmin = $user->isSuperAdmin();

        $entities = Entity::query()
            ->where('is_active', true)
            ->when(! $isSuperAdmin, fn ($query) => $query->whereIn('id', $user->allowedEntityIds()))
            ->orderBy('code')
            ->get();

        $warehouses = Warehouse::query()
            ->where('is_active', true)
            ->when(! $isSuperAdmin, fn ($query) => $query->whereIn('id', $user->allowedWarehouseIds()))
            ->orderBy('name')
            ->get();

        // Pulihkan keranjang bila form dikembalikan karena error validasi.
        $oldItems = collect(old('items', []))
            ->filter(fn ($row) => is_array($row) && filled($row['item_id'] ?? null));

        $oldCart = Item::query()
            ->whereIn('id', $oldItems->pluck('item_id')->all())
            ->get()
            ->keyBy('id');

        $cart = $oldItems
            ->map(function (array $row) use ($oldCart) {
                $item = $oldCart->get((int) $row['item_id']);

                return $item ? [
                    'id' => $item->id,
                    'code' => $item->code,
                    'name' => $item->name,
                    'unit' => $item->unit,
                    'stock' => null,
                    'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
                    'note' => (string) ($row['note'] ?? ''),
                ] : null;
            })
            ->filter()
            ->values();

        return view('staff.requests.scan', compact('entities', 'warehouses', 'user', 'cart'));
    }

    /**
     * Cari barang aktif berdasarkan kode hasil scan, beserta stok di lokasi.
     */
    public function lookup(Request $request): JsonResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'entity_id' => ['required', 'integer', Rule::exists('entities', 'id')->where('is_active', true)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
        ]);

        if (! $user->isSuperAdmin() && ! $user->canAccessLocation($validated['entity_id'], $validated['warehouse_id'])) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke kombinasi entitas dan gudang tersebut.',
            ], 403);
        }

        $code = trim($validated['code']);

        $item = Item::query()
            ->with('category')
            ->where('is_active', true)
            ->where('code', $code)
            ->first();

        if (! $item) {
            return response()->json([
                'message' => 'Barang dengan kode "' . $code . '" tidak ditemukan atau sudah nonaktif.',
            ], 404);
        }

        $stock = (int) ItemStock::query()
            ->where('entity_id', $validated['entity_id'])
            ->where('warehouse_id', $validated['warehouse_id'])
            ->where('item_id', $item->id)
            ->value('current_stock');

        return response()->json([
            'id' => $item->id,
            'code' => $item->code,
            'name' => $item->name,
            'unit' => $item->unit,
            'category' => $item->category?->name,
            'stock' => $stock,
        ]);
    }
}
