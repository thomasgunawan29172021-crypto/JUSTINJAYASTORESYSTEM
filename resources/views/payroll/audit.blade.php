@extends('layouts.app')
@section('title', 'Log Aktivitas Gaji Karyawan')
@section('content')
<div class="mx-auto max-w-6xl space-y-5">
    <div class="space-y-1">
        <a href="{{ route('payroll.index') }}" class="text-sm font-semibold text-slate-500 hover:text-emerald-600 dark:text-slate-400 dark:hover:text-emerald-400">← Gaji Karyawan</a>
        <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white">Log Aktivitas Gaji Karyawan</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Lihat siapa yang melakukan perubahan, kapan dilakukan, dan nilai yang berubah.</p>
        <p class="inline-flex rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-200 dark:ring-amber-800">
            Log disimpan selama 30 hari, lalu dibersihkan otomatis setiap hari.
        </p>
    </div>

    <form method="GET" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900 sm:grid-cols-2 lg:grid-cols-5">
        <label class="space-y-1 text-xs font-bold text-slate-600 dark:text-slate-300">
            <span>Periode gaji</span>
            <input type="month" name="period" value="{{ $filters['period'] ?? '' }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-800 dark:text-white">
        </label>
        <label class="space-y-1 text-xs font-bold text-slate-600 dark:text-slate-300">
            <span>Jenis aktivitas</span>
            <select name="event" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                <option value="">Semua aktivitas</option>
                @foreach($eventOptions as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['event'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="space-y-1 text-xs font-bold text-slate-600 dark:text-slate-300">
            <span>Dilakukan oleh</span>
            <input name="actor" value="{{ $filters['actor'] ?? '' }}" placeholder="Nama pelaku" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 dark:border-slate-600 dark:bg-slate-800 dark:text-white">
        </label>
        <label class="space-y-1 text-xs font-bold text-slate-600 dark:text-slate-300">
            <span>Karyawan</span>
            <input name="employee" value="{{ $filters['employee'] ?? '' }}" placeholder="Nama karyawan" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 dark:border-slate-600 dark:bg-slate-800 dark:text-white">
        </label>
        <div class="flex items-end gap-2">
            <button class="min-h-10 flex-1 rounded-lg bg-emerald-600 px-3 py-2 text-sm font-bold text-white hover:bg-emerald-700">Terapkan</button>
            @if(array_filter($filters))
                <a href="{{ route('payroll.audit') }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">Reset</a>
            @endif
        </div>
    </form>

    <div class="space-y-3">
        @forelse($audits as $audit)
            @php($changes = $audit->humanChanges())
            <details class="group overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <summary class="cursor-pointer list-none p-4 marker:hidden">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300">{{ $audit->eventLabel() }}</span>
                                @if($audit->employee_name)
                                    <strong class="text-sm text-slate-900 dark:text-white">{{ $audit->employee_name }}</strong>
                                @endif
                                @if($audit->period)
                                    <span class="text-xs text-slate-500 dark:text-slate-400">Periode {{ $audit->period }}</span>
                                @endif
                            </div>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Dilakukan oleh <strong class="text-slate-700 dark:text-slate-200">{{ $audit->actor_name }}</strong></p>
                        </div>
                        <div class="flex items-center gap-3 text-right">
                            <time class="text-xs text-slate-500 dark:text-slate-400" datetime="{{ $audit->created_at->toIso8601String() }}">{{ $audit->created_at->format('d/m/Y, H:i:s') }}</time>
                            <span class="text-slate-400 transition-transform group-open:rotate-180" aria-hidden="true">⌄</span>
                        </div>
                    </div>
                </summary>

                <div class="border-t border-slate-100 p-4 dark:border-slate-800">
                    <h2 class="mb-3 text-sm font-extrabold text-slate-900 dark:text-white">Ringkasan perubahan</h2>
                    @if($changes)
                        <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
                            <table class="w-full min-w-[560px] text-left text-sm">
                                <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                    <tr><th class="px-3 py-2">Data</th><th class="px-3 py-2">Sebelum</th><th class="px-3 py-2">Sesudah</th></tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach($changes as $change)
                                        <tr>
                                            <th class="px-3 py-2 font-semibold text-slate-700 dark:text-slate-200">{{ $change['field'] }}</th>
                                            <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ $change['before'] }}</td>
                                            <td class="px-3 py-2 font-semibold text-slate-900 dark:text-white">{{ $change['after'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="rounded-lg bg-slate-50 p-3 text-sm text-slate-500 dark:bg-slate-800 dark:text-slate-400">Aktivitas tercatat, tetapi tidak ada perubahan nilai utama yang perlu ditampilkan.</p>
                    @endif

                    <details class="mt-4 rounded-lg border border-slate-200 dark:border-slate-700">
                        <summary class="cursor-pointer px-3 py-2 text-xs font-bold text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white">Detail teknis (JSON)</summary>
                        <div class="grid gap-3 border-t border-slate-200 p-3 dark:border-slate-700 lg:grid-cols-2">
                            <div><p class="mb-1 text-xs font-bold uppercase text-slate-500">Sebelum</p><pre class="max-h-80 overflow-auto rounded-lg bg-slate-950 p-3 text-[11px] text-slate-200">{{ json_encode($audit->before_data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></div>
                            <div><p class="mb-1 text-xs font-bold uppercase text-slate-500">Sesudah</p><pre class="max-h-80 overflow-auto rounded-lg bg-slate-950 p-3 text-[11px] text-slate-200">{{ json_encode($audit->after_data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></div>
                        </div>
                    </details>
                </div>
            </details>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400">Belum ada aktivitas yang cocok dengan filter.</div>
        @endforelse
    </div>

    {{ $audits->links() }}
</div>
@endsection
