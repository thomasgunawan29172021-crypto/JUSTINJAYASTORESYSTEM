@extends('layouts.app')

@section('title', 'Rincian Gaji Saya')

@php
    $payload = $publication->payload;
    $entry = $payload['entry'] ?? [];
    $calc = $payload['calculation'] ?? [];
    $rp = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.');
    $month = \Illuminate\Support\Carbon::createFromFormat('Y-m', $publication->period)->locale('id')->translatedFormat('F Y');
@endphp

@section('content')
<div data-salary-scope class="mx-auto max-w-3xl space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0"><a href="{{ route('my-salary.index') }}" class="text-sm font-bold text-emerald-700">← Kembali ke riwayat</a><h1 class="mt-2 text-xl font-black text-slate-900 sm:text-2xl">Rincian Gaji {{ $month }}</h1><p class="text-sm text-slate-500">Diterbitkan {{ $publication->published_at->locale('id')->translatedFormat('d F Y, H:i') }} · {{ $publication->revision > 1 ? 'Revisi '.$publication->revision : 'Final' }}</p></div>
        <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
            <button type="button" data-salary-toggle class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 shadow-sm transition hover:border-emerald-400 hover:text-emerald-700">
                <span data-salary-icon-hidden><svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 4.2A10.5 10.5 0 0112 4c5 0 9 5 9 8a10.8 10.8 0 01-2 3.4M6.6 6.6C4.4 8 3 10.2 3 12c0 3 4 8 9 8a9.8 9.8 0 004.1-.9"/></svg></span>
                <span data-salary-icon-visible class="hidden"><svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></span>
                <span data-salary-toggle-label>Tampilkan nominal</span>
            </button>
            <button type="button" data-salary-toggle-net class="inline-flex items-center justify-center rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-2.5 text-sm font-bold text-emerald-800 shadow-sm transition hover:bg-emerald-100"><span data-salary-net-label>Tampilkan gaji bersih</span></button>
            <a href="{{ route('my-salary.print', $publication) }}" target="_blank" rel="noopener" class="col-span-2 inline-flex items-center justify-center rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white sm:col-span-1">Cetak / Simpan PDF</a>
        </div>
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="border-b border-slate-200 bg-slate-50 px-4 py-4 sm:px-5"><p class="text-xs font-bold uppercase text-slate-500">{{ $payload['store_name'] ?? 'Justin Jaya Store' }}</p><h2 class="mt-1 break-words text-xl font-extrabold text-slate-900">{{ $publication->employee_name }}</h2></header>
        <div class="p-4 sm:p-6">
            <div class="space-y-3 text-sm">
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3"><span class="text-slate-600">Gaji pokok</span><b data-salary-value data-salary-real="{{ $rp($entry['base_salary'] ?? 0) }}" data-salary-mask="Rp ••••••••" class="whitespace-nowrap text-right">Rp ••••••••</b></div>
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3"><span class="text-slate-600">Kerajinan @if($calc['diligence_forfeited'] ?? false)<small class="font-bold text-amber-600">(hangus, off melebihi jatah)</small>@endif</span><b data-salary-value data-salary-real="+ {{ $rp($calc['diligence_received'] ?? 0) }}" data-salary-mask="+ Rp ••••••••" class="whitespace-nowrap text-right text-emerald-700">+ Rp ••••••••</b></div>
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3"><span class="text-slate-600">Uang lembur</span><b data-salary-value data-salary-real="+ {{ $rp($entry['overtime_pay'] ?? 0) }}" data-salary-mask="+ Rp ••••••••" class="whitespace-nowrap text-right text-emerald-700">+ Rp ••••••••</b></div>
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3"><span class="text-slate-600">Insentif / bonus</span><b data-salary-value data-salary-real="+ {{ $rp($entry['incentive_pay'] ?? 0) }}" data-salary-mask="+ Rp ••••••••" class="whitespace-nowrap text-right text-emerald-700">+ Rp ••••••••</b></div>
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3"><span class="text-slate-600">Potongan off ({{ $calc['off_excess'] ?? 0 }} × <span data-salary-value data-salary-real="{{ $rp($calc['off_rate'] ?? 0) }}" data-salary-mask="Rp •••">Rp •••</span>)</span><b data-salary-value data-salary-real="− {{ $rp($calc['off_deduction'] ?? 0) }}" data-salary-mask="− Rp ••••••••" class="whitespace-nowrap text-right text-rose-600">− Rp ••••••••</b></div>
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3 border-t border-dashed border-slate-300 pt-3 text-base"><strong>Gaji yang harus dibayar</strong><strong data-salary-value data-salary-real="{{ $rp($calc['payable'] ?? 0) }}" data-salary-mask="Rp ••••••••" class="whitespace-nowrap text-right">Rp ••••••••</strong></div>
                @foreach($entry['other_deductions'] ?? [] as $deduction)
                    <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3"><span class="break-words text-slate-600">{{ $deduction['label'] ?: 'Potongan lain' }}</span><b data-salary-value data-salary-real="− {{ $rp($deduction['amount'] ?? 0) }}" data-salary-mask="− Rp ••••••••" class="whitespace-nowrap text-right text-rose-600">− Rp ••••••••</b></div>
                @endforeach
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3"><span class="text-slate-600">Potongan kasbon</span><b data-salary-value data-salary-real="− {{ $rp($calc['debt_deduction'] ?? 0) }}" data-salary-mask="− Rp ••••••••" class="whitespace-nowrap text-right text-rose-600">− Rp ••••••••</b></div>
                <div class="mt-2 grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3 border-t-2 border-emerald-800 pt-4 text-base sm:text-lg"><strong>Gaji bersih (diterima)</strong><strong data-salary-value data-salary-net data-salary-real="{{ $rp($calc['net'] ?? 0) }}" data-salary-mask="Rp ••••••••" class="whitespace-nowrap text-right {{ ($calc['net'] ?? 0) < 0 ? 'text-rose-600' : 'text-emerald-700' }}">Rp ••••••••</strong></div>
                <p class="text-right text-xs text-slate-500">Sisa utang setelah gajian: <b data-salary-value data-salary-real="{{ $rp($calc['debt_after'] ?? 0) }}" data-salary-mask="Rp ••••••••" class="whitespace-nowrap text-slate-700">Rp ••••••••</b></p>
            </div>
            @include('my-salary.partials.salary-notes', ['salaryNotes' => $entry['notes'] ?? null])
        </div>
    </section>
</div>
@include('my-salary.partials.salary-privacy-script')
@endsection
