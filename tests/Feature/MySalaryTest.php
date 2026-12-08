<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\PayrollBackup;
use App\Models\PayrollEmployee;
use App\Models\PayrollEntry;
use App\Models\PayrollPublication;
use App\Models\PayrollPublicationNotification;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Services\PayrollBackupService;
use App\Services\PayrollImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MySalaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 19:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_finish_publishes_private_salary_history_and_dashboard_notification(): void
    {
        $ceo = $this->user('ceo', ['name' => 'Boss']);
        $alvin = $this->user('frontliner', ['name' => 'Alvin', 'base_salary' => 2_500_000]);
        $mila = $this->user('frontliner', ['name' => 'Mila', 'base_salary' => 3_200_000]);

        $this->actingAs($ceo)->post(route('payroll.onboard'), ['user_ids' => [$alvin->id, $mila->id]])
            ->assertSessionHasNoErrors();
        $alvinEntry = PayrollEntry::where('user_id', $alvin->id)->firstOrFail();
        $milaEntry = PayrollEntry::where('user_id', $mila->id)->firstOrFail();

        $this->actingAs($ceo)->putJson(route('payroll.entries.update', $alvinEntry), $this->entryPayload([
            'payroll_name' => 'Alvin Bernafi',
            'base_salary' => 2_500_000,
            'diligence_pay' => 100_000,
            'overtime_pay' => 200_000,
            'other' => 300_000,
        ]))->assertOk();
        $this->actingAs($ceo)->get(route('payroll.entries.print', $alvinEntry))
            ->assertOk()
            ->assertSee('Alvin Bernafi')
            ->assertSee('SLIP GAJI')
            ->assertSee('Pratinjau CEO')
            ->assertDontSee('DAFTAR NOTA GAJI KARYAWAN');

        $this->actingAs($alvin)->get(route('my-salary.index'))
            ->assertOk()->assertSee('Belum ada slip gaji');
        $this->actingAs($alvin)->get(route('payroll.index'))->assertForbidden();

        $this->actingAs($ceo)->post(route('payroll.finish'))->assertRedirect();
        $this->assertDatabaseCount('payroll_publications', 2);
        $this->assertDatabaseCount('payroll_publication_notifications', 2);

        Carbon::setTestNow('2026-12-01 08:00:00');
        $alvinPublication = PayrollPublication::where('user_id', $alvin->id)->firstOrFail();
        $milaPublication = PayrollPublication::where('user_id', $mila->id)->firstOrFail();

        $this->actingAs($alvin)->get(route('dashboard'))
            ->assertOk()->assertSee('Rincian gaji November 2026 sudah diterbitkan');
        $this->actingAs($alvin)->get(route('my-salary.index'))
            ->assertOk()
            ->assertSee('Alvin Bernafi')
            ->assertSee('data-salary-toggle-all', false)
            ->assertSee('Rp ••••••••', false)
            ->assertDontSee('Mila');
        $this->actingAs($alvin)->get(route('my-salary.show', $milaPublication))->assertForbidden();
        $this->actingAs($alvin)->get(route('my-salary.show', $alvinPublication))
            ->assertOk()
            ->assertSee('Gaji pokok')
            ->assertSee('data-salary-toggle', false)
            ->assertSee('data-salary-toggle-net', false)
            ->assertSee('data-salary-net', false)
            ->assertSee('data-salary-real="Rp 2.500.000"', false)
            ->assertSee('Rp ••••••••', false);
        $this->actingAs($alvin)->get(route('my-salary.print', $alvinPublication))
            ->assertOk()->assertSee('Cetak / Simpan PDF');
        $this->assertNotNull(PayrollPublicationNotification::where('user_id', $alvin->id)->firstOrFail()->read_at);
    }

    public function test_ceo_notes_are_private_published_snapshots_and_can_be_revised(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner');
        $other = $this->user('frontliner');
        $this->actingAs($ceo)->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();
        $entry = PayrollEntry::where('user_id', $staff->id)->firstOrFail();
        $notes = "Bonus penjualan November\n<script>alert('test')</script>\n".trim(str_repeat('Penjelasan gaji. ', 100));
        $this->putJson(route('payroll.entries.update', $entry), $this->entryPayload(['notes' => $notes]))->assertOk();
        $this->assertSame($notes, $entry->fresh()->notes);
        $this->get(route('payroll.entries.print', $entry))->assertOk()->assertSee($notes)->assertDontSee('<script>alert', false);
        $this->get(route('payroll.print', ['period' => '2026-11', 'type' => 'summary']))->assertOk()->assertDontSee('Bonus penjualan November');
        $this->actingAs($staff)->putJson(route('payroll.entries.update', $entry), $this->entryPayload(['notes' => 'Tidak boleh']))->assertForbidden();
        $this->get(route('my-salary.index'))->assertOk()->assertDontSee('Bonus penjualan November');
        $this->actingAs($ceo)->post(route('payroll.finish'))->assertRedirect();
        $publication = PayrollPublication::where('user_id', $staff->id)->firstOrFail();
        $this->assertSame($notes, $publication->payload['entry']['notes']);
        $nextEntry = PayrollEntry::where('user_id', $staff->id)->where('id', '!=', $entry->id)->firstOrFail();
        $this->assertNull($nextEntry->notes);
        $snapshot = app(PayrollBackupService::class)->snapshot($entry->payrollPeriod);
        $this->assertSame($notes, $snapshot['employees'][0]['entry']['notes']);
        foreach (['my-salary.show', 'my-salary.print'] as $route) {
            $this->actingAs($staff)->get(route($route, $publication))->assertOk()->assertSee($notes)->assertDontSee('<script>alert', false);
            $this->actingAs($other)->get(route($route, $publication))->assertForbidden();
        }
        $this->actingAs($ceo)->putJson(route('payroll.entries.update', $entry), $this->entryPayload(['notes' => 'Catatan revisi']))->assertOk();
        $this->actingAs($staff)->get(route('my-salary.show', $publication))->assertSee($notes)->assertDontSee('Catatan revisi');
        $this->actingAs($ceo)->post(route('payroll.entries.publish-revision', $entry))->assertRedirect();
        $this->actingAs($staff)->get(route('my-salary.show', $publication))->assertSee('Catatan revisi')->assertDontSee('Bonus penjualan November');
        $this->get(route('my-salary.print', $publication))->assertSee('Catatan revisi');
        $this->actingAs($ceo)->get(route('payroll.audit'))->assertOk()->assertSee('Keterangan gaji dari CEO');
        $this->putJson(route('payroll.entries.update', $entry), $this->entryPayload(['notes' => '']))->assertOk();
        $this->post(route('payroll.entries.publish-revision', $entry))->assertRedirect();
        $this->actingAs($staff)->get(route('my-salary.show', $publication))->assertSee('Tidak ada keterangan');
        $this->get(route('my-salary.print', $publication))->assertSee('Tidak ada keterangan');
        // Publications created before notes existed remain readable.
        $payload = $publication->fresh()->payload;
        unset($payload['entry']['notes']);
        $publication->update(['payload' => $payload]);
        $this->get(route('my-salary.show', $publication))->assertOk()->assertSee('Tidak ada keterangan');
        $restored = app(PayrollImportService::class)->apply($snapshot, [0 => $staff->id], '2026-10', $ceo);
        $this->assertSame($notes, $restored->entries()->firstOrFail()->notes);
    }

    public function test_salary_history_defaults_to_newest_and_can_be_sorted_oldest_first(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['name' => 'Jane', 'base_salary' => 3_000_000]);

        $this->actingAs($ceo)
            ->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])
            ->assertSessionHasNoErrors();
        $this->post(route('payroll.finish'))->assertRedirect();

        $newest = PayrollPublication::where('user_id', $staff->id)->firstOrFail();
        $oldest = $newest->replicate();
        $oldest->period = '2026-10';
        $oldest->published_at = Carbon::parse('2026-11-01 08:00:00');
        $oldest->save();

        $this->actingAs($staff)->get(route('my-salary.index'))
            ->assertOk()
            ->assertSee('value="newest" selected', false)
            ->assertSeeInOrder(['November 2026', 'Oktober 2026']);

        $this->get(route('my-salary.index', ['sort' => 'oldest']))
            ->assertOk()
            ->assertSee('value="oldest" selected', false)
            ->assertSeeInOrder(['Oktober 2026', 'November 2026']);
    }

    public function test_old_period_changes_remain_draft_until_ceo_publishes_revision(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['name' => 'Suleman', 'base_salary' => 2_000_000]);
        $this->actingAs($ceo)->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();
        $entry = PayrollEntry::where('user_id', $staff->id)->firstOrFail();
        $this->actingAs($ceo)->post(route('payroll.finish'))->assertRedirect();

        $publication = PayrollPublication::where('user_id', $staff->id)->firstOrFail();
        $this->assertSame(2_000_000, $publication->payload['entry']['base_salary']);
        $this->assertSame(1, $publication->revision);

        $this->actingAs($ceo)->putJson(route('payroll.entries.update', $entry), $this->entryPayload([
            'payroll_name' => 'Suleman',
            'base_salary' => 2_750_000,
        ]))->assertOk();
        $this->assertSame(2_000_000, $publication->fresh()->payload['entry']['base_salary']);

        $this->actingAs($ceo)->post(route('payroll.entries.publish-revision', $entry))
            ->assertRedirect()->assertSessionHasNoErrors();
        $publication->refresh();
        $this->assertSame(2, $publication->revision);
        $this->assertSame(2_750_000, $publication->payload['entry']['base_salary']);
        $this->assertDatabaseHas('payroll_publication_notifications', [
            'payroll_publication_id' => $publication->id,
            'user_id' => $staff->id,
            'revision' => 2,
        ]);
        $this->assertDatabaseHas('payroll_audits', [
            'event' => 'payslip.revision_published',
            'period' => '2026-11',
        ]);
    }

    public function test_excluded_employee_is_not_published(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['name' => 'Sensen']);
        $this->actingAs($ceo)->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();
        $employee = PayrollEmployee::where('user_id', $staff->id)->firstOrFail();
        $this->actingAs($ceo)->delete(route('payroll.employees.remove', $employee))->assertSessionHasNoErrors();
        $this->actingAs($ceo)->post(route('payroll.finish'))->assertRedirect();

        $this->assertDatabaseMissing('payroll_publications', ['user_id' => $staff->id, 'period' => '2026-11']);
    }

    public function test_reopen_withdraws_slips_preserves_edits_and_can_publish_again(): void
    {
        $ceo = $this->user('ceo');
        $staff = $this->user('frontliner', ['base_salary' => 3_000_000]);
        $this->actingAs($ceo)->post(route('payroll.onboard'), ['user_ids' => [$staff->id]])->assertSessionHasNoErrors();
        $entry = PayrollEntry::where('user_id', $staff->id)->firstOrFail();
        $employee = $entry->payrollEmployee;
        $employee->debts()->create(['amount' => 500000, 'created_by' => $ceo->id]);
        $entry->update(['debt_deduction' => 200000]);
        $this->post(route('payroll.finish'))->assertRedirect();
        $publication = PayrollPublication::firstOrFail();
        $period = $entry->payrollPeriod;
        $next = PayrollEntry::where('user_id', $staff->id)->where('id', '!=', $entry->id)->firstOrFail();
        $next->update(['overtime_pay' => 123000]);
        $backupCount = PayrollBackup::count();
        $this->actingAs($staff)->post(route('payroll.reopen', $period), ['reason' => 'Salah bulan'])->assertForbidden();
        $this->actingAs($ceo)->post(route('payroll.reopen', $period), [])->assertSessionHasErrors('reason');
        $this->post(route('payroll.reopen', $period), ['reason' => 'Salah bulan'])->assertRedirect();
        $this->assertNull($period->fresh()->finished_at);
        $this->assertSame('2026-11', PayrollSetting::first()->current_period);
        $this->assertNotNull($publication->fresh()->revoked_at);
        $this->assertSame($backupCount, PayrollBackup::count());
        $this->assertSame(123000, $next->fresh()->overtime_pay);
        $this->assertDatabaseCount('payroll_debt_payments', 0);
        $this->assertDatabaseHas('payroll_audits', ['event' => 'payroll.reopened', 'period' => '2026-11']);
        $this->postJson(route('payroll.reopen', $period), ['reason' => 'Ulang'])->assertUnprocessable();
        $this->postJson(route('payroll.entries.publish-revision', $entry))->assertUnprocessable();
        $this->actingAs($staff)->get(route('my-salary.index'))->assertOk()->assertSee('Belum ada slip gaji');
        $this->get(route('my-salary.show', $publication))->assertNotFound();
        $this->get(route('my-salary.print', $publication))->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Rincian gaji November 2026 sudah diterbitkan');
        $this->assertSame(0, PayrollPublicationNotification::whereNull('read_at')->count());
        $this->actingAs($ceo)->putJson(route('payroll.entries.update', $entry), $this->entryPayload([
            'base_salary' => 3200000, 'debt_deduction' => 200000,
        ]))->assertOk();
        $this->assertDatabaseCount('payroll_debt_payments', 0);
        $this->post(route('payroll.finish'))->assertRedirect();
        $this->assertDatabaseCount('payroll_publications', 1);
        $this->assertDatabaseCount('payroll_debt_payments', 1);
        $this->assertNull($publication->fresh()->revoked_at);
        $this->assertSame(3000000, $publication->fresh()->payload['calculation']['net']);
        $this->assertSame(1, PayrollPublicationNotification::whereNull('read_at')->count());
        $this->actingAs($staff)->get(route('my-salary.show', $publication))->assertOk();
        $this->actingAs($ceo)->post(route('payroll.finish'))->assertRedirect();
        $this->postJson(route('payroll.reopen', $period), ['reason' => 'Bulan lama'])->assertUnprocessable();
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
        $other = $overrides['other'] ?? 0;
        unset($overrides['other']);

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
            'deduction_labels' => $other ? ['Potongan lain'] : [],
            'deduction_amounts' => $other ? [$other] : [],
        ];
    }
}
