@php
    $createdManually = $attendance->corrections->contains(fn ($correction) => $correction->before === null);
    $hasCorrection = $attendance->corrections->isNotEmpty();
    $evidenceExpired = $attendance->work_date->lt(today()->subDays(60));
    $branchRadius = (int) ($attendance->branch?->geofence_radius_m ?? 0);
    $locationRows = [
        [
            'label' => 'Lokasi masuk',
            'time' => $attendance->clock_in_at,
            'lat' => $attendance->clock_in_lat,
            'lng' => $attendance->clock_in_lng,
            'distance' => $attendance->clock_in_distance_m,
            'accuracy' => $attendance->clock_in_accuracy_m,
            'auto_closed' => false,
        ],
        [
            'label' => 'Lokasi pulang',
            'time' => $attendance->clock_out_at,
            'lat' => $attendance->clock_out_lat,
            'lng' => $attendance->clock_out_lng,
            'distance' => $attendance->clock_out_distance_m,
            'accuracy' => $attendance->clock_out_accuracy_m,
            'auto_closed' => $attendance->auto_closed,
        ],
    ];
@endphp

<div class="mt-3 grid gap-2 sm:grid-cols-2" aria-label="Bukti lokasi absensi">
    @foreach($locationRows as $location)
        @php
            $hasCoordinates = $location['lat'] !== null && $location['lng'] !== null;
            $mapUrl = $hasCoordinates
                ? 'https://www.google.com/maps/search/?api=1&query='.urlencode($location['lat'].','.$location['lng'])
                : null;
            $locationStatus = 'GPS tercatat';
            $locationStatusClass = 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300';
            if ($location['distance'] !== null && $branchRadius > 0) {
                if ($location['distance'] > $branchRadius) {
                    $locationStatus = 'Di luar radius';
                    $locationStatusClass = 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300';
                } elseif ($location['distance'] >= ($branchRadius * 0.75)) {
                    $locationStatus = 'Mendekati batas';
                    $locationStatusClass = 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300';
                } else {
                    $locationStatus = 'Dalam radius';
                }
            }
        @endphp
        <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-3 dark:border-slate-700 dark:bg-slate-800/70">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $location['label'] }}</p>
                    @if($location['time'])
                        <p class="mt-0.5 text-sm font-bold text-slate-800 dark:text-slate-100">
                            @if($location['distance'] !== null)
                                {{ number_format($location['distance'], 0, ',', '.') }} meter dari {{ $attendance->branch?->name ?? 'toko' }}
                            @elseif($hasCoordinates)
                                Koordinat tercatat
                            @else
                                Lokasi tidak tersedia
                            @endif
                        </p>
                    @else
                        <p class="mt-0.5 text-sm font-bold text-slate-500 dark:text-slate-400">Belum absen pulang</p>
                    @endif
                </div>
                @if($hasCoordinates)
                    <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold {{ $locationStatusClass }}">{{ $locationStatus }}</span>
                @endif
            </div>

            @if($location['time'])
                <div class="mt-2 space-y-1 text-[11px] text-slate-500 dark:text-slate-400">
                    @if($hasCoordinates)
                        <p>
                            Akurasi GPS:
                            <strong class="text-slate-700 dark:text-slate-200">
                                {{ $location['accuracy'] !== null ? '±'.number_format($location['accuracy'], 0, ',', '.').' m' : 'tidak direkam' }}
                            </strong>
                        </p>
                        <a href="{{ $mapUrl }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center gap-1 font-bold text-emerald-700 hover:underline dark:text-emerald-400">
                            Lihat di Google Maps <span aria-hidden="true">↗</span>
                        </a>
                    @elseif($location['auto_closed'])
                        <p class="font-semibold text-amber-700 dark:text-amber-300">Auto-close sistem — lokasi pulang tidak direkam.</p>
                    @elseif($createdManually)
                        <p class="font-semibold text-violet-700 dark:text-violet-300">Input manual CEO — lokasi tidak direkam.</p>
                    @elseif($evidenceExpired)
                        <p>Bukti foto dan lokasi sudah dihapus karena melewati masa simpan 60 hari.</p>
                    @elseif($hasCorrection)
                        <p>Waktu pernah dikoreksi manual; bukti lokasi untuk bagian ini tidak tersedia.</p>
                    @else
                        <p>Bukti lokasi tidak tersedia pada data ini.</p>
                    @endif
                </div>
            @endif
        </div>
    @endforeach
</div>
