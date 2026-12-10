<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR Ambil Barang - {{ $warehouse->name }}</title>
    @include('partials.favicon')

    @vite(['resources/css/app.css', 'resources/js/warehouse-qr.js'])

    <style>
        @page { size: A4; margin: 12mm; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
            .qr-card { break-inside: avoid; box-shadow: none !important; }
        }
        .qr-box svg { width: 100%; height: auto; display: block; }
    </style>
</head>

<body class="min-h-screen bg-slate-100 font-sans text-slate-800 antialiased">
    <div class="no-print border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-4xl flex-wrap items-center justify-between gap-2 px-4 py-3">
            <div>
                <h1 class="text-sm font-bold">QR Ambil Barang &middot; {{ $warehouse->code }} - {{ $warehouse->name }}</h1>
                <p class="text-[11px] text-slate-500">
                    Cetak lalu tempel di gudang. Karyawan scan dengan kamera HP untuk mengajukan barang tanpa login.
                </p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('warehouses.index') }}"
                   class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">
                    Kembali
                </a>
                <button type="button" id="qr-print"
                        class="rounded-md bg-emerald-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-700">
                    Cetak
                </button>
            </div>
        </div>
    </div>

    <main class="mx-auto max-w-4xl px-4 py-6">
        @if (! $warehouse->is_active)
            <p class="no-print mb-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-800">
                Gudang ini nonaktif. QR tidak akan berfungsi sampai gudang diaktifkan kembali.
            </p>
        @endif

        {{-- Link di QR mengikuti alamat yang sedang dibuka admin. --}}
        @if (in_array(request()->getHost(), ['127.0.0.1', 'localhost', '::1'], true))
            <p class="no-print mb-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-800">
                Halaman ini dibuka dari alamat lokal ({{ request()->getSchemeAndHttpHost() }}), sehingga QR tidak bisa dibuka dari HP.
                Buka halaman ini lewat alamat server, lalu cetak.
            </p>
        @endif

        @forelse ($cards as $card)
            <section class="qr-card mx-auto mb-6 max-w-sm rounded-xl border-2 border-slate-800 bg-white p-6 text-center shadow-sm">
                <p class="text-[11px] font-semibold uppercase tracking-widest text-emerald-700">Ambil Barang ATK / RTK</p>
                <h2 class="mt-1 text-lg font-bold leading-tight">{{ $warehouse->name }}</h2>
                <p class="text-xs text-slate-600">{{ $card['entity']->name }}</p>

                <div class="qr-box mx-auto my-4 w-60" data-qr-url="{{ $card['url'] }}"></div>

                <ol class="mx-auto max-w-[16rem] list-decimal space-y-0.5 pl-5 text-left text-[11px] text-slate-700">
                    <li>Scan QR dengan kamera HP</li>
                    <li>Isi nama &amp; divisi, pilih barang</li>
                    <li>Kirim, lalu tunggu persetujuan admin</li>
                </ol>

                <p class="mt-3 break-all text-[9px] text-slate-400">{{ $card['url'] }}</p>
            </section>
        @empty
            <p class="rounded-md border border-slate-200 bg-white px-4 py-8 text-center text-[11px] text-slate-500">
                Belum ada perusahaan aktif untuk dibuatkan QR.
            </p>
        @endforelse
    </main>
</body>
</html>
