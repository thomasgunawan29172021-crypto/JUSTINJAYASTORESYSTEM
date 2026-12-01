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
<div class="mx-auto max-w-3xl space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div><a href="{{ route('my-salary.index') }}" class="text-sm font-bold text-emerald-700">← Kembali ke riwayat</a><h1 class="mt-2 text-2xl font-black text-slate-900">Rincian Gaji {{ $month }}</h1><p class="text-sm text-slate-500">Diterbitkan {{ $publication->published_at->locale('id')->translatedFormat('d F Y, H:i') }} · {{ $publication->revision > 1 ? 'Revisi '.$publication->revision : 'Final' }}</p></div>
        <a href="{{ route('my-salary.print', $publication) }}" target="_blank" rel="noopener" class="w-fit rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white">Cetak / Simpan PDF</a>
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="border-b border-slate-200 bg-slate-50 px-5 py-4"><p class="text-xs font-bold uppercase text-slate-500">{{ $payload['store_name'] ?? 'Justin Jaya Store' }}</p><h2 class="mt-1 text-xl font-extrabold text-slate-900">{{ $publication->employee_name }}</h2></header>
        <div class="p-5 sm:p-6">
            <div class="space-y-3 text-sm">
                <div class="flex justify-between gap-4"><span class="text-slate-600">Gaji pokok</span><b>{{ $rp($entry['base_salary'] ?? 0) }}</b></div>
                <div class="flex justify-between gap-4"><span class="text-slate-600">Kerajinan @if($calc['diligence_forfeited'] ?? false)<small class="font-bold text-amber-600">(hangus, off melebihi jatah)</small>@endif</span><b class="text-emerald-700">+ {{ $rp($calc['diligence_received'] ?? 0) }}</b></div>
                <div class="flex justify-between gap-4"><span class="text-slate-600">Uang lembur</span><b class="text-emerald-700">+ {{ $rp($entry['overtime_pay'] ?? 0) }}</b></div>
                <div class="flex justify-between gap-4"><span class="text-slate-600">Insentif / bonus</span><b class="text-emerald-700">+ {{ $rp($entry['incentive_pay'] ?? 0) }}</b></div>
                <div class="flex justify-between gap-4"><span class="text-slate-600">Potongan off ({{ $calc['off_excess'] ?? 0 }} × {{ $rp($calc['off_rate'] ?? 0) }})</span><b class="text-rose-600">− {{ $rp($calc['off_deduction'] ?? 0) }}</b></div>
                <div class="flex justify-between gap-4 border-t border-dashed border-slate-300 pt-3 text-base"><strong>Gaji yang harus dibayar</strong><strong>{{ $rp($calc['payable'] ?? 0) }}</strong></div>
                @foreach($entry['other_deductions'] ?? [] as $deduction)
                    <div class="flex justify-between gap-4"><span class="text-slate-600">{{ $deduction['label'] ?: 'Potongan lain' }}</span><b class="text-rose-600">− {{ $rp($deduction['amount'] ?? 0) }}</b></div>
                @endforeach
                <div class="flex justify-between gap-4"><span class="text-slate-600">Potongan kasbon</span><b class="text-rose-600">− {{ $rp($calc['debt_deduction'] ?? 0) }}</b></div>
                <div class="mt-2 flex justify-between gap-4 border-t-2 border-emerald-800 pt-4 text-lg"><strong>Gaji bersih (diterima)</strong><strong class="{{ ($calc['net'] ?? 0) < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $rp($calc['net'] ?? 0) }}</strong></div>
                <p class="text-right text-xs text-slate-500">Sisa utang setelah gajian: <b class="text-slate-700">{{ $rp($calc['debt_after'] ?? 0) }}</b></p>
            </div>
        </div>
    </section>
</div>
@endsection
