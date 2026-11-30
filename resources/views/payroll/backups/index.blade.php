@extends('layouts.app')
@section('title', 'Backup Payroll')
@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><a href="{{ route('payroll.index') }}" class="text-sm font-semibold text-slate-500">← Payroll</a><h1 class="mt-1 text-2xl font-extrabold">Backup Payroll</h1><p class="text-sm text-slate-500">Snapshot immutable. Tidak dapat diedit atau dihapus.</p></div>
        <a href="{{ route('payroll.import.form') }}" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Impor JSON</a>
    </div>
    <form method="GET" class="flex gap-2 rounded-xl border border-slate-200 bg-white p-3"><input type="month" name="period" value="{{ request('period') }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><button class="rounded-lg bg-slate-800 px-3 py-2 text-sm font-bold text-white">Filter</button>@if(request('period'))<a href="{{ route('payroll.backups.index') }}" class="px-3 py-2 text-sm text-slate-500">Reset</a>@endif</form>
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        @forelse($backups as $backup)
            <div class="flex flex-col gap-3 border-b border-slate-100 p-4 last:border-0 sm:flex-row sm:items-center sm:justify-between">
                <div><div class="flex flex-wrap items-center gap-2"><b>{{ $backup->label }}</b><span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600">{{ $backup->kind }}</span></div><p class="mt-1 text-xs text-slate-500">Dibuat {{ $backup->created_at->format('d/m/Y H:i') }} oleh {{ $backup->creator_name }} · Editor: {{ collect($backup->editors)->pluck('name')->join(', ') ?: '—' }}</p>@if($backup->note)<p class="mt-1 text-xs text-slate-500">{{ $backup->note }}</p>@endif</div>
                <div class="flex shrink-0 gap-2"><a target="_blank" href="{{ route('payroll.backups.show', $backup) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold">Lihat</a><a href="{{ route('payroll.backups.export', $backup) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold">Ekspor JSON</a><a href="{{ route('payroll.backups.restore', $backup) }}" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-bold text-white">Pulihkan</a></div>
            </div>
        @empty
            <div class="p-10 text-center text-sm text-slate-500">Belum ada backup. Backup dibuat ketika CEO menekan Selesai Gajian atau sebelum restore menimpa periode.</div>
        @endforelse
    </div>
    {{ $backups->links() }}
</div>
@endsection
