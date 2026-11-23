<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h1 class="text-sm font-semibold text-white">
                    Scan Barcode Barang
                </h1>

                <p class="text-[10px] text-white/80">
                    Scan barcode barang, lalu kirim sebagai pengajuan dari stok.
                </p>
            </div>

            <a href="{{ route('staff.requests.index') }}"
               class="rounded-md border border-white/30 bg-white/10 px-3 py-1.5 text-[11px] font-semibold text-white">
                Kembali
            </a>
        </div>
    </x-slot>

    <script type="application/json" id="scan-config">
        {!! json_encode([
            'lookupUrl' => route('staff.requests.scan.lookup'),
            'cart' => $cart,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
    </script>

    <div id="scan-request" class="space-y-3">
        @if (session('error'))
            <div class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[11px] text-red-700">
                {{ session('error') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-red-700">
                <ul class="list-inside list-disc text-[11px]">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('staff.requests.store') }}" method="POST" class="space-y-3">
            @csrf

            <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                {{-- Lokasi dan kamera --}}
                <div class="overflow-hidden rounded-md border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-200 px-4 py-3">
                        <h2 class="text-sm font-bold text-slate-800">1. Lokasi & Scan</h2>
                        <p class="text-[11px] text-slate-500">Pilih gudang sumber, lalu scan barcode pada barang atau rak.</p>
                    </div>

                    <div class="space-y-3 px-4 py-4">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label for="entity_id" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Entitas *</label>
                                <select name="entity_id" id="entity_id" required
                                        class="block w-full rounded-md border-slate-300 px-3 py-1.5 text-xs">
                                    <option value="">-- Pilih Entitas --</option>
                                    @foreach ($entities as $entity)
                                        <option value="{{ $entity->id }}"
                                                @selected((string) old('entity_id', $user->entity_id) === (string) $entity->id)>
                                            {{ $entity->code }} - {{ $entity->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="warehouse_id" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Gudang Sumber *</label>
                                <select name="warehouse_id" id="warehouse_id" required
                                        class="block w-full rounded-md border-slate-300 px-3 py-1.5 text-xs">
                                    <option value="">-- Pilih Gudang --</option>
                                    @foreach ($warehouses as $warehouse)
                                        <option value="{{ $warehouse->id }}"
                                                @selected((string) old('warehouse_id', $user->warehouse_id) === (string) $warehouse->id)>
                                            {{ $warehouse->code }} - {{ $warehouse->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div id="scan-insecure" class="hidden rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-800">
                            Kamera hanya bisa dipakai bila aplikasi dibuka lewat HTTPS (atau localhost).
                            Gunakan kolom kode manual di bawah sebagai gantinya.
                        </div>

                        <div id="scan-reader" class="hidden overflow-hidden rounded-md border border-slate-200 bg-black"></div>

                        <div class="flex flex-wrap gap-2">
                            <button type="button" id="scan-start"
                                    class="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-3 py-2 text-[11px] font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2M7 8v8M10.5 8v8M14 8v8M17 8v8"/>
                                </svg>
                                Mulai Scan Kamera
                            </button>

                            <button type="button" id="scan-stop"
                                    class="hidden rounded-md border border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">
                                Hentikan Kamera
                            </button>
                        </div>

                        <div>
                            <label for="scan-manual-code" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Atau ketik kode barang</label>
                            <div class="flex gap-2">
                                <input type="text" id="scan-manual-code" autocomplete="off"
                                       placeholder="Contoh: BRG-001"
                                       class="block w-full rounded-md border-slate-300 px-3 py-1.5 text-xs">
                                <button type="button" id="scan-manual-add"
                                        class="shrink-0 rounded-md bg-sky-700 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-sky-800">
                                    Tambah
                                </button>
                            </div>
                        </div>

                        <div id="scan-status" class="hidden" role="status" aria-live="polite"></div>
                    </div>
                </div>

                {{-- Keranjang --}}
                <div class="overflow-hidden rounded-md border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                        <div>
                            <h2 class="text-sm font-bold text-slate-800">2. Barang yang Diambil</h2>
                            <p class="text-[11px] text-slate-500">Scan ulang barang yang sama untuk menambah jumlah.</p>
                        </div>
                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-700">
                            <span id="scan-cart-count">0</span> barang
                        </span>
                    </div>

                    <div id="scan-cart-empty" class="px-4 py-8 text-center text-[11px] text-slate-500">
                        Belum ada barang. Scan barcode untuk menambahkan.
                    </div>

                    <div id="scan-cart"></div>

                    <div class="space-y-3 border-t border-slate-200 px-4 py-4">
                        <div>
                            <label for="note" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Catatan Pengajuan</label>
                            <textarea name="note" id="note" rows="2" maxlength="1000"
                                      class="block w-full rounded-md border-slate-300 px-3 py-1.5 text-xs"
                                      placeholder="Kebutuhan operasional">{{ old('note') }}</textarea>
                        </div>

                        <p class="text-[10px] text-slate-500">
                            Pengajuan akan berstatus <strong>menunggu persetujuan</strong>. Stok berkurang setelah disetujui.
                        </p>

                        <button type="submit" id="scan-submit" disabled
                                class="w-full rounded-md bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">
                            Kirim Pengajuan
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @vite('resources/js/barcode-scanner.js')
</x-app-layout>
