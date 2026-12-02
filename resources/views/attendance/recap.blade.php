@extends('layouts.app')

@section('title', 'Rekap Absensi')

@php use App\Services\AttendanceStatusResolver as R; @endphp

@section('content')
    <h1 class="text-xl font-bold mb-4">Rekap Absensi — {{ $month->locale('id')->translatedFormat('F Y') }}</h1>

    <form method="GET" class="flex flex-wrap items-end gap-2 mb-5">
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Bulan</label>
            <input type="month" name="month" value="{{ $month->format('Y-m') }}"
                   class="rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Cabang</label>
            <select name="branch_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                <option value="">Semua</option>
                @foreach($branches as $b)
                    <option value="{{ $b->id }}" @selected(request('branch_id') == $b->id)>{{ $b->name }}</option>
                @endforeach
            </select>
        </div>
        <button class="rounded-lg bg-slate-900 text-white px-4 py-2 text-sm font-semibold">Terapkan</button>
    </form>

    <div id="recap-visibility-controls" class="relative mb-3 hidden justify-end">
        <button type="button" id="recap-visibility-toggle"
                class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50"
                aria-expanded="false" aria-controls="recap-hidden-panel">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path d="M3 3l18 18M10.6 10.7a2 2 0 0 0 2.7 2.7M9.9 4.2A10.8 10.8 0 0 1 12 4c5.5 0 9 5.5 9 5.5a16 16 0 0 1-2.1 2.7M6.6 6.6C4.3 8.1 3 10 3 10s3.5 5.5 9 5.5c1 0 1.9-.2 2.7-.5"/>
            </svg>
            <span>Kelola tampilan</span>
            <span id="recap-hidden-count" class="hidden rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600"></span>
        </button>

        <div id="recap-hidden-panel"
             class="absolute right-0 top-full z-20 mt-2 hidden w-80 max-w-[calc(100vw-2rem)] rounded-xl border border-slate-200 bg-white p-3 shadow-xl">
            <div class="mb-2 flex items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-bold text-slate-800">Karyawan disembunyikan</p>
                    <p class="text-[11px] text-slate-400">Tersimpan khusus untuk akun ini di browser ini.</p>
                </div>
                <button type="button" id="recap-show-all" class="shrink-0 text-xs font-semibold text-emerald-700 hover:underline">
                    Tampilkan semua
                </button>
            </div>
            <div id="recap-hidden-list" class="max-h-64 space-y-1 overflow-y-auto"></div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-slate-500 uppercase tracking-wide bg-slate-50">
                <tr>
                    <th class="px-3 py-3">Karyawan</th>
                    <th class="px-2 py-3">Hadir</th>
                    <th class="px-2 py-3">Telat</th>
                    <th class="px-2 py-3">Off</th>
                    <th class="px-2 py-3">Libur</th>
                    <th class="px-2 py-3" title="Sakit/cuti/izin yang dibayar">Dibayar</th>
                    <th class="px-2 py-3" title="Izin disetujui tapi dipotong gaji">Izin ✕</th>
                    <th class="px-2 py-3">Menunggu</th>
                    <th class="px-2 py-3">Alpha</th>
                    <th class="px-2 py-3" title="Total hari yang dipotong gaji (izin dipotong + alpha)">Potong</th>
                    <th class="px-2 py-3">Jam Kerja</th>
                    <th class="px-2 py-3">Mnt Telat</th>
                    <th class="w-12 px-2 py-3"><span class="sr-only">Tindakan</span></th>
                </tr>
            </thead>
            <tbody id="recap-employee-rows" class="divide-y divide-slate-100">
                @forelse($rows as $row)
                    @php $c = $row['recap']['counts']; @endphp
                    <tr class="group hover:bg-slate-50" data-employee-row data-employee-id="{{ $row['user']->id }}" data-employee-name="{{ $row['user']->name }}">
                        <td class="px-3 py-2.5">
                            <a href="{{ route('attendance.recap.show', ['user' => $row['user'], 'month' => $month->format('Y-m')]) }}"
                               class="font-semibold text-emerald-700 hover:underline">{{ $row['user']->name }}</a>
                            <p class="text-[11px] text-slate-400">{{ $row['user']->role->label() }} · {{ $row['user']->branch?->code ?? '—' }}</p>
                        </td>
                        <td class="px-2 py-2.5">{{ $c[R::HADIR] ?? 0 }}</td>
                        <td class="px-2 py-2.5 {{ ($c[R::TELAT] ?? 0) > 0 ? 'text-amber-600 font-semibold' : '' }}">{{ $c[R::TELAT] ?? 0 }}</td>
                        <td class="px-2 py-2.5">{{ $c[R::OFF] ?? 0 }}</td>
                        <td class="px-2 py-2.5">{{ $c[R::LIBUR_NASIONAL] ?? 0 }}</td>
                        <td class="px-2 py-2.5">{{ $c[R::DIBAYAR] ?? 0 }}</td>
                        <td class="px-2 py-2.5">{{ $c[R::IZIN_DIPOTONG] ?? 0 }}</td>
                        <td class="px-2 py-2.5">{{ $c[R::MENUNGGU] ?? 0 }}</td>
                        <td class="px-2 py-2.5 {{ ($c[R::ALPHA] ?? 0) > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $c[R::ALPHA] ?? 0 }}</td>
                        <td class="px-2 py-2.5 font-bold {{ $row['recap']['deducted_days'] > 0 ? 'text-rose-600' : '' }}">{{ $row['recap']['deducted_days'] }}</td>
                        <td class="px-2 py-2.5">{{ $row['recap']['worked_hours'] }} j</td>
                        <td class="px-2 py-2.5">{{ $row['recap']['late_minutes'] }}</td>
                        <td class="px-2 py-2.5 text-right">
                            <button type="button" data-hide-employee
                                    class="hidden rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700 focus-visible:block focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:opacity-0 sm:transition-opacity sm:group-hover:opacity-100 sm:focus:opacity-100"
                                    title="Sembunyikan {{ $row['user']->name }}" aria-label="Sembunyikan {{ $row['user']->name }}">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path d="M3 3l18 18M10.6 10.7a2 2 0 0 0 2.7 2.7M9.9 4.2A10.8 10.8 0 0 1 12 4c5.5 0 9 5.5 9 5.5a16 16 0 0 1-2.1 2.7M6.6 6.6C4.3 8.1 3 10 3 10s3.5 5.5 9 5.5c1 0 1.9-.2 2.7-.5"/>
                                </svg>
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="13" class="px-4 py-8 text-center text-slate-400">Tidak ada karyawan.</td></tr>
                @endforelse
                <tr id="recap-all-hidden" class="hidden">
                    <td colspan="13" class="px-4 py-10 text-center">
                        <p class="font-semibold text-slate-600">Semua karyawan di tampilan ini disembunyikan.</p>
                        <button type="button" data-show-all-employees class="mt-2 text-sm font-semibold text-emerald-700 hover:underline">Tampilkan semua</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="text-[11px] text-slate-400 mt-2">
        "Potong" = jumlah hari kena potongan gaji (izin dipotong + alpha). Kolom ini yang nanti dipakai payroll (Fase A4).
    </p>
@endsection

@push('scripts')
<script>
(function () {
    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-employee-row]'));
    if (!rows.length) return;

    var storageKey = 'jj:attendance-recap:hidden-employees:v1:account:{{ auth()->id() }}';
    var controls = document.getElementById('recap-visibility-controls');
    var toggle = document.getElementById('recap-visibility-toggle');
    var panel = document.getElementById('recap-hidden-panel');
    var count = document.getElementById('recap-hidden-count');
    var list = document.getElementById('recap-hidden-list');
    var emptyRow = document.getElementById('recap-all-hidden');
    var showAll = document.getElementById('recap-show-all');
    var hiddenEmployees = load();

    function load() {
        try {
            var value = JSON.parse(localStorage.getItem(storageKey) || '{}');
            return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
        } catch (e) {
            return {};
        }
    }

    function save() {
        try { localStorage.setItem(storageKey, JSON.stringify(hiddenEmployees)); } catch (e) {}
    }

    function closePanel() {
        panel.classList.add('hidden');
        toggle.setAttribute('aria-expanded', 'false');
    }

    function renderHiddenList() {
        list.innerHTML = '';
        var entries = Object.keys(hiddenEmployees)
            .map(function (id) { return [id, hiddenEmployees[id]]; })
            .sort(function (a, b) { return String(a[1]).localeCompare(String(b[1]), 'id'); });

        entries.forEach(function (entry) {
            var item = document.createElement('div');
            item.className = 'flex items-center justify-between gap-3 rounded-lg px-2 py-2 hover:bg-slate-50';

            var name = document.createElement('span');
            name.className = 'min-w-0 truncate text-sm text-slate-700';
            name.textContent = entry[1];

            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'shrink-0 text-xs font-semibold text-emerald-700 hover:underline';
            button.textContent = 'Tampilkan';
            button.setAttribute('data-show-employee', entry[0]);
            button.setAttribute('aria-label', 'Tampilkan ' + entry[1]);

            item.appendChild(name);
            item.appendChild(button);
            list.appendChild(item);
        });

        if (!entries.length) {
            var note = document.createElement('p');
            note.className = 'py-4 text-center text-sm text-slate-400';
            note.textContent = 'Belum ada karyawan yang disembunyikan.';
            list.appendChild(note);
        }

        count.textContent = entries.length;
        count.classList.toggle('hidden', entries.length === 0);
        showAll.classList.toggle('hidden', entries.length === 0);
    }

    function applyVisibility() {
        var visible = 0;
        rows.forEach(function (row) {
            var isHidden = Object.prototype.hasOwnProperty.call(hiddenEmployees, row.dataset.employeeId);
            row.classList.toggle('hidden', isHidden);
            if (!isHidden) visible++;
        });
        emptyRow.classList.toggle('hidden', visible !== 0);
        renderHiddenList();
    }

    controls.classList.remove('hidden');
    controls.classList.add('flex');
    rows.forEach(function (row) {
        var button = row.querySelector('[data-hide-employee]');
        button.classList.remove('hidden');
        button.addEventListener('click', function () {
            hiddenEmployees[row.dataset.employeeId] = row.dataset.employeeName;
            save();
            applyVisibility();
        });
    });

    toggle.addEventListener('click', function () {
        var opening = panel.classList.contains('hidden');
        panel.classList.toggle('hidden', !opening);
        toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
    });

    list.addEventListener('click', function (event) {
        var button = event.target.closest('[data-show-employee]');
        if (!button) return;
        delete hiddenEmployees[button.getAttribute('data-show-employee')];
        save();
        applyVisibility();
    });

    function showAllEmployees() {
        hiddenEmployees = {};
        save();
        applyVisibility();
    }

    showAll.addEventListener('click', showAllEmployees);
    document.querySelector('[data-show-all-employees]').addEventListener('click', showAllEmployees);
    document.addEventListener('click', function (event) {
        if (!controls.contains(event.target)) closePanel();
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closePanel();
    });

    applyVisibility();
})();
</script>
@endpush
