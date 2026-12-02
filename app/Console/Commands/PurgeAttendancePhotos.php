<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeAttendancePhotos extends Command
{
    protected $signature = 'attendance:purge-photos';

    protected $description = 'Hapus bukti foto dan GPS absen > 60 hari. Jam, status, dan record absensi tetap disimpan.';

    public function handle(): int
    {
        $evidenceColumns = [
            'clock_in_photo', 'clock_out_photo',
            'clock_in_lat', 'clock_in_lng', 'clock_in_distance_m', 'clock_in_accuracy_m',
            'clock_out_lat', 'clock_out_lng', 'clock_out_distance_m', 'clock_out_accuracy_m',
        ];

        $olds = Attendance::whereDate('work_date', '<', today()->subDays(60))
            ->where(function ($query) use ($evidenceColumns) {
                foreach ($evidenceColumns as $column) {
                    $query->orWhereNotNull($column);
                }
            })
            ->get();

        foreach ($olds as $a) {
            foreach (['clock_in_photo', 'clock_out_photo'] as $col) {
                if ($a->{$col}) {
                    Storage::disk(config('filesystems.default'))->delete($a->{$col});
                }
            }
            $a->update(array_fill_keys($evidenceColumns, null));
        }

        $this->info("Bukti foto dan GPS dibersihkan dari {$olds->count()} record; jam dan status tetap disimpan.");

        return self::SUCCESS;
    }
}
