{{-- Nama pengaju; pengajuan tanpa login diberi label agar admin memverifikasi identitas. --}}
{{ $request->requester_name }}
@if ($request->is_guest)
    <span class="ml-1 inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-amber-800"
          title="Diajukan dari halaman Ambil Barang tanpa login. Verifikasi identitas pengaju saat ACC dan penyerahan barang.">
        Tanpa Login
    </span>
    @if (! empty($withDepartment) && $request->department)
        <span class="block text-[10px] font-normal text-slate-500">{{ $request->department }}</span>
    @endif
@endif
