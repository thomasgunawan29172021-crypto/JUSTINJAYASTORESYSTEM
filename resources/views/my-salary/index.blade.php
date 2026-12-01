@extends('layouts.app')

@section('title', 'Gaji Saya')

@php
    $month = fn ($period) => \Illuminate\Support\Carbon::createFromFormat('Y-m', $period)->locale('id')->translatedFormat('F Y');
    $rp = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.');
@endphp

@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <section class="overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-800 via-emerald-700 to-slate-900 p-6 text-white shadow-xl sm:p-8">
        <p class="text-xs font-extrabold uppercase tracking-[.2em] text-emerald-200">Keuangan pribadi</p>
        <div class="mt-2 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div><h1 class="text-3xl font-black">Gaji Saya</h1><p class="mt-2 max-w-2xl text-sm text-emerald-50/90">Lihat rincian gaji yang sudah diterbitkan, riwayat bulan sebelumnya, dan simpan slip sebagai PDF.</p></div>
            @if($unreadCount > 0)<span class="w-fit rounded-full bg-amber-300 px-3 py-1.5 text-xs font-extrabold text-amber-950">{{ $unreadCount }} rincian baru</span>@endif
        </div>
    </section>

    @unless($expectedPublished)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-900">
            <p class="font-extrabold">Gaji {{ $month($expectedPeriod) }} belum diterbitkan</p>
            <p class="mt-1 text-sm text-amber-700">Rincian akan muncul setelah perhitungan selesai dan CEO menekan “Selesai Gajian”.</p>
        </div>
    @endunless

    <section>
        <div class="mb-3"><h2 class="text-xl font-extrabold text-slate-900">Riwayat gaji</h2><p class="text-sm text-slate-500">Hanya slip final yang telah diterbitkan untuk akun Anda.</p></div>
        <div class="grid gap-4 md:grid-cols-2">
            @forelse($publications as $publication)
                @php
                    $calculation = $publication->payload['calculation'] ?? [];
                @endphp
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                    <div class="flex items-start justify-between gap-3">
                        <div><p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Slip gaji</p><h3 class="mt-1 text-xl font-black text-slate-900">{{ $month($publication->period) }}</h3><p class="mt-1 text-sm font-semibold text-slate-500">{{ $publication->employee_name }}</p></div>
                        @if($publication->revision > 1)<span class="rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-extrabold text-amber-800">Revisi {{ $publication->revision }}</span>@else<span class="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-extrabold text-emerald-800">Final</span>@endif
                    </div>
                    <div class="my-4 border-y border-slate-100 py-4"><p class="text-xs text-slate-500">Gaji bersih diterima</p><p class="mt-1 text-2xl font-black {{ ($calculation['net'] ?? 0) < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $rp($calculation['net'] ?? 0) }}</p></div>
                    <p class="text-xs text-slate-500">Diterbitkan {{ $publication->published_at->locale('id')->translatedFormat('d F Y, H:i') }}</p>
                    <div class="mt-4 flex flex-wrap gap-2"><a href="{{ route('my-salary.show', $publication) }}" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-600">Lihat rincian</a><a href="{{ route('my-salary.print', $publication) }}" target="_blank" rel="noopener" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">Cetak / PDF</a></div>
                </article>
            @empty
                <div class="md:col-span-2 rounded-2xl border-2 border-dashed border-slate-300 bg-white p-10 text-center"><p class="text-lg font-extrabold text-slate-700">Belum ada slip gaji</p><p class="mt-1 text-sm text-slate-500">Riwayat akan muncul setelah payroll pertama diselesaikan.</p></div>
            @endforelse
        </div>
        <div class="mt-5">{{ $publications->links() }}</div>
    </section>
</div>
@endsection
