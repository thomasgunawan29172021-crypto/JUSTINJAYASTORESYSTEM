@extends('layouts.app')

@section('title', 'Audit Performa Insentif')

@section('content')
@php
    $money = fn ($value, $currency = 'IDR') => ($currency === 'IDR' ? 'Rp ' : 'NT$ ').number_format((float) $value, 0, ',', '.');
    $periodLabel = \Carbon\CarbonImmutable::parse($period.'-01')->locale('id')->translatedFormat('F Y');
    $query = collect($filters)->filter(fn ($value) => $value !== null && $value !== '')->all();
    $profitSummary = $summary['currencies']->map(fn ($item) => $money($item['profit'], $item['currency']))->join(' + ') ?: 'Rp 0';
    $incentiveSummary = $summary['currencies']->map(fn ($item) => $money($item['incentive'], $item['currency']))->join(' + ') ?: 'Rp 0';
@endphp

<div class="space-y-6">
    <section class="overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-700 via-teal-700 to-slate-900 px-6 py-7 text-white shadow-xl sm:px-8">
        <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-3xl">
                <p class="text-xs font-black uppercase tracking-[0.24em] text-emerald-200">Khusus CEO · pusat troubleshooting</p>
                <h1 class="mt-2 text-2xl font-black sm:text-3xl">Audit Performa Insentif</h1>
                <p class="mt-2 text-sm leading-6 text-emerald-50/90">
                    Telusuri omzet, modal, keuntungan, target, dan insentif setiap promotor. Hanya transaksi yang sudah disetujui dan lunas yang masuk ke capaian serta insentif.
                </p>
            </div>
            <a href="{{ route('incentives.performance.export', $query) }}"
               class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-black text-emerald-800 shadow-lg transition hover:bg-emerald-50">
                <span aria-hidden="true">↓</span> Export Excel
            </a>
        </div>
    </section>

    <form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900 sm:grid-cols-2 xl:grid-cols-6">
        <label class="text-xs font-bold text-slate-600 dark:text-slate-300">
            Periode
            <input type="month" name="period" value="{{ $period }}" class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-950 dark:text-white">
        </label>
        <label class="text-xs font-bold text-slate-600 dark:text-slate-300">
            Cabang
            <select name="branch_id" class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-950 dark:text-white">
                <option value="">Semua cabang</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') == $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs font-bold text-slate-600 dark:text-slate-300">
            Tipe promotor
            <select name="type" class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-950 dark:text-white">
                <option value="">Semua tipe</option>
                <option value="fl" @selected(($filters['type'] ?? '') === 'fl')>Promotor FL</option>
                <option value="brand" @selected(($filters['type'] ?? '') === 'brand')>Promotor Brand</option>
            </select>
        </label>
        <label class="text-xs font-bold text-slate-600 dark:text-slate-300">
            Status target
            <select name="target_status" class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-950 dark:text-white">
                <option value="">Semua status</option>
                <option value="reached" @selected(($filters['target_status'] ?? '') === 'reached')>Target tercapai</option>
                <option value="not_reached" @selected(($filters['target_status'] ?? '') === 'not_reached')>Belum tercapai</option>
                <option value="no_target" @selected(($filters['target_status'] ?? '') === 'no_target')>Target belum diatur</option>
            </select>
        </label>
        <label class="text-xs font-bold text-slate-600 dark:text-slate-300 xl:col-span-2">
            Cari pegawai
            <span class="mt-1.5 flex gap-2">
                <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama atau email" class="min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 dark:border-slate-600 dark:bg-slate-950 dark:text-white">
                <button class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-700 dark:bg-emerald-600 dark:hover:bg-emerald-500">Tampilkan</button>
                <a href="{{ route('incentives.performance') }}" class="grid place-items-center rounded-xl border border-slate-300 px-3 text-sm font-semibold text-slate-600 dark:border-slate-600 dark:text-slate-300">Reset</a>
            </span>
        </label>
    </form>

    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        @foreach([
            ['Promotor', $summary['promoters'].' orang', 'Pegawai dalam hasil filter', 'text-sky-600 dark:text-sky-400'],
            ['Transaksi eligible', number_format($summary['transactions'], 0, ',', '.'), 'Sudah approved dan lunas', 'text-violet-600 dark:text-violet-400'],
            ['Total keuntungan', $profitSummary, 'Dipisahkan per mata uang', 'text-emerald-700 dark:text-emerald-400'],
            ['Total insentif', $incentiveSummary, 'Dipisahkan per mata uang', 'text-teal-700 dark:text-teal-400'],
            ['Perlu perhatian', $summary['attention'].' baris', 'Ada status yang perlu dicek', 'text-amber-600 dark:text-amber-400'],
        ] as [$label, $value, $hint, $color])
            <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-400">{{ $label }}</p>
                <p class="mt-2 text-xl font-black {{ $color }}">{{ $value }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>
            </article>
        @endforeach
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4 dark:border-slate-700">
            <div>
                <h2 class="font-black text-slate-900 dark:text-white">Performa promotor · {{ $periodLabel }}</h2>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Urut berdasarkan nama pegawai. Angka hanya dari transaksi eligible dan sudah mengikuti porsi promotor pada transaksi kerja sama.</p>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $rows->count() }} baris</span>
        </div>

        @if($rows->isEmpty())
            <div class="px-6 py-16 text-center">
                <p class="text-lg font-bold text-slate-700 dark:text-slate-200">Data tidak ditemukan</p>
                <p class="mt-1 text-sm text-slate-500">Coba ubah periode atau filter pencarian.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-[1180px] w-full text-sm">
                    <thead class="bg-slate-50 text-left text-[11px] uppercase tracking-wide text-slate-500 dark:bg-slate-950/70 dark:text-slate-400">
                        <tr>
                            <th class="px-5 py-3">Pegawai</th>
                            <th class="px-4 py-3">Transaksi</th>
                            <th class="px-4 py-3 text-right">Omzet</th>
                            <th class="px-4 py-3 text-right">Modal</th>
                            <th class="px-4 py-3 text-right">Keuntungan</th>
                            <th class="px-4 py-3">Target & tier</th>
                            <th class="px-4 py-3 text-right">Tarif</th>
                            <th class="px-4 py-3 text-right">Insentif</th>
                            <th class="px-5 py-3">Status audit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach($rows as $row)
                            <tr class="align-top hover:bg-slate-50/80 dark:hover:bg-slate-800/50">
                                <td class="px-5 py-4">
                                    <p class="font-black text-slate-900 dark:text-white">{{ $row['user']->name }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $row['user']->email }}</p>
                                    <div class="mt-2 flex flex-wrap gap-1">
                                        <span class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ \App\Models\IncentiveTier::TYPES[$row['type']] ?? strtoupper($row['type']) }}</span>
                                        <span class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $row['branch']?->name ?? 'Tanpa cabang' }} · {{ $row['currency'] }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <p class="font-bold text-slate-800 dark:text-slate-200">{{ $row['eligible_transactions'] }} / {{ $row['total_transactions'] }} eligible</p>
                                    <div class="mt-2 flex max-w-44 flex-wrap gap-1 text-[10px] font-bold">
                                        @if($row['pending_approval'])<span class="rounded bg-amber-100 px-1.5 py-0.5 text-amber-700 dark:bg-amber-950 dark:text-amber-300">{{ $row['pending_approval'] }} pending</span>@endif
                                        @if($row['approved_unpaid'])<span class="rounded bg-sky-100 px-1.5 py-0.5 text-sky-700 dark:bg-sky-950 dark:text-sky-300">{{ $row['approved_unpaid'] }} belum lunas</span>@endif
                                        @if($row['rejected'])<span class="rounded bg-rose-100 px-1.5 py-0.5 text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $row['rejected'] }} ditolak</span>@endif
                                    </div>
                                </td>
                                <td class="px-4 py-4 text-right font-semibold tabular-nums text-slate-700 dark:text-slate-200">{{ $money($row['sales'], $row['currency']) }}</td>
                                <td class="px-4 py-4 text-right font-semibold tabular-nums text-slate-700 dark:text-slate-200">{{ $money($row['capital'], $row['currency']) }}</td>
                                <td class="px-4 py-4 text-right font-black tabular-nums {{ $row['profit'] < 0 ? 'text-rose-600' : 'text-emerald-700 dark:text-emerald-400' }}">{{ $money($row['profit'], $row['currency']) }}</td>
                                <td class="px-4 py-4">
                                    @if(!$row['has_tier_configuration'])
                                        <span class="rounded-full bg-rose-100 px-2 py-1 text-[10px] font-bold text-rose-700 dark:bg-rose-950 dark:text-rose-300">Target belum diatur</span>
                                    @else
                                        <p class="font-bold text-slate-800 dark:text-slate-200">{{ $row['tier_label'] ?: ($row['has_active_tier'] ? 'Tier aktif' : 'Belum mencapai tier') }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                            @if($row['next_target'] !== null)
                                                Berikutnya {{ $money($row['next_target'], $row['currency']) }}
                                            @else
                                                Tier tertinggi tercapai
                                            @endif
                                        </p>
                                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
                                            <div class="h-full rounded-full bg-emerald-500" style="width: {{ min(100, max(0, (float) $row['progress_percent'])) }}%"></div>
                                        </div>
                                        <p class="mt-1 text-[10px] text-slate-400">{{ number_format((float) $row['progress_percent'], 1, ',', '.') }}%</p>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-right font-bold tabular-nums text-slate-700 dark:text-slate-200">{{ rtrim(rtrim(number_format((float) $row['reward_value'], 4, ',', '.'), '0'), ',') }}%</td>
                                <td class="px-4 py-4 text-right text-base font-black tabular-nums text-emerald-700 dark:text-emerald-400">{{ $money($row['incentive'], $row['currency']) }}</td>
                                <td class="px-5 py-4">
                                    @if($row['issues']->isEmpty())
                                        <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-[10px] font-black text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">Normal</span>
                                    @else
                                        <div class="flex max-w-56 flex-col gap-1">
                                            @foreach($row['issues'] as $issue)
                                                <span class="rounded-lg bg-amber-50 px-2 py-1 text-[10px] font-bold leading-4 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300">{{ $issue }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
