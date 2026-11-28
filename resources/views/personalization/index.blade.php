@extends('layouts.app')

@section('title', 'Personalisasi')

@section('content')
    <div class="mx-auto max-w-4xl">
        <div class="mb-6">
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-600">Pengaturan</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Personalisasi</h1>
            <p class="mt-1 text-sm text-slate-500">Atur tampilan sesuai kenyamananmu tanpa mengubah desain default pengguna lain.</p>
        </div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="appearance-title">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
                <h2 id="appearance-title" class="font-bold text-slate-900">Mode tampilan</h2>
                <p class="mt-1 text-sm text-slate-500">Perubahan langsung diterapkan dan tersimpan khusus untuk akun ini di browser ini.</p>
            </div>

            <fieldset class="grid gap-4 p-5 sm:grid-cols-3 sm:p-6">
                <legend class="sr-only">Pilih mode tampilan</legend>

                <label class="group cursor-pointer">
                    <input type="radio" name="theme" value="system" class="peer sr-only">
                    <span class="block rounded-xl border-2 border-slate-200 p-3 transition hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:ring-4 peer-checked:ring-emerald-500/10">
                        <span class="flex h-28 overflow-hidden rounded-lg border border-slate-200" aria-hidden="true">
                            <span class="theme-preview-light w-1/2 bg-slate-50 p-2">
                                <span class="block h-2 w-8 rounded bg-slate-300"></span>
                                <span class="mt-3 block h-12 rounded bg-white shadow-sm"></span>
                            </span>
                            <span class="w-1/2 bg-slate-900 p-2">
                                <span class="block h-2 w-8 rounded bg-slate-600"></span>
                                <span class="mt-3 block h-12 rounded bg-slate-800"></span>
                            </span>
                        </span>
                        <span class="mt-3 flex items-center justify-between gap-2">
                            <span>
                                <span class="block text-sm font-bold text-slate-800">Ikuti sistem</span>
                                <span class="block text-xs text-slate-400">Menyesuaikan perangkat</span>
                            </span>
                            <span class="h-5 w-5 rounded-full border-2 border-slate-300 bg-white peer-checked:border-emerald-500"></span>
                        </span>
                    </span>
                </label>

                <label class="group cursor-pointer">
                    <input type="radio" name="theme" value="light" class="peer sr-only">
                    <span class="block rounded-xl border-2 border-slate-200 p-3 transition hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:ring-4 peer-checked:ring-emerald-500/10">
                        <span class="theme-preview-light block h-28 rounded-lg border border-slate-200 bg-slate-50 p-3" aria-hidden="true">
                            <span class="block h-2 w-12 rounded bg-slate-300"></span>
                            <span class="mt-3 block h-14 rounded bg-white shadow-sm"></span>
                        </span>
                        <span class="mt-3 flex items-center justify-between gap-2">
                            <span>
                                <span class="block text-sm font-bold text-slate-800">Terang</span>
                                <span class="block text-xs text-slate-400">Tampilan default terang</span>
                            </span>
                            <svg class="h-5 w-5 text-amber-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>
                            </svg>
                        </span>
                    </span>
                </label>

                <label class="group cursor-pointer">
                    <input type="radio" name="theme" value="dark" class="peer sr-only">
                    <span class="block rounded-xl border-2 border-slate-200 p-3 transition hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:ring-4 peer-checked:ring-emerald-500/10">
                        <span class="block h-28 rounded-lg border border-slate-700 bg-slate-900 p-3" aria-hidden="true">
                            <span class="block h-2 w-12 rounded bg-slate-600"></span>
                            <span class="mt-3 block h-14 rounded bg-slate-800 shadow-sm"></span>
                        </span>
                        <span class="mt-3 flex items-center justify-between gap-2">
                            <span>
                                <span class="block text-sm font-bold text-slate-800">Gelap</span>
                                <span class="block text-xs text-slate-400">Nyaman di cahaya rendah</span>
                            </span>
                            <svg class="h-5 w-5 text-indigo-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path d="M21 12.8A8.5 8.5 0 1 1 11.2 3 6.7 6.7 0 0 0 21 12.8z"/>
                            </svg>
                        </span>
                    </span>
                </label>
            </fieldset>

            <div class="flex items-center gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3 text-xs text-slate-500 sm:px-6" aria-live="polite">
                <svg class="h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M20 6 9 17l-5-5"/>
                </svg>
                <span id="theme-status">Preferensi tampilan siap digunakan.</span>
            </div>
        </section>

        <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="ui-style-title">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
                <h2 id="ui-style-title" class="font-bold text-slate-900">Gaya tampilan</h2>
                <p class="mt-1 text-sm text-slate-500">Pilih karakter warna antarmuka. Stylish dan Pastel aktif hanya saat tampilan terang.</p>
            </div>

            <fieldset class="grid gap-4 p-5 sm:grid-cols-3 sm:p-6">
                <legend class="sr-only">Pilih gaya tampilan</legend>

                <label class="group cursor-pointer">
                    <input type="radio" name="ui_style" value="default" class="peer sr-only">
                    <span class="block rounded-xl border-2 border-slate-200 p-3 transition hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:ring-4 peer-checked:ring-emerald-500/10">
                        <span class="flex h-28 overflow-hidden rounded-lg border border-slate-200" style="background:#f1f5f9" aria-hidden="true">
                            <span class="w-8 p-2" style="background:#0f172a">
                                <span class="mx-auto block h-3 w-3 rounded" style="background:#10b981"></span>
                                <span class="mx-auto mt-4 block h-2 w-2 rounded-full" style="background:#94a3b8"></span>
                                <span class="mx-auto mt-3 block h-2 w-2 rounded-full" style="background:#94a3b8"></span>
                            </span>
                            <span class="flex-1 p-2">
                                <span class="block h-3 rounded" style="background:#fff"></span>
                                <span class="mt-2 block h-12 rounded" style="background:#fff;box-shadow:0 2px 8px rgba(15,23,42,.08)"></span>
                                <span class="mt-2 block h-2 w-2/3 rounded" style="background:#cbd5e1"></span>
                            </span>
                        </span>
                        <span class="mt-3 block">
                            <span class="block text-sm font-bold text-slate-800">Default</span>
                            <span class="block text-xs text-slate-400">Bersih dan familiar</span>
                        </span>
                    </span>
                </label>

                <label class="group cursor-pointer">
                    <input type="radio" name="ui_style" value="stylish" class="peer sr-only">
                    <span class="block rounded-xl border-2 border-slate-200 p-3 transition hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:ring-4 peer-checked:ring-emerald-500/10">
                        <span class="flex h-28 overflow-hidden rounded-lg border" style="border-color:#c4b5fd;background:linear-gradient(135deg,#eef2ff,#ecfeff 55%,#fff7ed)" aria-hidden="true">
                            <span class="w-8 p-2" style="background:linear-gradient(180deg,#4338ca,#7c3aed 55%,#0891b2)">
                                <span class="mx-auto block h-3 w-3 rounded" style="background:#fb7185"></span>
                                <span class="mx-auto mt-4 block h-2 w-2 rounded-full" style="background:#fef3c7"></span>
                                <span class="mx-auto mt-3 block h-2 w-2 rounded-full" style="background:#a5f3fc"></span>
                            </span>
                            <span class="flex-1 p-2">
                                <span class="block h-3 rounded" style="background:rgba(255,255,255,.82)"></span>
                                <span class="mt-2 grid grid-cols-2 gap-2">
                                    <span class="block h-12 rounded" style="background:#ede9fe;box-shadow:0 4px 10px rgba(79,70,229,.14)"></span>
                                    <span class="block h-12 rounded" style="background:#cffafe;box-shadow:0 4px 10px rgba(8,145,178,.12)"></span>
                                </span>
                                <span class="mt-2 block h-2 w-2/3 rounded" style="background:#fda4af"></span>
                            </span>
                        </span>
                        <span class="mt-3 block">
                            <span class="block text-sm font-bold text-slate-800">Stylish</span>
                            <span class="block text-xs text-slate-400">Modern dan penuh warna</span>
                        </span>
                    </span>
                </label>

                <label class="group cursor-pointer">
                    <input type="radio" name="ui_style" value="pastel" class="peer sr-only">
                    <span class="block rounded-xl border-2 border-slate-200 p-3 transition hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:ring-4 peer-checked:ring-emerald-500/10">
                        <span class="flex h-28 overflow-hidden rounded-lg border" style="border-color:#e9d5d9;background:linear-gradient(135deg,#fff7ed,#fdf2f8 55%,#f0fdf4)" aria-hidden="true">
                            <span class="w-8 p-2" style="background:#766a8f">
                                <span class="mx-auto block h-3 w-3 rounded" style="background:#a8d5ba"></span>
                                <span class="mx-auto mt-4 block h-2 w-2 rounded-full" style="background:#f6c9c7"></span>
                                <span class="mx-auto mt-3 block h-2 w-2 rounded-full" style="background:#d8cef0"></span>
                            </span>
                            <span class="flex-1 p-2">
                                <span class="block h-3 rounded" style="background:rgba(255,253,250,.9)"></span>
                                <span class="mt-2 grid grid-cols-2 gap-2">
                                    <span class="block h-12 rounded" style="background:#e8ddf5;box-shadow:0 4px 10px rgba(118,106,143,.10)"></span>
                                    <span class="block h-12 rounded" style="background:#d9efe2;box-shadow:0 4px 10px rgba(93,133,109,.10)"></span>
                                </span>
                                <span class="mt-2 block h-2 w-2/3 rounded" style="background:#f3c8ad"></span>
                            </span>
                        </span>
                        <span class="mt-3 block">
                            <span class="block text-sm font-bold text-slate-800">Pastel</span>
                            <span class="block text-xs text-slate-400">Lembut dan menenangkan</span>
                        </span>
                    </span>
                </label>
            </fieldset>

            <div class="flex items-center gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3 text-xs text-slate-500 sm:px-6" aria-live="polite">
                <svg class="h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M20 6 9 17l-5-5"/>
                </svg>
                <span id="ui-style-status">Gaya tampilan siap digunakan.</span>
            </div>
        </section>

        <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="font-size-title">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
                <h2 id="font-size-title" class="font-bold text-slate-900">Ukuran tulisan</h2>
                <p class="mt-1 text-sm text-slate-500">Perbesar tulisan sekaligus ruang komponen secara proporsional agar tetap nyaman dibaca.</p>
            </div>

            <fieldset class="grid gap-4 p-5 sm:grid-cols-3 sm:p-6">
                <legend class="sr-only">Pilih ukuran tulisan</legend>

                <label class="group cursor-pointer">
                    <input type="radio" name="font_size" value="standard" class="peer sr-only">
                    <span class="flex min-h-32 flex-col justify-between rounded-xl border-2 border-slate-200 p-4 transition hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:ring-4 peer-checked:ring-emerald-500/10">
                        <span class="text-slate-800" style="font-size:16px;line-height:1.4" aria-hidden="true">Aa <strong>Teks contoh</strong></span>
                        <span class="mt-5">
                            <span class="block text-sm font-bold text-slate-800">Standar</span>
                            <span class="block text-xs text-slate-400">100% · Tampilan default</span>
                        </span>
                    </span>
                </label>

                <label class="group cursor-pointer">
                    <input type="radio" name="font_size" value="comfortable" class="peer sr-only">
                    <span class="flex min-h-32 flex-col justify-between rounded-xl border-2 border-slate-200 p-4 transition hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:ring-4 peer-checked:ring-emerald-500/10">
                        <span class="text-slate-800" style="font-size:17.6px;line-height:1.4" aria-hidden="true">Aa <strong>Teks contoh</strong></span>
                        <span class="mt-5">
                            <span class="block text-sm font-bold text-slate-800">Nyaman</span>
                            <span class="block text-xs text-slate-400">110% · Lebih mudah dibaca</span>
                        </span>
                    </span>
                </label>

                <label class="group cursor-pointer">
                    <input type="radio" name="font_size" value="large" class="peer sr-only">
                    <span class="flex min-h-32 flex-col justify-between rounded-xl border-2 border-slate-200 p-4 transition hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:ring-4 peer-checked:ring-emerald-500/10">
                        <span class="text-slate-800" style="font-size:19.2px;line-height:1.4" aria-hidden="true">Aa <strong>Teks contoh</strong></span>
                        <span class="mt-5">
                            <span class="block text-sm font-bold text-slate-800">Besar</span>
                            <span class="block text-xs text-slate-400">120% · Paling jelas</span>
                        </span>
                    </span>
                </label>
            </fieldset>

            <div class="flex items-center gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3 text-xs text-slate-500 sm:px-6" aria-live="polite">
                <svg class="h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M20 6 9 17l-5-5"/>
                </svg>
                <span id="font-size-status">Ukuran tulisan siap digunakan.</span>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var theme = window.jjTheme;
    var choices = document.querySelectorAll('input[name="theme"]');
    var status = document.getElementById('theme-status');
    var labels = { system: 'Ikuti sistem', light: 'Terang', dark: 'Gelap' };

    if (theme && choices.length) {
        var syncTheme = function () {
            var current = theme.get();
            choices.forEach(function (input) { input.checked = input.value === current; });
            status.textContent = 'Mode aktif: ' + labels[current] + '.';
        };

        choices.forEach(function (input) {
            input.addEventListener('change', function () {
                if (!input.checked) return;
                theme.set(input.value);
                syncTheme();
            });
        });
        window.addEventListener('jj:theme-changed', syncTheme);
        syncTheme();
    }

    var uiStyle = window.jjUiStyle;
    var styleChoices = document.querySelectorAll('input[name="ui_style"]');
    var styleStatus = document.getElementById('ui-style-status');
    var styleLabels = { default: 'Default', stylish: 'Stylish', pastel: 'Pastel' };

    if (uiStyle && styleChoices.length) {
        var syncUiStyle = function () {
            var current = uiStyle.get();
            var isDark = document.documentElement.classList.contains('dark');
            styleChoices.forEach(function (input) { input.checked = input.value === current; });

            if (isDark && current !== 'default') {
                styleStatus.textContent = styleLabels[current] + ' tersimpan. Mode gelap sementara memakai Default; gaya ini kembali saat mode terang.';
            } else {
                styleStatus.textContent = 'Gaya aktif: ' + (isDark ? 'Default Gelap' : styleLabels[current]) + '.';
            }
        };

        styleChoices.forEach(function (input) {
            input.addEventListener('change', function () {
                if (!input.checked) return;
                uiStyle.set(input.value);
                syncUiStyle();
            });
        });
        window.addEventListener('jj:ui-style-changed', syncUiStyle);
        window.addEventListener('jj:effective-theme-changed', syncUiStyle);
        syncUiStyle();
    }

    var fontSize = window.jjFontSize;
    var fontChoices = document.querySelectorAll('input[name="font_size"]');
    var fontStatus = document.getElementById('font-size-status');
    var fontLabels = { standard: 'Standar (100%)', comfortable: 'Nyaman (110%)', large: 'Besar (120%)' };

    if (fontSize && fontChoices.length) {
        var syncFontSize = function () {
            var current = fontSize.get();
            fontChoices.forEach(function (input) { input.checked = input.value === current; });
            fontStatus.textContent = 'Ukuran aktif: ' + fontLabels[current] + '.';
        };

        fontChoices.forEach(function (input) {
            input.addEventListener('change', function () {
                if (!input.checked) return;
                fontSize.set(input.value);
                syncFontSize();
            });
        });
        syncFontSize();
    }
})();
</script>
@endpush
