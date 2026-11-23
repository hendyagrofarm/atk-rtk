@extends('guest-requests.layout')

@section('title', 'Ambil Barang')

@section('content')
    <script type="application/json" id="scan-config">
        {!! json_encode([
            'lookupUrl' => route('guest-requests.lookup'),
            'cart' => $cart,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
    </script>

    <div id="scan-request" class="space-y-3">
        @if (session('submitted_number'))
            <div class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-800">
                <p class="text-xs font-bold">Pengajuan terkirim.</p>
                <p class="mt-1 text-[11px]">
                    Nomor pengajuan Anda:
                    <span class="rounded bg-white px-1.5 py-0.5 font-mono text-sm font-bold">{{ session('submitted_number') }}</span>
                </p>
                <p class="mt-1 text-[11px]">
                    Catat atau foto nomor ini, lalu tunjukkan ke admin gudang saat mengambil barang.
                    Barang bisa diambil setelah pengajuan disetujui.
                </p>
                <a href="{{ route('guest-requests.status', ['number' => session('submitted_number')]) }}"
                   class="mt-2 inline-block text-[11px] font-semibold text-emerald-700 underline">
                    Cek status pengajuan ini
                </a>
            </div>
        @endif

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

        <form action="{{ route('guest-requests.store') }}" method="POST" class="space-y-3">
            @csrf

            {{-- Field jebakan anti-bot: disembunyikan dari manusia. --}}
            <div class="hidden" aria-hidden="true">
                <label for="{{ \App\Http\Controllers\GuestRequestController::HONEYPOT }}">Jangan diisi</label>
                <input type="text" name="{{ \App\Http\Controllers\GuestRequestController::HONEYPOT }}"
                       id="{{ \App\Http\Controllers\GuestRequestController::HONEYPOT }}" tabindex="-1" autocomplete="off">
            </div>

            <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                <div class="space-y-3">
                    {{-- Identitas --}}
                    <div class="overflow-hidden rounded-md border border-slate-200 bg-white shadow-sm">
                        <div class="border-b border-slate-200 px-4 py-3">
                            <h2 class="text-sm font-bold text-slate-800">1. Data Pengaju</h2>
                            <p class="text-[11px] text-slate-500">Isi sesuai identitas Anda. Admin akan mencocokkan saat penyerahan barang.</p>
                        </div>

                        <div class="grid grid-cols-1 gap-3 px-4 py-4 sm:grid-cols-2">
                            <div>
                                <label for="guest_name" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Nama Lengkap *</label>
                                <input type="text" name="guest_name" id="guest_name" value="{{ old('guest_name') }}"
                                       required minlength="3" maxlength="100" autocomplete="name"
                                       class="block w-full rounded-md border-slate-300 px-3 py-1.5 text-xs">
                            </div>

                            <div>
                                <label for="department" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Divisi / Bagian *</label>
                                <input type="text" name="department" id="department" value="{{ old('department') }}"
                                       required maxlength="150" placeholder="Contoh: Produksi"
                                       class="block w-full rounded-md border-slate-300 px-3 py-1.5 text-xs">
                            </div>

                            <div>
                                <label for="entity_id" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Perusahaan *</label>
                                <select name="entity_id" id="entity_id" required
                                        class="block w-full rounded-md border-slate-300 px-3 py-1.5 text-xs">
                                    <option value="">-- Pilih --</option>
                                    @foreach ($entities as $entity)
                                        <option value="{{ $entity->id }}" @selected((string) old('entity_id') === (string) $entity->id)>
                                            {{ $entity->code }} - {{ $entity->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="warehouse_id" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Gudang *</label>
                                <select name="warehouse_id" id="warehouse_id" required
                                        class="block w-full rounded-md border-slate-300 px-3 py-1.5 text-xs">
                                    <option value="">-- Pilih --</option>
                                    @foreach ($warehouses as $warehouse)
                                        <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>
                                            {{ $warehouse->code }} - {{ $warehouse->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    {{-- Scan --}}
                    <div class="overflow-hidden rounded-md border border-slate-200 bg-white shadow-sm">
                        <div class="border-b border-slate-200 px-4 py-3">
                            <h2 class="text-sm font-bold text-slate-800">2. Scan Barang</h2>
                            <p class="text-[11px] text-slate-500">Scan barcode pada barang atau rak, atau ketik kodenya.</p>
                        </div>

                        <div class="space-y-3 px-4 py-4">
                            <div id="scan-insecure" class="hidden rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-800">
                                Kamera hanya bisa dipakai bila halaman dibuka lewat HTTPS. Gunakan kolom kode di bawah.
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
                                    <input type="text" id="scan-manual-code" autocomplete="off" placeholder="Contoh: BRG-001"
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
                </div>

                {{-- Keranjang --}}
                <div class="h-fit overflow-hidden rounded-md border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                        <div>
                            <h2 class="text-sm font-bold text-slate-800">3. Barang yang Diambil</h2>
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
                            <label for="note" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Keperluan</label>
                            <textarea name="note" id="note" rows="2" maxlength="1000"
                                      class="block w-full rounded-md border-slate-300 px-3 py-1.5 text-xs"
                                      placeholder="Untuk apa barang ini digunakan">{{ old('note') }}</textarea>
                        </div>

                        <p class="text-[10px] text-slate-500">
                            Pengajuan akan <strong>menunggu persetujuan admin</strong>. Stok berkurang dan barang dapat diambil setelah disetujui.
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
@endsection

@push('scripts')
    @vite('resources/js/barcode-scanner.js')
@endpush
