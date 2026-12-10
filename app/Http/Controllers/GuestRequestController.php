<?php

namespace App\Http\Controllers;

use App\Models\Entity;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\Request as Pengajuan;
use App\Models\Warehouse;
use App\Support\StockRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Halaman publik "Ambil Barang": pengajuan dari stok tanpa login.
 *
 * - Karyawan mengisi nama dan divisi sendiri (tidak dicocokkan ke akun),
 *   lalu scan/ketik kode barang.
 * - Pengajuan tersimpan berstatus pending dengan is_guest = true. Admin/approver
 *   memverifikasi identitas pengaju saat ACC dan saat menyerahkan barang.
 * - Jumlah stok persis tidak ditampilkan ke publik; hanya tersedia/kosong.
 * - Pengaman: batas kirim per IP (route throttle) dan field jebakan anti-bot.
 */
class GuestRequestController extends Controller
{
    /** Nama field jebakan; manusia tidak melihatnya, bot biasanya mengisinya. */
    public const HONEYPOT = 'website';

    /**
     * Halaman Ambil Barang. Bila dibuka dari QR gudang (?entitas=KODE&gudang=KODE),
     * perusahaan dan gudang langsung terpilih dan daftar barang tersedia tampil.
     */
    public function create(Request $request)
    {
        $entities = Entity::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);
        $warehouses = Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);

        $presetEntity = $entities->firstWhere('code', (string) $request->query('entitas'));
        $presetWarehouse = $warehouses->firstWhere('code', (string) $request->query('gudang'));

        $oldItems = collect(old('items', []))
            ->filter(fn ($row) => is_array($row) && filled($row['item_id'] ?? null));

        $items = Item::query()
            ->where('is_active', true)
            ->whereIn('id', $oldItems->pluck('item_id')->all())
            ->get()
            ->keyBy('id');

        $cart = $oldItems
            ->map(function (array $row) use ($items) {
                $item = $items->get((int) $row['item_id']);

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

        return view('guest-requests.create', compact('entities', 'warehouses', 'cart', 'presetEntity', 'presetWarehouse'));
    }

    /**
     * Barang aktif yang stoknya ada di lokasi. Jumlah stok tidak dikirim ke publik.
     */
    public function items(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'entity_id' => ['required', 'integer', Rule::exists('entities', 'id')->where('is_active', true)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
        ]);

        $items = Item::query()
            ->with('category:id,name')
            ->where('is_active', true)
            ->whereHas('itemStocks', fn ($stock) => $stock
                ->where('entity_id', $validated['entity_id'])
                ->where('warehouse_id', $validated['warehouse_id'])
                ->where('current_stock', '>', 0))
            ->orderBy('name')
            ->get(['id', 'category_id', 'code', 'name', 'unit'])
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'code' => $item->code,
                'name' => $item->name,
                'unit' => $item->unit,
                'category' => $item->category?->name,
            ]);

        return response()->json(['items' => $items]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'entity_id' => ['required', 'integer', Rule::exists('entities', 'id')->where('is_active', true)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
        ]);

        $code = trim($validated['code']);

        $item = Item::query()->where('is_active', true)->where('code', $code)->first();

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
            'stock' => null,
            'available' => $stock > 0,
        ]);
    }

    public function store(Request $request)
    {
        // Bot yang mengisi field jebakan dianggap berhasil tanpa menyimpan apa pun.
        if (filled($request->input(self::HONEYPOT))) {
            return redirect()->route('guest-requests.create');
        }

        $validated = $request->validate([
            'guest_name' => ['required', 'string', 'min:3', 'max:100'],
            'department' => ['required', 'string', 'max:150'],
            'entity_id' => ['required', 'integer', Rule::exists('entities', 'id')->where('is_active', true)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.item_id' => ['required', 'integer', Rule::exists('items', 'id')->where('is_active', true), 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ], [
            'guest_name.required' => 'Nama wajib diisi.',
            'guest_name.min' => 'Nama minimal 3 huruf.',
            'department.required' => 'Divisi / bagian wajib diisi.',
            'entity_id.required' => 'Entitas wajib dipilih.',
            'entity_id.exists' => 'Entitas tidak valid atau sudah nonaktif.',
            'warehouse_id.required' => 'Gudang wajib dipilih.',
            'warehouse_id.exists' => 'Gudang tidak valid atau sudah nonaktif.',
            'items.required' => 'Scan minimal satu barang.',
            'items.min' => 'Scan minimal satu barang.',
            'items.max' => 'Maksimal 30 jenis barang per pengajuan.',
            'items.*.item_id.exists' => 'Barang tidak ditemukan atau sudah nonaktif.',
            'items.*.item_id.distinct' => 'Barang tidak boleh dipilih lebih dari satu kali.',
            'items.*.quantity.min' => 'Jumlah diminta minimal 1.',
            'items.*.quantity.max' => 'Jumlah diminta maksimal 1000.',
        ]);

        // Jumlah tidak boleh melebihi stok lokasi. Pesan sengaja tidak menyebut angka stok.
        $stocks = ItemStock::query()
            ->where('entity_id', $validated['entity_id'])
            ->where('warehouse_id', $validated['warehouse_id'])
            ->whereIn('item_id', collect($validated['items'])->pluck('item_id'))
            ->pluck('current_stock', 'item_id');

        $itemNames = Item::query()
            ->whereIn('id', collect($validated['items'])->pluck('item_id'))
            ->pluck('name', 'id');

        $stockErrors = [];

        foreach ($validated['items'] as $index => $row) {
            $available = (int) ($stocks[$row['item_id']] ?? 0);
            $name = $itemNames[$row['item_id']] ?? 'Barang';

            if ($available <= 0) {
                $stockErrors["items.$index.quantity"] = "\"$name\" sedang kosong di gudang ini.";
            } elseif ((int) $row['quantity'] > $available) {
                $stockErrors["items.$index.quantity"] = "Jumlah \"$name\" melebihi stok yang tersedia. Kurangi jumlahnya.";
            }
        }

        if ($stockErrors) {
            throw ValidationException::withMessages($stockErrors);
        }

        try {
            $pengajuan = DB::transaction(fn () => StockRequest::create([
                'user_id' => null,
                'is_guest' => true,
                'pic_name' => trim($validated['guest_name']),
                'department' => trim($validated['department']),
                'entity_id' => $validated['entity_id'],
                'warehouse_id' => $validated['warehouse_id'],
                'note' => $validated['note'] ?? null,
            ], $validated['items']));
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Pengajuan gagal dikirim. Silakan coba kembali.');
        }

        // Kembali ke lokasi yang sama agar karyawan berikutnya tidak perlu scan QR ulang.
        $pengajuan->loadMissing(['entity:id,code', 'warehouse:id,code']);

        return redirect()
            ->route('guest-requests.create', [
                'entitas' => $pengajuan->entity?->code,
                'gudang' => $pengajuan->warehouse?->code,
            ])
            ->with('submitted_number', $pengajuan->request_number);
    }

    /**
     * Cek status pengajuan tamu dengan nomor pengajuan.
     */
    public function status(Request $request)
    {
        $number = trim((string) $request->query('number', ''));
        $pengajuan = null;

        if ($number !== '') {
            $pengajuan = Pengajuan::query()
                ->with(['details.item', 'warehouse'])
                ->where('is_guest', true)
                ->where('request_number', $number)
                ->first();
        }

        return view('guest-requests.status', compact('number', 'pengajuan'));
    }
}
