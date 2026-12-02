<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_clock_in_stores_gps_accuracy_without_changing_geofence_flow(): void
    {
        Storage::fake(config('filesystems.default'));
        $branch = $this->branch();
        $staff = $this->user('frontliner', $branch);
        $schedule = WorkSchedule::create(['user_id' => $staff->id, 'effective_from' => '2026-12-01']);
        $schedule->days()->create([
            'day_of_week' => now()->dayOfWeek,
            'clock_in_time' => '08:00',
            'clock_out_time' => '17:00',
        ]);

        $this->actingAs($staff)->post(route('attendance.clockin'), [
            'latitude' => -2.9761,
            'longitude' => 104.7754,
            'accuracy' => 12.7,
            'photo' => 'data:image/jpeg;base64,'.base64_encode('fake-jpeg'),
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendances', [
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'clock_in_accuracy_m' => 13,
            'clock_in_distance_m' => 0,
        ]);
    }

    public function test_attendance_dates_are_displayed_in_indonesian(): void
    {
        $branch = $this->branch();
        $staff = $this->user('frontliner', $branch);

        Attendance::create([
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'work_date' => '2026-12-05',
            'clock_in_at' => '2026-12-05 09:00:00',
        ]);

        $this->actingAs($staff)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertSee('Hari Ini — Sabtu, 05 Desember 2026')
            ->assertSee('05 Des')
            ->assertDontSee('Saturday')
            ->assertDontSee('Dec 2026');
    }

    public function test_attendance_management_pages_use_indonesian_dates(): void
    {
        $branch = $this->branch();
        $ceo = $this->user('ceo', $branch, 'Admin');
        $staff = $this->user('frontliner', $branch, 'Mila');
        WorkSchedule::create([
            'user_id' => $staff->id,
            'effective_from' => '2026-12-05',
        ]);
        $attendance = Attendance::create([
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'work_date' => '2026-12-05',
            'clock_in_at' => '2026-12-05 09:00:00',
        ]);

        $this->actingAs($ceo)
            ->get(route('attendance.recap', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Rekap Absensi — Desember 2026')
            ->assertDontSee('December 2026');

        $this->get(route('attendance.recap.show', [
            'user' => $staff,
            'month' => '2026-12',
        ]))
            ->assertOk()
            ->assertSee('Sab, 05 Des')
            ->assertDontSee('Sat, 05 Dec');

        $this->get(route('attendance.corrections.edit', $attendance))
            ->assertOk()
            ->assertSee('Sabtu, 05 Desember 2026');

        $this->get(route('attendance.schedules'))
            ->assertOk()
            ->assertSee('05 Des 2026');
    }

    public function test_manager_recap_shows_read_only_locations_manual_and_auto_close_labels(): void
    {
        $branch = $this->branch();
        $ceo = $this->user('ceo', $branch, 'Admin');
        $staff = $this->user('frontliner', $branch, 'Mila');

        Attendance::create([
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => '2026-12-01 08:00:00',
            'clock_in_lat' => -2.9762,
            'clock_in_lng' => 104.7755,
            'clock_in_distance_m' => 42,
            'clock_in_accuracy_m' => 9,
            'clock_out_at' => '2026-12-01 17:00:00',
            'clock_out_lat' => -2.97615,
            'clock_out_lng' => 104.77545,
            'clock_out_distance_m' => 18,
            'clock_out_accuracy_m' => 11,
        ]);

        $manual = Attendance::create([
            'user_id' => $staff->id,
            'work_date' => '2026-12-02',
            'clock_in_at' => '2026-12-02 08:00:00',
            'clock_out_at' => '2026-12-02 17:00:00',
        ]);
        $manual->corrections()->create([
            'corrected_by' => $ceo->id,
            'before' => null,
            'after' => ['clock_in_at' => '2026-12-02 08:00:00', 'clock_out_at' => '2026-12-02 17:00:00'],
            'reason' => 'Input manual karena perangkat bermasalah',
            'created_at' => now(),
        ]);

        Attendance::create([
            'user_id' => $staff->id,
            'branch_id' => $branch->id,
            'work_date' => '2026-12-03',
            'clock_in_at' => '2026-12-03 08:00:00',
            'clock_in_lat' => -2.9762,
            'clock_in_lng' => 104.7755,
            'clock_in_distance_m' => 42,
            'clock_out_at' => '2026-12-03 23:49:00',
            'auto_closed' => true,
        ]);

        $response = $this->actingAs($ceo)->get(route('attendance.recap.show', [
            'user' => $staff,
            'month' => '2026-12',
        ]));

        $response->assertOk()
            ->assertSee('42 meter dari Cabang KM 9')
            ->assertSee('18 meter dari Cabang KM 9')
            ->assertSee('Akurasi GPS:')
            ->assertSee('±9 m')
            ->assertSee('Dalam radius')
            ->assertSee('Lihat di Google Maps')
            ->assertSee('Input manual CEO — lokasi tidak direkam.')
            ->assertSee('Auto-close sistem — lokasi pulang tidak direkam.')
            ->assertDontSee('name="clock_in_lat"', false)
            ->assertDontSee('name="clock_out_lat"', false);
    }

    public function test_cleanup_after_60_days_removes_only_photo_and_gps_evidence(): void
    {
        Storage::fake(config('filesystems.default'));
        $branch = $this->branch();
        $staff = $this->user('frontliner', $branch);

        $old = $this->attendanceWithEvidence($staff, $branch, today()->subDays(61)->toDateString(), 'old.jpg');
        $boundary = $this->attendanceWithEvidence($staff, $branch, today()->subDays(60)->toDateString(), 'boundary.jpg');
        Storage::disk(config('filesystems.default'))->put('old.jpg', 'old');
        Storage::disk(config('filesystems.default'))->put('boundary.jpg', 'boundary');

        $this->artisan('attendance:purge-photos')
            ->expectsOutput('Bukti foto dan GPS dibersihkan dari 1 record; jam dan status tetap disimpan.')
            ->assertSuccessful();

        $old->refresh();
        $this->assertNotNull($old->clock_in_at);
        $this->assertNotNull($old->clock_out_at);
        $this->assertNull($old->clock_in_photo);
        $this->assertNull($old->clock_in_lat);
        $this->assertNull($old->clock_in_distance_m);
        $this->assertNull($old->clock_in_accuracy_m);
        Storage::disk(config('filesystems.default'))->assertMissing('old.jpg');

        $boundary->refresh();
        $this->assertSame('boundary.jpg', $boundary->clock_in_photo);
        $this->assertNotNull($boundary->clock_in_lat);
        Storage::disk(config('filesystems.default'))->assertExists('boundary.jpg');
    }

    private function attendanceWithEvidence(User $user, Branch $branch, string $date, string $photo): Attendance
    {
        return Attendance::create([
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'work_date' => $date,
            'clock_in_at' => $date.' 08:00:00',
            'clock_in_lat' => -2.9762,
            'clock_in_lng' => 104.7755,
            'clock_in_distance_m' => 42,
            'clock_in_accuracy_m' => 9,
            'clock_in_photo' => $photo,
            'clock_out_at' => $date.' 17:00:00',
            'clock_out_lat' => -2.97615,
            'clock_out_lng' => 104.77545,
            'clock_out_distance_m' => 18,
            'clock_out_accuracy_m' => 11,
        ]);
    }

    private function branch(): Branch
    {
        return Branch::create([
            'name' => 'Cabang KM 9',
            'code' => 'KM9',
            'latitude' => -2.9761,
            'longitude' => 104.7754,
            'geofence_radius_m' => 150,
        ]);
    }

    private function user(string $role, Branch $branch, string $name = 'Karyawan'): User
    {
        return User::factory()->create([
            'name' => $name,
            'role' => $role,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
    }
}
