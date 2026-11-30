@extends('layouts.app')
@section('title', 'Impor / Restore Payroll')
@section('content')
<div class="mx-auto max-w-4xl space-y-5">
    <div><a href="{{ route('payroll.index') }}" class="text-sm font-semibold text-slate-500">← Payroll</a><h1 class="mt-1 text-2xl font-extrabold">Impor / Restore Payroll</h1><p class="text-sm text-slate-500">Seluruh periode tujuan akan diganti. Sistem otomatis membuat backup pengaman sebelum menimpa data yang sudah ada.</p></div>
    @if(!$preview)
        <form method="POST" enctype="multipart/form-data" action="{{ route('payroll.import.preview') }}" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">@csrf<label class="block"><span class="mb-2 block text-sm font-bold">Pilih file JSON</span><input type="file" name="file" accept="application/json,.json" required class="w-full rounded-xl border border-slate-300 p-3 text-sm"></label><p class="mt-2 text-xs text-slate-500">Mendukung backup sistem baru dan format aplikasi mama (`data-contoh.json`).</p><button class="mt-4 rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Baca dan cocokkan akun</button></form>
    @else
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"><b>Perhatian:</b> restore mengganti seluruh isi periode tujuan. Backup sumber tetap immutable. Gaji pokok akun yang dipetakan ikut diperbarui.</div>
        <form method="POST" action="{{ route('payroll.import.apply') }}" class="space-y-4">@csrf<input type="hidden" name="token" value="{{ $token }}">
            <div class="rounded-2xl border border-slate-200 bg-white p-5"><label><span class="mb-1 block text-xs font-bold text-slate-600">Periode tujuan</span><input type="month" name="target_period" value="{{ $preview['period'] ?? now()->format('Y-m') }}" required class="rounded-xl border border-slate-300 px-3 py-2 font-bold"></label>@isset($backup)<p class="mt-2 text-xs text-slate-500">Sumber: {{ $backup->label }}</p>@endisset</div>
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white"><div class="border-b border-slate-200 px-5 py-4"><h2 class="font-extrabold">Pencocokan akun aktif</h2><p class="text-xs text-slate-500">Yang tidak dipetakan tidak masuk data kerja. Pada backup internal, datanya tetap aman di backup sumber.</p></div>@foreach($preview['employees'] ?? [] as $index => $employee)<div class="grid gap-3 border-b border-slate-100 px-5 py-4 last:border-0 sm:grid-cols-2 sm:items-center"><div><b>{{ $employee['payroll_name'] ?? $employee['account_name'] ?? 'Tanpa nama' }}</b><p class="text-xs text-slate-500">Gaji {{ number_format(data_get($employee, 'entry.base_salary', 0), 0, ',', '.') }} · UUID {{ $employee['account_uuid'] ?? 'tidak ada' }}</p></div><select name="mapping[{{ $index }}]" class="rounded-xl border border-slate-300 px-3 py-2 text-sm"><option value="">Arsip saja / jangan masukkan</option>@foreach($users as $user)<option value="{{ $user->id }}" @selected(($preselected[$index] ?? null) === $user->id)>{{ $user->name }} · {{ $user->email }}</option>@endforeach</select></div>@endforeach</div>
            <button onclick="return confirm('Ganti seluruh data periode tujuan dengan hasil impor ini?')" class="rounded-xl bg-rose-700 px-5 py-3 text-sm font-extrabold text-white">Ganti seluruh periode</button>
        </form>
    @endif
</div>
@endsection
