<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\PayrollAudit;
use App\Models\PayrollBackup;
use App\Models\PayrollEmployee;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Models\UserDeletionAudit;
use App\Services\ManualPayrollService;
use App\Services\PayrollBackupService;
use App\Services\PayrollCalculator;
use App\Services\PayrollImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PayrollSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-29 19:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_payroll_is_restricted_to_ceo(): void
    {
        $ceo = $this->user('ceo');
        $finance = $this->user('kepala_keuangan');

        $this->actingAs($ceo)->get(route('payroll.index'))->assertOk();
        $this->actingAs($finance)->get(route('payroll.index'))->assertForbidden();
    }

    public function test_manual_calculation_finish_and_historical_revision_are_preserved(): void
    {
        $ceo = $this->user('ceo', ['name' => 'Boss']);
        $staff = $this->user('frontliner', ['name' => 'Alvin', 'base_salary' => 2_500_000]);
        $this->actingAs($ceo);

        $this->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('payroll.index'));

        $employee = PayrollEmployee::where('user_id', $staff->id)->firstOrFail();
        $period = PayrollPeriod::where('period', '2026-11')->firstOrFail();
        $entry = PayrollEntry::where('payroll_period_id', $period->id)->firstOrFail();
        $this->get(route('payroll.index'))
            ->assertOk()
            ->assertSee('payrollEmployeeNav', false)
            ->assertSee('Rangkuman A4')
            ->assertSee('data-money', false)
            ->assertSee('data-payroll-entry-form', false)
            ->assertSee('Rincian perhitungan gaji')
            ->assertSee('data-payroll-off-formula', false)
            ->assertSee('data-payroll-debt-after', false)
            ->assertSee('payroll-realtime.js', false);

        $this->post(route('payroll.debts.add', $employee), [
            'period' => '2026-11',
            'debt_date' => '2026-01-10',
            'amount' => 6_000_000,
            'description' => 'Pinjaman motor',
        ])->assertSessionHasNoErrors();
        $this->post(route('payroll.payments.add', $employee), [
            'view_period' => '2026-11',
            'payment_date' => '2026-10-31',
            'period' => '2026-10',
            'amount' => 1_000_000,
            'description' => 'Cicilan lama',
        ])->assertSessionHasNoErrors();

        $payload = $this->entryPayload([
            'payroll_name' => 'Alvin Bernafi',
            'base_salary' => '3.000.000',
            'diligence_pay' => '200.000',
            'overtime_pay' => '450.000',
            'incentive_pay' => '250.000',
            'off_days' => 7,
            'off_deduction_rate' => '150.000',
            'debt_deduction' => '500.000',
            'routine_installment' => '500.000',
            'deduction_labels' => ['Kosan', 'Listrik'],
            'deduction_amounts' => ['500.000', '75.000'],
        ]);
        $this->putJson(route('payroll.entries.update', $entry), $payload)
            ->assertOk()
            ->assertJsonPath('calculation.net', 2_175_000)
            ->assertJsonStructure(['message', 'calculation', 'saved_at']);

        $entry->refresh();
        $calculation = app(PayrollCalculator::class)->calculate($entry, $period->fresh());
        $this->assertSame(450_000, $calculation['off_deduction']);
        $this->assertSame(0, $calculation['diligence_received']);
        $this->assertSame(575_000, $calculation['other_deductions']);
        $this->assertSame(2_175_000, $calculation['net']);
        $this->assertSame(3_000_000, $staff->fresh()->base_salary);
        $this->assertDatabaseHas('payroll_audits', [
            'event' => 'entry.updated',
            'actor_id' => $ceo->id,
            'period' => '2026-11',
            'employee_name' => 'Alvin Bernafi',
        ]);

        $this->post(route('payroll.finish'))->assertRedirect();
        $this->assertDatabaseHas('payroll_backups', ['period' => '2026-11', 'revision' => 1, 'kind' => 'monthly']);
        $backup = PayrollBackup::where('period', '2026-11')->firstOrFail();
        try {
            $backup->update(['label' => 'Tidak boleh berubah']);
            $this->fail('Backup payroll semestinya tidak dapat diubah.');
        } catch (\LogicException) {
            $this->assertNotSame('Tidak boleh berubah', $backup->fresh()->label);
        }
        $this->assertDatabaseHas('payroll_debt_payments', [
            'payroll_employee_id' => $employee->id,
            'payroll_period_id' => $period->id,
            'source' => 'payroll',
            'amount' => 500_000,
        ]);
        $this->assertDatabaseHas('payroll_settings', ['current_period' => '2026-12']);

        // Perubahan periode lama hanya mengubah snapshot periode itu, bukan master gaji saat ini.
        $this->put(route('payroll.entries.update', $entry), $this->entryPayload([
            ...$payload,
            'base_salary' => 2_900_000,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(3_000_000, $staff->fresh()->base_salary);

        $this->post(route('payroll.finish'))->assertRedirect();
        $this->assertDatabaseHas('payroll_backups', ['period' => '2026-11', 'revision' => 2, 'kind' => 'revision']);
        $this->assertDatabaseHas('payroll_backups', ['period' => '2026-12', 'revision' => 1, 'kind' => 'monthly']);
        $this->assertSame(2, PayrollBackup::where('period', '2026-11')->count());
        $this->assertSame(2, PayrollAudit::where('event', 'payroll.finished')->count());
    }

    public function test_import_replaces_whole_period_creates_pre_restore_backup_and_updates_master_salary(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['name' => 'Alvin', 'base_salary' => 1_000_000]);
        $this->actingAs($ceo);
        $this->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();

        $importer = app(PayrollImportService::class);
        $payload = $importer->normalize([
            'namaToko' => 'Justin Jaya Store',
            'periode' => '2026-08',
            'jatahOff' => 4,
            'potonganPerOff' => 100_000,
            'kerajinanHangus' => true,
            'karyawan' => [[
                'nama' => 'Alvin Bernafi',
                'gajiPokok' => 3_250_000,
                'kerajinan' => 200_000,
                'lembur' => 100_000,
                'insentif' => 50_000,
                'offDay' => 2,
                'potonganLain' => [['ket' => 'Kosan', 'jumlah' => 500_000]],
                'utang' => [['jumlah' => 1_000_000, 'ket' => 'Kasbon']],
                'cicilan' => [['jumlah' => 100_000]],
                'potongKasbon' => 200_000,
                'cicilanRutin' => 200_000,
            ]],
        ]);

        $period = $importer->apply($payload, [0 => $staff->id], '2026-11', $ceo);

        $this->assertSame(1, $period->entries()->count());
        $this->assertDatabaseHas('payroll_backups', ['period' => '2026-11', 'kind' => 'pre_restore']);
        $this->assertDatabaseHas('payroll_entries', [
            'payroll_period_id' => $period->id,
            'user_id' => $staff->id,
            'payroll_name' => 'Alvin Bernafi',
            'base_salary' => 3_250_000,
        ]);
        $this->assertSame(3_250_000, $staff->fresh()->base_salary);
        $this->assertDatabaseHas('payroll_audits', ['event' => 'period.imported', 'period' => '2026-11']);
    }

    public function test_removed_employee_is_excluded_from_current_print_and_backup_but_past_period_is_preserved(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['name' => 'Sensen', 'base_salary' => 3_000_000]);
        $this->actingAs($ceo);
        $this->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();

        $payroll = app(ManualPayrollService::class);
        $employee = PayrollEmployee::where('user_id', $staff->id)->firstOrFail();
        $current = PayrollPeriod::where('period', '2026-11')->firstOrFail();
        $past = $payroll->period('2026-10', $ceo);
        $pastEntry = $payroll->ensureEntry($employee, $past, $ceo);
        $currentEntry = PayrollEntry::where('payroll_period_id', $current->id)
            ->where('payroll_employee_id', $employee->id)
            ->firstOrFail();

        $this->delete(route('payroll.employees.remove', $employee))->assertSessionHasNoErrors();

        $this->assertFalse($employee->fresh()->is_enrolled);
        $this->assertFalse($currentEntry->fresh()->is_included);
        $this->assertTrue($pastEntry->fresh()->is_included);
        $this->get(route('payroll.print', ['period' => '2026-11', 'type' => 'summary']))
            ->assertOk()
            ->assertDontSee('Sensen');
        $this->get(route('payroll.print', ['period' => '2026-11', 'type' => 'slips']))
            ->assertOk()
            ->assertDontSee('Sensen');
        $this->get(route('payroll.print', ['period' => '2026-10', 'type' => 'summary']))
            ->assertOk()
            ->assertSee('Sensen');

        $currentSnapshot = app(PayrollBackupService::class)->snapshot($current->fresh());
        $this->assertCount(0, $currentSnapshot['employees']);

        $this->post(route('payroll.employees.add'), ['user_id' => $staff->id])->assertSessionHasNoErrors();
        $this->assertTrue($currentEntry->fresh()->is_included);
        $this->get(route('payroll.print', ['period' => '2026-11', 'type' => 'summary']))
            ->assertOk()
            ->assertSee('Sensen');
    }

    public function test_user_management_salary_change_updates_the_active_payroll_entry_and_audit(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['name' => 'Alvin', 'base_salary' => 2_000_000]);
        $this->actingAs($ceo);
        $this->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();

        $this->put(route('users.update', $staff), [
            'name' => $staff->name,
            'email' => $staff->email,
            'phone' => $staff->phone,
            'role' => $staff->role->value,
            'branch_id' => $staff->branch_id,
            'branch_ids' => [$staff->branch_id],
            'base_salary' => 2_750_000,
            'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));

        $employee = PayrollEmployee::where('user_id', $staff->id)->firstOrFail();
        $entry = PayrollEntry::where('payroll_employee_id', $employee->id)->firstOrFail();
        $this->assertSame(2_750_000, $staff->fresh()->base_salary);
        $this->assertSame(2_750_000, $entry->fresh()->base_salary);
        $this->assertDatabaseHas('payroll_audits', [
            'event' => 'entry.base_salary_synced',
            'actor_id' => $ceo->id,
            'period' => '2026-11',
            'payroll_employee_id' => $employee->id,
        ]);
    }

    public function test_account_rename_syncs_current_payroll_identity_and_survives_reenrollment(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['name' => 'akun 1', 'email' => 'akun1@example.test']);
        $this->actingAs($ceo);
        $this->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();

        $employee = PayrollEmployee::where('user_id', $staff->id)->firstOrFail();
        $currentEntry = PayrollEntry::where('payroll_employee_id', $employee->id)->firstOrFail();
        $past = app(ManualPayrollService::class)->period('2026-10', $ceo);
        $pastEntry = app(ManualPayrollService::class)->ensureEntry($employee, $past, $ceo);

        $this->put(route('users.update', $staff), $this->userPayload($staff, [
            'name' => 'Jane',
            'email' => 'jane@example.test',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Jane', $employee->fresh()->display_name);
        $this->assertDatabaseHas('payroll_entries', [
            'id' => $currentEntry->id,
            'account_name' => 'Jane',
            'payroll_name' => 'Jane',
            'account_uuid' => $staff->payroll_uuid,
        ]);
        $this->assertDatabaseHas('payroll_entries', [
            'id' => $pastEntry->id,
            'account_name' => 'akun 1',
            'payroll_name' => 'akun 1',
        ]);
        $this->get(route('payroll.index'))->assertOk()->assertSee('Akun: Jane');

        $this->delete(route('payroll.employees.remove', $employee))->assertSessionHasNoErrors();
        $this->post(route('payroll.employees.add'), ['user_id' => $staff->id])->assertSessionHasNoErrors();
        $this->assertSame('Jane', $currentEntry->fresh()->account_name);
        $this->assertSame('Jane', $currentEntry->fresh()->payroll_name);
        $this->assertTrue($currentEntry->fresh()->is_included);
        $this->assertDatabaseHas('payroll_audits', [
            'event' => 'entry.account_identity_synced',
            'period' => '2026-11',
            'payroll_employee_id' => $employee->id,
        ]);
    }

    public function test_account_rename_preserves_custom_print_name_across_finish_and_reenrollment(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['name' => 'akun 1']);
        $this->actingAs($ceo);
        $this->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();

        $employee = PayrollEmployee::where('user_id', $staff->id)->firstOrFail();
        $entry = PayrollEntry::where('payroll_employee_id', $employee->id)->firstOrFail();
        $this->putJson(route('payroll.entries.update', $entry), $this->entryPayload([
            'payroll_name' => 'Jane Amelia (Nama Cetak)',
            'base_salary' => 2_500_000,
        ]))->assertOk();

        $this->put(route('users.update', $staff), $this->userPayload($staff, [
            'name' => 'Jane',
            'email' => 'jane-custom@example.test',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Jane Amelia (Nama Cetak)', $employee->fresh()->display_name);
        $this->assertSame('Jane Amelia (Nama Cetak)', $entry->fresh()->payroll_name);
        $this->assertSame('Jane', $entry->fresh()->account_name);

        $this->delete(route('payroll.employees.remove', $employee))->assertSessionHasNoErrors();
        $this->post(route('payroll.employees.add'), ['user_id' => $staff->id])->assertSessionHasNoErrors();
        $this->assertSame('Jane Amelia (Nama Cetak)', $entry->fresh()->payroll_name);

        $this->post(route('payroll.finish'))->assertRedirect();
        $nextEntry = PayrollEntry::where('payroll_employee_id', $employee->id)
            ->whereHas('payrollPeriod', fn ($query) => $query->where('period', '2026-12'))
            ->firstOrFail();
        $this->assertSame('Jane', $nextEntry->account_name);
        $this->assertSame('Jane Amelia (Nama Cetak)', $nextEntry->payroll_name);
        $this->assertDatabaseHas('payroll_publications', [
            'period' => '2026-11',
            'user_id' => $staff->id,
            'employee_name' => 'Jane Amelia (Nama Cetak)',
        ]);
    }

    public function test_payroll_page_self_heals_identity_that_was_stale_before_the_fix(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['name' => 'akun 1']);
        $this->actingAs($ceo);
        $this->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();

        $employee = PayrollEmployee::where('user_id', $staff->id)->firstOrFail();
        $entry = PayrollEntry::where('payroll_employee_id', $employee->id)->firstOrFail();

        // Simulasikan data server lama: nama akun berubah sebelum sinkronisasi payroll tersedia.
        $staff->update(['name' => 'John Doe']);
        $this->assertSame('akun 1', $employee->fresh()->display_name);
        $this->assertSame('akun 1', $entry->fresh()->account_name);

        $this->get(route('payroll.index'))
            ->assertOk()
            ->assertSee('John Doe')
            ->assertSee('Role: Frontliner')
            ->assertSee('Akun: John Doe');

        $this->assertSame('John Doe', $employee->fresh()->display_name);
        $this->assertSame('John Doe', $entry->fresh()->account_name);
        $this->assertSame('John Doe', $entry->fresh()->payroll_name);
        $this->assertDatabaseHas('payroll_audits', [
            'event' => 'entry.account_identity_synced',
            'period' => '2026-11',
            'payroll_employee_id' => $employee->id,
        ]);
    }

    public function test_account_soft_delete_restore_and_strict_hard_delete_are_audited(): void
    {
        $ceo = $this->user('ceo', ['password' => 'password']);
        $staff = $this->user('frontliner', ['name' => 'Akun Percobaan']);
        $this->actingAs($ceo);

        $this->delete(route('users.destroy', $staff), ['reason' => 'Sudah tidak bekerja'])
            ->assertSessionHasNoErrors();
        $this->assertSoftDeleted('users', ['id' => $staff->id]);
        $this->assertDatabaseHas('user_deletion_audits', [
            'subject_user_id' => $staff->id,
            'actor_id' => $ceo->id,
            'action' => 'soft_deleted',
        ]);

        $this->patch(route('users.restore', $staff->id), ['reason' => 'Kembali bekerja'])
            ->assertSessionHasNoErrors();
        $this->assertNotSoftDeleted('users', ['id' => $staff->id]);

        $this->delete(route('users.destroy', $staff), ['reason' => 'Akun duplikat'])
            ->assertSessionHasNoErrors();
        $this->delete(route('users.force-delete', $staff->id), [
            'reason' => 'Akun percobaan duplikat dan aman dihapus',
            'confirmation_name' => 'Akun Percobaan',
            'password' => 'password',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
        $this->assertDatabaseHas('user_deletion_audits', [
            'subject_user_id' => $staff->id,
            'action' => 'hard_deleted',
            'subject_name' => 'Akun Percobaan',
        ]);
        $this->assertSame(4, UserDeletionAudit::where('subject_user_id', $staff->id)->count());
    }

    public function test_hard_delete_is_blocked_when_payroll_history_exists(): void
    {
        $ceo = $this->user('ceo', ['password' => 'password']);
        $staff = $this->user('frontliner', ['name' => 'Alvin']);
        $this->actingAs($ceo);
        $this->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();
        $this->delete(route('users.destroy', $staff), ['reason' => 'Keluar perusahaan'])->assertSessionHasNoErrors();

        $this->from(route('users.trash'))->delete(route('users.force-delete', $staff->id), [
            'reason' => 'Diminta hapus permanen oleh manajemen',
            'confirmation_name' => 'Alvin',
            'password' => 'password',
        ])->assertSessionHasErrors('user');

        $this->assertSoftDeleted('users', ['id' => $staff->id]);
        $this->assertDatabaseHas('payroll_employees', ['user_id' => $staff->id]);
    }

    public function test_payroll_audit_page_shows_human_readable_changes(): void
    {
        $ceo = $this->user('ceo', ['name' => 'Admin']);
        PayrollAudit::create([
            'actor_id' => $ceo->id,
            'actor_name' => 'Admin',
            'event' => 'entry.updated',
            'period' => '2026-11',
            'employee_name' => 'Jane',
            'before_data' => ['entry' => ['base_salary' => 2_000_000, 'updated_at' => '2026-11-29 18:00:00']],
            'after_data' => ['entry' => ['base_salary' => 2_500_000, 'updated_at' => '2026-11-29 19:00:00']],
            'created_at' => now(),
        ]);

        $this->actingAs($ceo)->get(route('payroll.audit'))
            ->assertOk()
            ->assertSee('Rincian gaji diperbarui')
            ->assertSee('Gaji pokok')
            ->assertSee('Rp 2.000.000')
            ->assertSee('Rp 2.500.000')
            ->assertSee('Dilakukan oleh')
            ->assertSee('Detail teknis (JSON)')
            ->assertSee('Log disimpan selama 30 hari');
    }

    public function test_payroll_audit_cleanup_deletes_only_logs_older_than_30_days(): void
    {
        $old = PayrollAudit::create([
            'actor_name' => 'Admin',
            'event' => 'entry.updated',
            'employee_name' => 'Log lama',
            'created_at' => now()->subDays(30)->subSecond(),
        ]);
        $boundary = PayrollAudit::create([
            'actor_name' => 'Admin',
            'event' => 'entry.updated',
            'employee_name' => 'Tepat 30 hari',
            'created_at' => now()->subDays(30),
        ]);
        $recent = PayrollAudit::create([
            'actor_name' => 'Admin',
            'event' => 'entry.updated',
            'employee_name' => 'Log baru',
            'created_at' => now()->subDays(2),
        ]);

        $this->artisan('payroll:purge-audits')
            ->expectsOutput('1 log aktivitas payroll yang berumur lebih dari 30 hari dihapus.')
            ->assertSuccessful();

        $this->assertDatabaseMissing('payroll_audits', ['id' => $old->id]);
        $this->assertDatabaseHas('payroll_audits', ['id' => $boundary->id]);
        $this->assertDatabaseHas('payroll_audits', ['id' => $recent->id]);
    }

    private function user(string $role, array $attributes = []): User
    {
        $branch = Branch::create([
            'name' => 'Cabang '.uniqid(),
            'code' => strtoupper(substr(uniqid(), -8)),
        ]);

        return User::factory()->create($attributes + [
            'role' => $role,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
    }

    private function entryPayload(array $overrides = []): array
    {
        return $overrides + [
            'payroll_name' => 'Karyawan',
            'base_salary' => 0,
            'diligence_pay' => 0,
            'overtime_pay' => 0,
            'incentive_pay' => 0,
            'off_days' => 0,
            'off_deduction_rate' => 0,
            'debt_deduction' => 0,
            'routine_installment' => 0,
            'deduction_labels' => [],
            'deduction_amounts' => [],
        ];
    }

    private function userPayload(User $user, array $overrides = []): array
    {
        return $overrides + [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role->value,
            'branch_id' => $user->branch_id,
            'branch_ids' => [$user->branch_id],
            'base_salary' => $user->base_salary,
            'is_active' => '1',
        ];
    }
}
