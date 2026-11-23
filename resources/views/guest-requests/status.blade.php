@extends('guest-requests.layout')

@section('title', 'Cek Status Pengajuan')

@section('content')
    @php
        $statusStyles = [
            'pending' => ['Menunggu persetujuan', 'bg-amber-50 text-amber-700 border-amber-200'],
            'approved' => ['Disetujui - silakan ambil di gudang', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
            'rejected' => ['Ditolak', 'bg-red-50 text-red-700 border-red-200'],
        ];
    @endphp

    <div class="mx-auto max-w-xl space-y-3">
        <div class="overflow-hidden rounded-md border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-4 py-3">
                <h1 class="text-sm font-bold text-slate-800">Cek Status Pengajuan</h1>
                <p class="text-[11px] text-slate-500">Masukkan nomor pengajuan yang Anda terima setelah mengirim.</p>
            </div>

            <form method="GET" action="{{ route('guest-requests.status') }}" class="flex gap-2 px-4 py-4">
                <input type="text" name="number" value="{{ $number }}" required maxlength="40"
                       placeholder="PGJ-20261123-0001"
                       class="block w-full rounded-md border-slate-300 px-3 py-1.5 font-mono text-xs">
                <button type="submit" class="shrink-0 rounded-md bg-emerald-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-700">
                    Cek
                </button>
            </form>
        </div>

        @if ($number !== '' && ! $pengajuan)
            <div class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-[11px] text-red-700">
                Pengajuan dengan nomor "{{ $number }}" tidak ditemukan.
            </div>
        @endif

        @if ($pengajuan)
            @php
                [$label, $style] = $statusStyles[$pengajuan->status] ?? [ucfirst($pengajuan->status), 'bg-slate-50 text-slate-700 border-slate-200'];
            @endphp

            <div class="overflow-hidden rounded-md border border-slate-200 bg-white shadow-sm">
                <div class="space-y-2 border-b border-slate-200 px-4 py-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-mono text-sm font-bold text-slate-800">{{ $pengajuan->request_number }}</p>
                        <span class="rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $style }}">{{ $label }}</span>
                    </div>
                    <p class="text-[11px] text-slate-500">
                        {{ $pengajuan->request_date?->format('d/m/Y') }} &middot; {{ $pengajuan->warehouse?->name ?? '-' }}
                    </p>
                    @if ($pengajuan->status === 'rejected' && $pengajuan->rejection_reason_label)
                        <p class="text-[11px] text-red-700">Alasan: {{ $pengajuan->rejection_reason_label }}</p>
                    @endif
                </div>

                <table class="w-full text-left text-[11px]">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Barang</th>
                            <th class="px-4 py-2 text-right font-semibold">Diminta</th>
                            <th class="px-4 py-2 text-right font-semibold">Disetujui</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($pengajuan->details as $detail)
                            <tr>
                                <td class="px-4 py-2">{{ $detail->item?->name ?? '-' }}</td>
                                <td class="px-4 py-2 text-right">{{ $detail->quantity }}</td>
                                <td class="px-4 py-2 text-right">{{ $pengajuan->status === 'pending' ? '-' : $detail->approved_quantity }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
