@extends('layouts.app')

@section('title', 'Gaji Karyawan')

@php
    $rp = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.');
    $money = fn ($value) => number_format((int) $value, 0, ',', '.');
    $periodLabel = \Illuminate\Support\Carbon::createFromFormat('Y-m', $period->period)->locale('id')->translatedFormat('F Y');
    $totalNet = $rows->sum(fn ($row) => $row['calculation']['net']);
    $totalPayable = $rows->sum(fn ($row) => $row['calculation']['payable']);
@endphp

@section('content')
<style>
    .payroll-employee-nav{display:none;position:fixed;right:1rem;top:6.5rem;z-index:35;width:17rem;max-height:calc(100vh - 9rem);flex-direction:column;overflow:hidden;border:1px solid rgb(203 213 225);border-radius:1rem;background:rgba(255,255,255,.96);box-shadow:0 18px 45px rgba(15,23,42,.18);backdrop-filter:blur(12px);transition:width .2s ease,transform .2s ease}
    .payroll-employee-nav.is-collapsed{width:4.5rem}
    .payroll-employee-nav.is-collapsed .payroll-nav-copy,.payroll-employee-nav.is-collapsed .payroll-nav-summary{display:none}
    .payroll-employee-nav.is-collapsed .payroll-nav-head{justify-content:center;padding:.65rem}
    .payroll-employee-nav.is-collapsed .payroll-nav-item{justify-content:center;padding:.55rem}
    .payroll-nav-item[data-active="true"]{border-color:rgb(5 150 105);background:rgb(236 253 245);box-shadow:0 0 0 2px rgba(16,185,129,.12)}
    html.dark .payroll-employee-nav{border-color:rgb(51 65 85);background:rgba(15,23,42,.96)}
    html.dark .payroll-nav-item[data-active="true"]{border-color:rgb(16 185 129);background:rgba(6,78,59,.42)}
    html.dark .payroll-print-card--summary{border-color:#0369a1;background:linear-gradient(135deg,#172033 0%,#0c2d48 100%);box-shadow:0 10px 24px rgba(2,132,199,.10)}
    html.dark .payroll-print-card--slips{border-color:#047857;background:linear-gradient(135deg,#172033 0%,#052e2b 100%);box-shadow:0 10px 24px rgba(5,150,105,.10)}
    html.dark .payroll-print-card--summary:hover{border-color:#38bdf8;box-shadow:0 14px 30px rgba(2,132,199,.18)}
    html.dark .payroll-print-card--slips:hover{border-color:#34d399;box-shadow:0 14px 30px rgba(5,150,105,.18)}
    html.dark .payroll-print-card .text-slate-900{color:#f8fafc}
    html.dark .payroll-print-card .text-slate-500{color:#94a3b8}
    .payroll-debt-card{border:1px solid #fbbf24;background:linear-gradient(135deg,#fffbeb 0%,#fff7d6 100%);box-shadow:0 8px 22px rgba(180,83,9,.09)}
    .payroll-debt-card input{border-color:#f59e0b;background:rgba(255,255,255,.82);color:#0f172a;box-shadow:inset 0 1px 2px rgba(120,53,15,.04)}
    .payroll-debt-card input:focus{border-color:#d97706;outline:2px solid rgba(245,158,11,.20);outline-offset:1px}
    .payroll-debt-card .payroll-debt-balance{color:#92400e}
    html.dark .payroll-debt-card{border-color:#b45309;background:linear-gradient(135deg,#2b1d08 0%,#3a2608 100%);box-shadow:0 10px 25px rgba(0,0,0,.22),inset 0 1px 0 rgba(251,191,36,.08)}
    html.dark .payroll-debt-card .text-amber-700{color:#fbbf24}
    html.dark .payroll-debt-card .payroll-debt-balance{color:#fde68a}
    html.dark .payroll-debt-card input{border-color:#b45309;background:#111827;color:#f8fafc}
    html.dark .payroll-debt-card input:focus{border-color:#f59e0b;outline-color:rgba(245,158,11,.28)}
    .payroll-breakdown{border:1px solid #334155;background:linear-gradient(145deg,#0f172a 0%,#111c31 100%);box-shadow:0 10px 24px rgba(15,23,42,.12)}
    .payroll-breakdown-row{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:start;gap:.75rem;padding:.2rem 0}
    .payroll-breakdown-label{min-width:0;color:#cbd5e1;line-height:1.35}
    .payroll-breakdown-value{white-space:nowrap;text-align:right;font-variant-numeric:tabular-nums;font-weight:700;color:#f8fafc}
    .payroll-breakdown-positive{color:#6ee7b7}
    .payroll-breakdown-negative{color:#fda4af}
    .payroll-breakdown-subtotal{margin-top:.5rem;border-top:1px dashed #475569;padding-top:.65rem}
    .payroll-breakdown-net{margin-top:.6rem;border-top:1px solid #475569;padding-top:.75rem}
    .payroll-breakdown-debt{margin-top:.55rem;text-align:right;color:#94a3b8}
    @media (max-width:420px){.payroll-breakdown{padding:.9rem}.payroll-breakdown-row{gap:.5rem}.payroll-breakdown-label,.payroll-breakdown-value{font-size:.75rem}.payroll-breakdown-net .payroll-breakdown-label,.payroll-breakdown-net .payroll-breakdown-value{font-size:.95rem}}
    .payroll-mobile-nav.is-collapsed .payroll-mobile-list{display:none}
    .payroll-jump-highlight{animation:payroll-jump-highlight 1.35s ease-out}
    @keyframes payroll-jump-highlight{0%,35%{box-shadow:0 0 0 5px rgba(16,185,129,.3),0 12px 30px rgba(15,23,42,.12);border-color:rgb(5 150 105)}100%{box-shadow:0 1px 2px rgba(15,23,42,.05)}}
    @media (min-width:1536px){.payroll-employee-nav{display:flex}.payroll-mobile-nav{display:none!important}.payroll-page-shell.has-payroll-nav{width:calc(100% - 19rem);margin-left:auto;margin-right:19rem;transition:width .2s ease,margin .2s ease}.payroll-page-shell.has-payroll-nav.payroll-nav-is-collapsed{width:calc(100% - 6rem);margin-right:6rem}}
</style>
<div id="payrollPageShell" class="payroll-page-shell {{ $rows->isNotEmpty() ? 'has-payroll-nav' : '' }} mx-auto max-w-6xl space-y-5">
    <div class="rounded-2xl bg-gradient-to-r from-emerald-800 via-teal-800 to-slate-900 p-5 text-white shadow-sm sm:p-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[.18em] text-emerald-200">Khusus CEO · Manual Payroll</p>
                <h1 class="mt-1 text-2xl font-extrabold">Gaji Karyawan</h1>
                <p class="mt-1 max-w-2xl text-sm text-emerald-50/80">Hitung gaji, potongan rutin, serta kasbon secara manual. Semua perubahan dan penutupan periode tercatat di audit log.</p>
            </div>
            <div class="flex flex-wrap gap-2 text-xs font-bold">
                <a href="{{ route('payroll.backups.index') }}" class="rounded-lg bg-white/10 px-3 py-2 hover:bg-white/20">Backup</a>
                <a href="{{ route('payroll.import.form') }}" class="rounded-lg bg-white/10 px-3 py-2 hover:bg-white/20">Impor / Restore</a>
                <a href="{{ route('payroll.audit') }}" class="rounded-lg bg-white/10 px-3 py-2 hover:bg-white/20">Log Aktivitas</a>
            </div>
        </div>
    </div>

    @if($rows->isNotEmpty())
        <aside id="payrollEmployeeNav" class="payroll-employee-nav" aria-label="Navigasi karyawan payroll">
            <div class="payroll-nav-head flex items-center justify-between gap-2 border-b border-slate-200 bg-slate-900 px-3 py-3 text-white">
                <div class="payroll-nav-copy min-w-0"><p class="text-[10px] font-bold uppercase tracking-[.16em] text-emerald-300">Navigasi cepat</p><p class="truncate text-sm font-extrabold">{{ $rows->count() }} Karyawan</p></div>
                <button type="button" data-payroll-nav-toggle class="grid h-9 w-9 shrink-0 place-items-center rounded-xl border border-white/15 bg-white/10 hover:bg-white/20" aria-label="Minimalkan navigasi" aria-expanded="true">
                    <svg class="h-4 w-4 transition-transform" data-payroll-nav-chevron viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
                </button>
            </div>
            <div class="min-h-0 flex-1 space-y-1.5 overflow-y-auto p-2">
                @foreach($rows as $number => $row)
                    @php($navEntry = $row['entry'])
                    @php($navCalc = $row['calculation'])
                    <button type="button" data-payroll-jump="employee-{{ $navEntry->payrollEmployee->id }}" class="payroll-nav-item flex w-full items-center gap-2 rounded-xl border border-transparent px-2.5 py-2 text-left transition hover:border-emerald-300 hover:bg-emerald-50">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-emerald-700 text-xs font-extrabold text-white">{{ $number + 1 }}</span>
                        <span class="payroll-nav-copy min-w-0 flex-1"><b class="block truncate text-sm text-slate-900" data-payroll-nav-name="employee-{{ $navEntry->payrollEmployee->id }}">{{ $navEntry->payroll_name }}</b><small class="block truncate text-xs font-semibold {{ $navCalc['net'] < 0 ? 'text-rose-600' : 'text-slate-500' }}" data-payroll-nav-net="employee-{{ $navEntry->payrollEmployee->id }}">{{ $rp($navCalc['net']) }}</small></span>
                        @if($navCalc['debt_after'] > 0)<span class="payroll-nav-copy h-2 w-2 shrink-0 rounded-full bg-rose-500" title="Masih punya utang"></span>@endif
                    </button>
                @endforeach
            </div>
            <div class="payroll-nav-summary border-t border-slate-200 bg-slate-50 p-3"><p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Total gaji bersih</p><p class="mt-0.5 text-base font-extrabold text-slate-900" data-payroll-total-net>{{ $rp($totalNet) }}</p></div>
        </aside>

        <div id="payrollMobileNav" class="payroll-mobile-nav sticky top-2 z-30 flex items-center gap-2 rounded-2xl border border-slate-200 bg-white/95 p-2 shadow-lg backdrop-blur xl:flex 2xl:hidden">
            <button type="button" data-payroll-nav-toggle class="flex shrink-0 items-center gap-2 rounded-xl bg-slate-900 px-3 py-2 text-xs font-extrabold text-white" aria-expanded="true"><span>☰</span><span>Karyawan</span></button>
            <div class="payroll-mobile-list flex min-w-0 flex-1 gap-2 overflow-x-auto">
                @foreach($rows as $number => $row)
                    <button type="button" data-payroll-jump="employee-{{ $row['entry']->payrollEmployee->id }}" class="payroll-nav-item flex shrink-0 items-center gap-2 rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-left">
                        <span class="grid h-7 w-7 place-items-center rounded-full bg-emerald-700 text-[11px] font-extrabold text-white">{{ $number + 1 }}</span><span class="max-w-28 truncate text-xs font-bold" data-payroll-nav-name="employee-{{ $row['entry']->payrollEmployee->id }}">{{ $row['entry']->payroll_name }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @if($initialUsers->isNotEmpty())
        <form method="POST" action="{{ route('payroll.onboard') }}" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5">
            @csrf
            <h2 class="font-extrabold text-emerald-950">Pilih daftar awal karyawan payroll</h2>
            <p class="mt-1 text-sm text-emerald-800">Hanya akun aktif yang tersedia. Setelah tahap awal ini, karyawan tetap bisa ditambah atau dikeluarkan kapan saja.</p>
            <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($initialUsers as $user)
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-emerald-200 bg-white px-3 py-2.5">
                        <input type="checkbox" name="user_ids[]" value="{{ $user->id }}" class="rounded border-slate-300 text-emerald-600">
                        <span><b class="block text-sm">{{ $user->name }}</b><small class="text-slate-500">{{ $user->role->label() }}</small></span>
                    </label>
                @endforeach
            </div>
            <button class="mt-4 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white">Mulai payroll</button>
        </form>
    @endif

    @if($latestFinished)
        <details class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-900">
            <summary class="cursor-pointer text-sm font-bold">Urungkan finalisasi {{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $latestFinished->period)->locale('id')->translatedFormat('F Y') }}</summary>
            <p class="mt-2 text-sm">Slip dan notifikasi karyawan akan ditarik. Bulan ini kembali aktif; data gaji terakhir tetap tersimpan untuk diperbaiki dan diterbitkan lagi.</p>
            <form method="POST" action="{{ route('payroll.reopen', $latestFinished) }}" class="mt-3 flex flex-col gap-3 sm:flex-row">
                @csrf
                <label class="flex-1 text-sm">Alasan pembatalan
                    <textarea name="reason" required minlength="3" maxlength="1000" rows="2" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2 text-slate-900" placeholder="Contoh: Desember tidak sengaja diterbitkan"></textarea>
                </label>
                <button class="self-start rounded-lg bg-rose-700 px-4 py-2 text-sm font-bold text-white sm:self-end">Batalkan finalisasi</button>
            </form>
        </details>
    @endif

    <div class="grid gap-4 lg:grid-cols-[1fr_auto]">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex flex-wrap items-end gap-3">
                <form method="GET" class="min-w-48 flex-1 sm:flex-none">
                    <label class="mb-1 block text-xs font-bold text-slate-500">Periode yang dibuka</label>
                    <input type="month" name="period" value="{{ $period->period }}" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold">
                </form>
                <div class="pb-2 text-sm">
                    <b>{{ $periodLabel }}</b>
                    @if($isCurrent)
                        <span class="ml-1 rounded-full bg-emerald-100 px-2 py-1 text-[11px] font-bold text-emerald-700">Bulan aktif</span>
                    @elseif($period->is_dirty)
                        <span class="ml-1 rounded-full bg-amber-100 px-2 py-1 text-[11px] font-bold text-amber-700">Diedit · menunggu backup berikutnya</span>
                    @else
                        <span class="ml-1 rounded-full bg-slate-100 px-2 py-1 text-[11px] font-bold text-slate-600">Tersimpan</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="grid min-w-full grid-cols-2 gap-2 sm:min-w-[25rem] lg:justify-end">
            <a target="_blank" href="{{ route('payroll.print', ['period' => $period->period, 'type' => 'summary']) }}" class="payroll-print-card payroll-print-card--summary group flex min-h-20 items-center gap-3 rounded-2xl border border-sky-200 bg-gradient-to-br from-white to-sky-50 p-3 shadow-sm transition hover:-translate-y-0.5 hover:border-sky-400 hover:shadow-md">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-sky-600 text-white shadow-sm"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19.5V9.8A1.8 1.8 0 0 1 5.8 8h12.4A1.8 1.8 0 0 1 20 9.8v9.7"/><path d="M7 8V3h10v5M7 17h10v4H7z"/><path d="M16.5 11.5h.01"/></svg></span>
                <span class="min-w-0"><small class="block text-[10px] font-extrabold uppercase tracking-wider text-sky-600">Cetak laporan</small><b class="block text-sm text-slate-900">Rangkuman A4</b><span class="hidden text-[11px] text-slate-500 sm:block">Rekap seluruh karyawan</span></span>
            </a>
            <a target="_blank" href="{{ route('payroll.print', ['period' => $period->period, 'type' => 'slips']) }}" class="payroll-print-card payroll-print-card--slips group flex min-h-20 items-center gap-3 rounded-2xl border border-emerald-200 bg-gradient-to-br from-white to-emerald-50 p-3 shadow-sm transition hover:-translate-y-0.5 hover:border-emerald-400 hover:shadow-md">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-emerald-700 text-white shadow-sm"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 8h6M9 12h6M9 16h3"/></svg></span>
                <span class="min-w-0"><small class="block text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">Cetak per orang</small><b class="block text-sm text-slate-900">Nota Gaji</b><span class="hidden text-[11px] text-slate-500 sm:block">Slip gaji siap dibagikan</span></span>
            </a>
        </div>
    </div>

    <details class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <summary class="cursor-pointer px-5 py-4 font-extrabold text-slate-800">Pengaturan periode</summary>
        <form method="POST" action="{{ route('payroll.settings.update') }}" class="grid gap-4 border-t border-slate-200 p-5 sm:grid-cols-2 lg:grid-cols-4">
            @csrf @method('PUT')
            <input type="hidden" name="period" value="{{ $period->period }}">
            <label class="sm:col-span-2"><span class="mb-1 block text-xs font-bold text-slate-600">Nama toko di cetakan</span><input name="store_name" value="{{ $period->store_name }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></label>
            <label><span class="mb-1 block text-xs font-bold text-slate-600">Jatah off gratis</span><input type="number" name="free_off_days" value="{{ $period->free_off_days }}" min="0" max="31" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></label>
            <label><span class="mb-1 block text-xs font-bold text-slate-600">Potongan/off bawaan</span><input type="text" inputmode="numeric" data-money name="default_off_deduction" value="{{ $money($period->default_off_deduction) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm tabular-nums"></label>
            <label><span class="mb-1 block text-xs font-bold text-slate-600">Ukuran kertas nota</span><select name="paper_size" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"><option value="a4" @selected($period->paper_size === 'a4')>A4</option><option value="nota" @selected($period->paper_size === 'nota')>Nota 10,4 × 16,4 cm</option></select></label>
            <label class="flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 text-sm font-semibold"><input type="checkbox" name="forfeit_diligence" value="1" @checked($period->forfeit_diligence)> Kerajinan hangus jika off berlebih</label>
            <div class="flex items-end"><button class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Simpan pengaturan</button></div>
        </form>
    </details>

    @if($isCurrent && $availableUsers->isNotEmpty())
        <form method="POST" action="{{ route('payroll.employees.add') }}" class="flex flex-col gap-2 rounded-2xl border border-slate-200 bg-white p-4 sm:flex-row sm:items-end">
            @csrf
            <label class="flex-1"><span class="mb-1 block text-xs font-bold text-slate-600">Tambah akun aktif ke payroll</span><select name="user_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"><option value="">Pilih akun…</option>@foreach($availableUsers as $user)<option value="{{ $user->id }}">{{ $user->name }} · {{ $user->role->label() }}</option>@endforeach</select></label>
            <button class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white">Tambah karyawan</button>
        </form>
    @endif

    <div class="space-y-4">
        @forelse($rows as $number => $row)
            @php($entry = $row['entry'])
            @php($calc = $row['calculation'])
            @php($employee = $entry->payrollEmployee)
            <article class="scroll-mt-24 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" id="employee-{{ $employee->id }}" data-payroll-employee-card>
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-5 py-4">
                    <div class="flex items-center gap-3">
                        <span class="grid h-8 w-8 place-items-center rounded-full bg-emerald-700 text-xs font-extrabold text-white">{{ $number + 1 }}</span>
                        <div>
                            <h2 class="font-extrabold text-slate-900" data-payroll-card-name>{{ $entry->payroll_name }}</h2>
                            <p class="text-xs font-semibold text-slate-600">Role: {{ $employee->user?->role?->label() ?? 'Tidak tersedia' }}</p>
                            <p class="text-xs text-slate-500">Akun: {{ $employee->user?->name ?? $entry->account_name }} · UUID {{ Str::limit($employee->user?->payroll_uuid ?? $entry->account_uuid, 13) }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <a href="{{ route('payroll.entries.print', $entry) }}" target="_blank" rel="noopener" class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-bold text-sky-700 transition hover:bg-sky-100">Cetak nota</a>
                        @if($isCurrent)
                            <form method="POST" action="{{ route('payroll.employees.remove', $employee) }}" onsubmit="return confirm('Keluarkan {{ $entry->payroll_name }} dari daftar aktif? Riwayat dan backup tidak dihapus.')">@csrf @method('DELETE')<button class="text-xs font-bold text-rose-600">Keluarkan</button></form>
                        @endif
                    </div>
                </div>

                <form id="payroll-entry-{{ $entry->id }}" method="POST" action="{{ route('payroll.entries.update', $entry) }}" class="p-5" data-no-draft data-payroll-entry-form data-target="employee-{{ $employee->id }}" data-free-off-days="{{ $period->free_off_days }}" data-default-off-deduction="{{ $period->default_off_deduction }}" data-forfeit-diligence="{{ $period->forfeit_diligence ? 1 : 0 }}" data-debt-before="{{ $calc['debt_before'] }}">
                    @csrf @method('PUT')
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <label class="sm:col-span-2"><span class="mb-1 block text-xs font-bold text-slate-600">Nama di payroll & cetakan</span><input name="payroll_name" value="{{ $entry->payroll_name }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold"></label>
                        <label><span class="mb-1 block text-xs font-bold text-slate-600">Gaji pokok</span><input type="text" inputmode="numeric" data-money name="base_salary" value="{{ $money($entry->base_salary) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 tabular-nums"></label>
                        <label><span class="mb-1 block text-xs font-bold text-slate-600">Uang kerajinan</span><input type="text" inputmode="numeric" data-money name="diligence_pay" value="{{ $money($entry->diligence_pay) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 tabular-nums"></label>
                        <label><span class="mb-1 block text-xs font-bold text-slate-600">Uang lembur</span><input type="text" inputmode="numeric" data-money name="overtime_pay" value="{{ $money($entry->overtime_pay) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 tabular-nums"></label>
                        <label><span class="mb-1 block text-xs font-bold text-slate-600">Insentif / bonus</span><input type="text" inputmode="numeric" data-money name="incentive_pay" value="{{ $money($entry->incentive_pay) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 tabular-nums"></label>
                        <label><span class="mb-1 block text-xs font-bold text-slate-600">Hari off <small>(jatah {{ $period->free_off_days }})</small></span><input type="number" name="off_days" value="{{ $entry->off_days }}" min="0" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></label>
                        <label><span class="mb-1 block text-xs font-bold text-slate-600">Potongan/off khusus <small>(0 = bawaan)</small></span><input type="text" inputmode="numeric" data-money name="off_deduction_rate" value="{{ $money($entry->off_deduction_rate) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 tabular-nums"></label>
                    </div>

                    <div class="mt-5 rounded-xl border border-slate-200 p-4" data-deductions>
                        <div class="flex items-center justify-between"><h3 class="text-sm font-extrabold">Potongan rutin/lain</h3><button type="button" data-add-deduction class="text-xs font-bold text-emerald-700">+ Tambah potongan</button></div>
                        <div class="mt-3 space-y-2" data-deduction-list>
                            @foreach($entry->other_deductions ?? [] as $deduction)
                                <div class="grid grid-cols-[1fr_1fr_auto] gap-2" data-deduction-row><input name="deduction_labels[]" value="{{ $deduction['label'] ?? '' }}" placeholder="Kosan/listrik" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><input type="text" inputmode="numeric" data-money name="deduction_amounts[]" value="{{ $money($deduction['amount'] ?? 0) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums"><button type="button" data-remove-deduction class="px-2 text-rose-500">×</button></div>
                            @endforeach
                        </div>
                    </div>

                    <div class="mt-5 grid gap-4 lg:grid-cols-[1fr_1fr]">
                        <div class="payroll-debt-card rounded-xl bg-amber-50 p-4">
                            <p class="text-xs font-bold uppercase text-amber-700">Kasbon bulan ini</p>
                            <p class="payroll-debt-balance mt-1 text-sm text-amber-900">Sisa sebelum potong: <b>{{ $rp($calc['debt_before']) }}</b></p>
                            <div class="mt-3 grid grid-cols-2 gap-3">
                                <label><span class="mb-1 block text-xs font-bold">Potong bulan ini</span><input type="text" inputmode="numeric" data-money name="debt_deduction" value="{{ $money($entry->debt_deduction) }}" required class="w-full rounded-lg border border-amber-300 px-3 py-2 tabular-nums"></label>
                                <label><span class="mb-1 block text-xs font-bold">Cicilan rutin</span><input type="text" inputmode="numeric" data-money name="routine_installment" value="{{ $money($entry->routine_installment) }}" required class="w-full rounded-lg border border-amber-300 px-3 py-2 tabular-nums"></label>
                            </div>
                        </div>
                        <div class="payroll-breakdown rounded-xl p-4 text-white" aria-label="Rincian perhitungan gaji">
                            <div class="payroll-breakdown-row text-sm"><span class="payroll-breakdown-label">Gaji pokok</span><b class="payroll-breakdown-value" data-payroll-base>{{ $rp($entry->base_salary) }}</b></div>
                            <div class="payroll-breakdown-row text-sm"><span class="payroll-breakdown-label">Kerajinan <small class="text-amber-300" data-payroll-diligence-note>{{ $calc['diligence_forfeited'] ? '(hangus, off melebihi jatah)' : '' }}</small></span><b class="payroll-breakdown-value payroll-breakdown-positive" data-payroll-diligence>+ {{ $rp($calc['diligence_received']) }}</b></div>
                            <div class="payroll-breakdown-row text-sm"><span class="payroll-breakdown-label">Uang lembur</span><b class="payroll-breakdown-value payroll-breakdown-positive" data-payroll-overtime>+ {{ $rp($entry->overtime_pay) }}</b></div>
                            <div class="payroll-breakdown-row text-sm"><span class="payroll-breakdown-label">Insentif / bonus</span><b class="payroll-breakdown-value payroll-breakdown-positive" data-payroll-incentive>+ {{ $rp($entry->incentive_pay) }}</b></div>
                            <div class="payroll-breakdown-row text-sm"><span class="payroll-breakdown-label">Potongan off <small data-payroll-off-formula>({{ $calc['off_excess'] }} &times; {{ $rp($calc['off_rate']) }})</small></span><b class="payroll-breakdown-value payroll-breakdown-negative" data-payroll-off-deduction>&minus; {{ $rp($calc['off_deduction']) }}</b></div>

                            <div class="payroll-breakdown-row payroll-breakdown-subtotal text-sm"><strong class="payroll-breakdown-label text-white">Gaji yang harus dibayar</strong><b class="payroll-breakdown-value" data-payroll-payable>{{ $rp($calc['payable']) }}</b></div>
                            <div data-payroll-other-breakdown>
                                @foreach($entry->other_deductions ?? [] as $deduction)
                                    <div class="payroll-breakdown-row text-sm" data-payroll-other-row><span class="payroll-breakdown-label">{{ ($deduction['label'] ?? '') ?: 'Potongan lain' }}</span><b class="payroll-breakdown-value payroll-breakdown-negative">&minus; {{ $rp($deduction['amount'] ?? 0) }}</b></div>
                                @endforeach
                            </div>
                            <div class="payroll-breakdown-row text-sm"><span class="payroll-breakdown-label">Potongan kasbon</span><b class="payroll-breakdown-value payroll-breakdown-negative" data-payroll-debt-deduction>&minus; {{ $rp($calc['debt_deduction']) }}</b></div>
                            <div class="payroll-breakdown-row payroll-breakdown-net"><strong class="payroll-breakdown-label text-base text-white">Gaji bersih (diterima)</strong><strong class="payroll-breakdown-value text-lg {{ $calc['net'] < 0 ? 'payroll-breakdown-negative' : 'payroll-breakdown-positive' }}" data-payroll-net>{{ $rp($calc['net']) }}</strong></div>
                            <p class="payroll-breakdown-debt text-xs">Sisa utang setelah gajian: <b class="text-slate-200" data-payroll-debt-after>{{ $rp($calc['debt_after']) }}</b></p>
                            <p class="mt-2 text-xs font-bold text-rose-300 {{ $calc['net'] < 0 ? '' : 'hidden' }}" data-payroll-negative>⚠ Gaji minus. Sistem tetap mengizinkan, tetapi periksa potongannya.</p>
                        </div>
                    </div>
                    <div class="mt-4">
                        <label for="payroll-notes-{{ $entry->id }}" class="mb-1 block text-sm font-bold text-slate-700">Keterangan dari CEO</label>
                        <textarea id="payroll-notes-{{ $entry->id }}" name="notes" rows="4" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900" style="resize:vertical" placeholder="Contoh: Gaji pokok, tambahan lembur, dan penjelasan bonus bulan ini.">{{ $entry->notes }}</textarea>
                        <p class="mt-1 text-xs text-slate-500">Terlihat di rincian dan PDF karyawan setelah gajian atau revisi diterbitkan. Jika kosong, tampil “Tidak ada keterangan”.</p>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <button class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-bold text-emerald-800 transition hover:bg-emerald-100">Simpan sekarang</button>
                        <span class="inline-flex items-center gap-2 text-xs font-semibold text-emerald-700" data-payroll-save-status><span class="h-2 w-2 rounded-full bg-emerald-500"></span><span data-payroll-save-copy>Tersimpan</span></span>
                    </div>
                </form>

                @if(!$isCurrent && $period->finished_at)
                    <form method="POST" action="{{ route('payroll.entries.publish-revision', $entry) }}" class="mx-5 mb-5 flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between" data-payroll-publish-form data-entry-form="payroll-entry-{{ $entry->id }}" data-confirm="Simpan perubahan lalu terbitkan revisi slip {{ $entry->payroll_name }}? Karyawan akan menerima notifikasi baru.">
                        @csrf
                        <div><p class="text-sm font-bold text-amber-900">Revisi slip karyawan</p><p class="text-xs text-amber-700">Perubahan belum terlihat oleh karyawan sampai revisi diterbitkan.</p></div>
                        <button class="rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-extrabold text-white disabled:cursor-wait disabled:opacity-60" data-payroll-publish-button>Terbitkan revisi</button>
                    </form>
                @endif

                <details class="border-t border-slate-200 px-5 py-4">
                    <summary class="cursor-pointer text-sm font-extrabold text-slate-700">Kelola utang & riwayat cicilan · sisa setelah gajian {{ $rp($calc['debt_after']) }}</summary>
                    <div class="mt-4 grid gap-5 lg:grid-cols-2">
                        <div>
                            <h4 class="text-xs font-bold uppercase text-slate-500">Daftar utang / kasbon</h4>
                            <div class="mt-2 space-y-2">@forelse($employee->debts as $debt)<div class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm"><span><b>{{ $rp($debt->amount) }}</b><small class="block text-slate-500">{{ $debt->debt_date?->format('d/m/Y') }} · {{ $debt->description ?: 'Tanpa keterangan' }}</small></span><form method="POST" action="{{ route('payroll.debts.delete', $debt) }}" onsubmit="return confirm('Hapus utang ini?')">@csrf @method('DELETE')<input type="hidden" name="period" value="{{ $period->period }}"><button class="text-rose-500">×</button></form></div>@empty<p class="text-sm text-slate-400">Belum ada utang.</p>@endforelse</div>
                            <form method="POST" action="{{ route('payroll.debts.add', $employee) }}" class="mt-3 grid grid-cols-2 gap-2">@csrf<input type="hidden" name="period" value="{{ $period->period }}"><input type="date" name="debt_date" value="{{ now()->toDateString() }}" class="rounded-lg border border-slate-300 px-2 py-2 text-sm"><input type="text" inputmode="numeric" data-money name="amount" required placeholder="Jumlah" class="rounded-lg border border-slate-300 px-2 py-2 text-sm tabular-nums"><input name="description" placeholder="Keterangan" class="rounded-lg border border-slate-300 px-2 py-2 text-sm"><button class="rounded-lg bg-slate-800 px-3 py-2 text-xs font-bold text-white">Tambah utang</button></form>
                        </div>
                        <div>
                            <h4 class="text-xs font-bold uppercase text-slate-500">Riwayat cicilan</h4>
                            <div class="mt-2 space-y-2">@forelse($employee->debtPayments->sortByDesc('payment_date') as $payment)<div class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm"><span><b>{{ $rp($payment->amount) }}</b><small class="block text-slate-500">{{ $payment->period ?: 'Tanpa periode' }} · {{ $payment->source }}</small></span>@if($payment->source === 'manual')<form method="POST" action="{{ route('payroll.payments.delete', $payment) }}" onsubmit="return confirm('Hapus riwayat cicilan ini?')">@csrf @method('DELETE')<input type="hidden" name="period" value="{{ $period->period }}"><button class="text-rose-500">×</button></form>@endif</div>@empty<p class="text-sm text-slate-400">Belum ada cicilan.</p>@endforelse</div>
                            <form method="POST" action="{{ route('payroll.payments.add', $employee) }}" class="mt-3 grid grid-cols-2 gap-2">@csrf<input type="hidden" name="view_period" value="{{ $period->period }}"><input type="date" name="payment_date" value="{{ now()->toDateString() }}" class="rounded-lg border border-slate-300 px-2 py-2 text-sm"><input type="month" name="period" value="{{ $period->period }}" class="rounded-lg border border-slate-300 px-2 py-2 text-sm"><input type="text" inputmode="numeric" data-money name="amount" required placeholder="Jumlah" class="rounded-lg border border-slate-300 px-2 py-2 text-sm tabular-nums"><button class="rounded-lg bg-slate-800 px-3 py-2 text-xs font-bold text-white">Catat cicilan lama</button></form>
                        </div>
                    </div>
                </details>
            </article>
        @empty
            <div class="rounded-2xl border-2 border-dashed border-slate-300 p-10 text-center text-sm text-slate-500">Belum ada karyawan aktif pada periode ini.</div>
        @endforelse
    </div>

    <div class="sticky bottom-3 z-20 rounded-2xl border border-slate-700 bg-slate-900 p-4 text-white shadow-xl">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div><p class="text-xs text-slate-400">Total {{ $rows->count() }} karyawan · harus dibayar <span data-payroll-total-payable>{{ $rp($totalPayable) }}</span></p><p class="text-xl font-extrabold">Gaji bersih <span data-payroll-total-net>{{ $rp($totalNet) }}</span></p></div>
            @if($isCurrent)
                <form method="POST" action="{{ route('payroll.finish') }}" data-payroll-finish-form data-confirm="Selesai gajian {{ $periodLabel }}? Semua perubahan karyawan akan disimpan dahulu, lalu backup immutable dibuat dan payroll berpindah ke bulan berikutnya.">@csrf<button class="rounded-xl bg-emerald-500 px-5 py-3 text-sm font-extrabold text-emerald-950 disabled:cursor-wait disabled:opacity-60" data-payroll-finish-button>✓ Selesai Gajian</button></form>
            @else
                <p class="max-w-md text-xs text-amber-300">Simpan perubahan pada karyawan terkait, lalu gunakan tombol “Terbitkan revisi” agar slip karyawan ikut diperbarui.</p>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function payrollDigits(value) {
    return String(value || '').replace(/[^0-9]/g, '').replace(/^0+(?=\d)/, '');
}

function formatPayrollMoney(input) {
    var cursor = input.selectionStart || 0;
    var digitsBeforeCursor = payrollDigits(input.value.slice(0, cursor)).length;
    var digits = payrollDigits(input.value);
    input.value = digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    if (document.activeElement === input) {
        var seen = 0;
        var nextCursor = input.value.length;
        for (var index = 0; index < input.value.length; index++) {
            if (/\d/.test(input.value[index])) seen++;
            if (seen === digitsBeforeCursor) {
                nextCursor = index + 1;
                break;
            }
        }
        input.setSelectionRange(nextCursor, nextCursor);
    }
}

document.querySelectorAll('[data-money]').forEach(formatPayrollMoney);

document.addEventListener('input', function (event) {
    if (event.target.matches('[data-money]')) formatPayrollMoney(event.target);
});

document.addEventListener('submit', function (event) {
    if (event.target.matches('[data-payroll-entry-form], [data-payroll-finish-form]')) return;
    event.target.querySelectorAll('[data-money]').forEach(function (input) {
        input.value = payrollDigits(input.value);
    });
});

document.addEventListener('click', function (event) {
    var add = event.target.closest('[data-add-deduction]');
    if (add) {
        var list = add.closest('[data-deductions]').querySelector('[data-deduction-list]');
        list.insertAdjacentHTML('beforeend', '<div class="grid grid-cols-[1fr_1fr_auto] gap-2" data-deduction-row><input name="deduction_labels[]" placeholder="Kosan/listrik" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><input type="text" inputmode="numeric" data-money name="deduction_amounts[]" value="0" class="rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums"><button type="button" data-remove-deduction class="px-2 text-rose-500">×</button></div>');
    }
    var remove = event.target.closest('[data-remove-deduction]');
    if (remove) remove.closest('[data-deduction-row]').remove();

    var jump = event.target.closest('[data-payroll-jump]');
    if (jump) {
        var target = document.getElementById(jump.dataset.payrollJump);
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            target.classList.remove('payroll-jump-highlight');
            window.setTimeout(function () { target.classList.add('payroll-jump-highlight'); }, 50);
            window.setTimeout(function () { target.classList.remove('payroll-jump-highlight'); }, 1500);
        }
    }
});

(function () {
    var desktopNav = document.getElementById('payrollEmployeeNav');
    var mobileNav = document.getElementById('payrollMobileNav');
    var pageShell = document.getElementById('payrollPageShell');
    if (!desktopNav && !mobileNav) return;

    var storageKey = 'jj:payroll:navigator-collapsed:v1:account:{{ auth()->id() }}';
    var collapsed = false;
    try { collapsed = localStorage.getItem(storageKey) === '1'; } catch (error) {}

    function applyCollapsed() {
        if (desktopNav) desktopNav.classList.toggle('is-collapsed', collapsed);
        if (mobileNav) mobileNav.classList.toggle('is-collapsed', collapsed);
        if (pageShell) pageShell.classList.toggle('payroll-nav-is-collapsed', collapsed);
        document.querySelectorAll('[data-payroll-nav-toggle]').forEach(function (button) {
            button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            button.setAttribute('aria-label', collapsed ? 'Buka navigasi karyawan' : 'Minimalkan navigasi karyawan');
        });
        document.querySelectorAll('[data-payroll-nav-chevron]').forEach(function (icon) {
            icon.style.transform = collapsed ? 'rotate(180deg)' : '';
        });
    }

    document.querySelectorAll('[data-payroll-nav-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            collapsed = !collapsed;
            try { localStorage.setItem(storageKey, collapsed ? '1' : '0'); } catch (error) {}
            applyCollapsed();
        });
    });
    applyCollapsed();

    var cards = Array.prototype.slice.call(document.querySelectorAll('[data-payroll-employee-card]'));
    var ticking = false;
    var lastActiveId = null;
    function markActiveEmployee() {
        ticking = false;
        if (!cards.length) return;
        var active = cards[0];
        cards.forEach(function (card) {
            if (card.getBoundingClientRect().top <= 190) active = card;
        });
        if (active.id === lastActiveId) return;
        lastActiveId = active.id;
        document.querySelectorAll('[data-payroll-jump]').forEach(function (button) {
            var isActive = button.dataset.payrollJump === active.id;
            button.dataset.active = isActive ? 'true' : 'false';
            if (isActive && button.closest('#payrollMobileNav')) {
                var list = button.parentElement;
                list.scrollTo({ left: Math.max(0, button.offsetLeft - (list.clientWidth / 2) + (button.offsetWidth / 2)), behavior: 'smooth' });
            }
        });
    }
    window.addEventListener('scroll', function () {
        if (ticking) return;
        ticking = true;
        window.requestAnimationFrame(markActiveEmployee);
    }, { passive: true });
    markActiveEmployee();
})();
</script>
<script src="{{ asset('js/payroll-realtime.js') }}?v={{ filemtime(public_path('js/payroll-realtime.js')) }}"></script>
@endpush
