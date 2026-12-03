<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\IncentiveSubmission;
use App\Models\IncentiveTier;
use App\Models\User;
use App\Services\IncentiveCalculatorService;
use App\Services\IncentiveMotivationService;
use App\Services\IncentivePerformanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class IncentiveTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $staff;

    private User $partner;

    private User $ceo;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::create(['name' => 'Cabang Test', 'code' => 'ICT']);
        $this->staff = User::factory()->create(['role' => 'frontliner', 'branch_id' => $this->branch->id, 'is_active' => true, 'promotor_type' => 'fl']);
        $this->partner = User::factory()->create(['role' => 'promotor', 'branch_id' => $this->branch->id, 'is_active' => true, 'promotor_type' => 'brand']);
        $this->ceo = User::factory()->create(['role' => 'ceo', 'branch_id' => $this->branch->id, 'is_active' => true]);
        $this->finance = User::factory()->create(['role' => 'admin_keuangan', 'branch_id' => $this->branch->id, 'is_active' => true]);
    }

    private function payload(array $override = []): array
    {
        return array_replace_recursive([
            'invoice_number' => 'INV-TEST-001', 'branch_id' => $this->branch->id,
            'transaction_date' => today()->toDateString(), 'currency' => 'IDR', 'is_cooperation' => '1',
            'items' => [
                ['product_name' => 'iPhone 15', 'ram' => '8/256', 'color' => 'Black', 'condition' => 'new', 'imei' => '123456', 'capital_price' => '4.000.000', 'sale_price' => '5.000.000'],
                ['product_name' => 'Servis LCD', 'ram' => '', 'color' => '', 'condition' => 'service', 'imei' => '', 'capital_price' => '500.000', 'sale_price' => '1.000.000'],
            ],
            'participants' => [
                ['user_id' => $this->staff->id, 'incentive_type' => 'fl', 'cooperation_role' => 'source'],
                ['user_id' => $this->partner->id, 'incentive_type' => 'brand', 'cooperation_role' => 'closing'],
            ],
            'social_beneficiary_id' => $this->staff->id,
            'social' => ['google' => 'budi.gmaps', 'instagram' => 'budi.ig'],
        ], $override);
    }

    public function test_staff_can_submit_multi_item_cooperation_and_duplicate_invoice_is_rejected(): void
    {
        $this->actingAs($this->staff)->post(route('incentives.store'), $this->payload())->assertSessionHasNoErrors();
        $submission = IncentiveSubmission::firstOrFail();
        $this->assertSame(2, $submission->items()->count());
        $this->assertSame(2, $submission->participants()->count());
        $this->assertSame(2, $submission->socialActions()->count());
        $this->assertEquals(4500000, (float) $submission->total_capital);
        $this->assertEquals(6000000, (float) $submission->total_sales);
        $this->assertEquals(1500000, (float) $submission->total_profit);
        $this->assertEquals([50.0, 50.0], $submission->participants()->orderBy('id')->pluck('share_percent')->map(fn ($v) => (float) $v)->all());

        $this->post(route('incentives.store'), $this->payload())->assertSessionHasErrors('invoice_number');
        $this->assertDatabaseCount('incentive_submissions', 1);
    }

    public function test_only_ceo_decides_and_finance_marks_payment_then_calculation_uses_reached_tiers(): void
    {
        $this->actingAs($this->staff)->post(route('incentives.store'), $this->payload());
        $submission = IncentiveSubmission::firstOrFail();

        $this->patch(route('incentives.decision', $submission), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($this->ceo)->patch(route('incentives.decision', $submission), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->patch(route('incentives.payment', $submission), ['payment_status' => 'paid'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('incentive_submissions', ['id' => $submission->id, 'approval_status' => 'approved', 'payment_status' => 'paid']);

        IncentiveTier::create(['branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'fl', 'min_target' => 500000, 'reward_value' => 10]);
        IncentiveTier::create([
            'branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'fl',
            'effective_from' => now()->addMonthNoOverflow()->startOfMonth(),
            'min_target' => 500000, 'reward_value' => 20,
        ]);
        IncentiveTier::create(['branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'brand', 'min_target' => 500000, 'reward_value' => 1]);
        IncentiveTier::create(['branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'social', 'min_target' => 1, 'reward_value' => 1000]);

        $rows = app(IncentiveCalculatorService::class)->calculate(today()->format('Y-m'));
        $fl = $rows->firstWhere('type', 'fl');
        $brand = $rows->firstWhere('type', 'brand');
        $social = $rows->firstWhere('type', 'social');
        $this->assertEquals(750000, $fl['metric']);
        $this->assertEquals(75000, $fl['incentive']);
        $this->assertEquals(750000, $brand['metric']);
        $this->assertEquals(7500, $brand['incentive']);
        $this->assertEquals(1, $social['metric']);
        $this->assertEquals(1000, $social['incentive']);

        $nextMonth = now()->addMonthNoOverflow()->startOfMonth();
        $submission->update(['transaction_date' => $nextMonth->toDateString()]);
        $futureFl = app(IncentiveCalculatorService::class)->calculate($nextMonth->format('Y-m'))->firstWhere('type', 'fl');
        $this->assertEquals(150000, $futureFl['incentive']);
    }

    public function test_cooperation_requires_exact_source_and_closing_participants_and_only_ceo_can_edit(): void
    {
        $bad = $this->payload(['participants' => [
            ['user_id' => $this->staff->id, 'incentive_type' => 'fl', 'cooperation_role' => 'source'],
            ['user_id' => $this->partner->id, 'incentive_type' => 'brand', 'cooperation_role' => 'source'],
        ]]);
        $this->actingAs($this->staff)->post(route('incentives.store'), $bad)->assertSessionHasErrors('participants');
        $this->post(route('incentives.store'), $this->payload())->assertSessionHasNoErrors();
        $submission = IncentiveSubmission::firstOrFail();
        $this->get(route('incentives.edit', $submission))->assertForbidden();
        $this->actingAs($this->ceo)->get(route('incentives.edit', $submission))->assertOk();
    }

    public function test_brand_metric_uses_profit_instead_of_sales_turnover(): void
    {
        $submission = IncentiveSubmission::create([
            'invoice_number' => 'INV-BRAND-PROFIT-REGRESSION',
            'branch_id' => $this->branch->id,
            'transaction_date' => today(),
            'currency' => 'IDR',
            'submitted_by' => $this->partner->id,
            'approval_status' => 'approved',
            'payment_status' => 'paid',
            'total_capital' => 80000000,
            'total_sales' => 82149000,
            'total_profit' => 2149000,
        ]);
        $submission->participants()->create([
            'user_id' => $this->partner->id,
            'incentive_type' => 'brand',
            'share_percent' => 100,
        ]);
        IncentiveTier::create([
            'branch_id' => $this->branch->id,
            'currency' => 'IDR',
            'type' => 'brand',
            'min_target' => 2000000,
            'reward_value' => 3.75,
        ]);

        $brand = app(IncentiveCalculatorService::class)
            ->calculate(today()->format('Y-m'))
            ->firstWhere('type', 'brand');

        $this->assertEquals(2149000, $brand['metric']);
        $this->assertEquals(80587.5, $brand['incentive']);
        $this->assertNotEquals(82149000, $brand['metric']);

        $this->actingAs($this->ceo)
            ->get(route('incentives.index', ['period' => today()->format('Y-m')]))
            ->assertOk()
            ->assertViewHas('summary', fn ($summary) => (float) $summary->firstWhere('type', 'brand')['metric'] === 2149000.0)
            ->assertSee('Capaian keuntungan')
            ->assertSee('Rp 2.149.000')
            ->assertSee('Rp 80.588');
    }

    public function test_promotor_type_is_automatic_for_staff_and_non_promotor_is_rejected(): void
    {
        $spoofed = $this->payload(['participants' => [
            ['user_id' => $this->staff->id, 'incentive_type' => 'brand', 'cooperation_role' => 'source'],
            ['user_id' => $this->partner->id, 'incentive_type' => 'fl', 'cooperation_role' => 'closing'],
        ]]);
        $this->actingAs($this->staff)->post(route('incentives.store'), $spoofed)->assertSessionHasNoErrors();
        $this->assertSame(
            ['fl', 'brand'],
            IncentiveSubmission::firstOrFail()->participants()->orderBy('id')->pluck('incentive_type')->all()
        );

        $nonPromotor = User::factory()->create([
            'role' => 'frontliner', 'branch_id' => $this->branch->id, 'is_active' => true, 'promotor_type' => null,
        ]);
        $invalid = $this->payload([
            'invoice_number' => 'INV-NON-PROMOTOR',
            'participants' => [
                ['user_id' => $nonPromotor->id, 'incentive_type' => 'fl', 'cooperation_role' => 'source'],
                ['user_id' => $this->partner->id, 'incentive_type' => 'brand', 'cooperation_role' => 'closing'],
            ],
        ]);
        $this->post(route('incentives.store'), $invalid)->assertSessionHasErrors('participants.0.user_id');
        $this->assertDatabaseMissing('incentive_submissions', ['invoice_number' => 'INV-NON-PROMOTOR']);
    }

    public function test_ceo_can_set_promotor_type_from_user_management(): void
    {
        $this->actingAs($this->ceo)->put(route('users.update', $this->staff), [
            'name' => $this->staff->name,
            'email' => $this->staff->email,
            'phone' => $this->staff->phone,
            'password' => '',
            'role' => $this->staff->role->value,
            'branch_id' => $this->branch->id,
            'branch_ids' => [$this->branch->id],
            'base_salary' => 0,
            'promotor_type' => 'brand',
            'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $this->staff->id, 'promotor_type' => 'brand']);
        $this->get(route('users.index', ['promotor_type' => 'brand']))
            ->assertOk()->assertSee($this->staff->name)->assertSee('Promotor Brand');
    }

    public function test_setting_edits_are_versioned_for_next_month_and_can_be_copied_to_all_branches(): void
    {
        $historical = IncentiveTier::create([
            'branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'fl',
            'label' => 'Lama', 'min_target' => 2500000, 'reward_value' => 10,
        ]);
        $otherBranch = Branch::create(['name' => 'Cabang Lain', 'code' => 'IC2']);
        $effectiveDate = now()->addMonthNoOverflow()->startOfMonth()->toDateString();

        $this->actingAs($this->ceo)->put(route('incentives.settings.update', $historical), [
            'branch_id' => $this->branch->id,
            'currency' => 'IDR',
            'type' => 'fl',
            'label' => 'Baru',
            'min_target' => '2.500.000',
            'reward_value' => '11,5',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('incentive_tiers', [
            'id' => $historical->id, 'effective_from' => '2000-01-01', 'reward_value' => 10,
        ]);
        $futureTier = IncentiveTier::where('branch_id', $this->branch->id)
            ->whereDate('effective_from', $effectiveDate)->where('type', 'fl')
            ->where('min_target', 2500000)->where('reward_value', 11.5)->firstOrFail();
        $this->get(route('incentives.settings', ['edit' => $futureTier->id]))
            ->assertOk()->assertSee('Edit data')->assertSee('value="2.500.000"', false);

        $this->post(route('incentives.settings.copy-all'), [
            'source_branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'fl',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(IncentiveTier::where('branch_id', $otherBranch->id)
            ->whereDate('effective_from', $effectiveDate)->where('type', 'fl')
            ->where('min_target', 2500000)->where('reward_value', 11.5)->exists());
    }

    public function test_ceo_can_backfill_a_historical_target_period_without_changing_the_source_snapshot(): void
    {
        Carbon::setTestNow('2026-12-01 08:00:00');

        try {
            $decemberTier = IncentiveTier::create([
                'branch_id' => $this->branch->id,
                'currency' => 'IDR',
                'type' => 'fl',
                'effective_from' => '2026-12-01',
                'label' => 'Bintang 1',
                'min_target' => 500000,
                'reward_value' => 10,
            ]);
            $decemberBrandTier = IncentiveTier::create([
                'branch_id' => $this->branch->id,
                'currency' => 'IDR',
                'type' => 'brand',
                'effective_from' => '2026-12-01',
                'label' => 'Brand Desember',
                'min_target' => 3000000,
                'reward_value' => 3,
            ]);
            $existingNovemberBrand = IncentiveTier::create([
                'branch_id' => $this->branch->id,
                'currency' => 'IDR',
                'type' => 'brand',
                'effective_from' => '2026-11-01',
                'label' => 'Brand November Tersimpan',
                'min_target' => 3000000,
                'reward_value' => 7,
            ]);

            $this->actingAs($this->ceo)->post(route('incentives.settings.copy-period'), [
                'source_period' => '2026-12',
                'target_period' => '2026-11',
            ])->assertRedirect(route('incentives.settings', ['period' => '2026-11']))
                ->assertSessionHasNoErrors();

            $novemberTier = IncentiveTier::whereDate('effective_from', '2026-11-01')->where('type', 'fl')->firstOrFail();
            $this->assertEquals(10, (float) $novemberTier->reward_value);
            $this->assertTrue(IncentiveTier::whereKey($decemberTier->getKey())->whereDate('effective_from', '2026-12-01')
                ->where('reward_value', 10)->exists());
            $this->assertTrue(IncentiveTier::whereKey($decemberBrandTier->getKey())->whereDate('effective_from', '2026-12-01')
                ->where('reward_value', 3)->exists());
            $this->assertTrue(IncentiveTier::whereKey($existingNovemberBrand->getKey())->whereDate('effective_from', '2026-11-01')
                ->where('reward_value', 7)->exists());

            $tierCountAfterFirstCopy = IncentiveTier::count();
            $this->post(route('incentives.settings.copy-period'), [
                'source_period' => '2026-12',
                'target_period' => '2026-11',
            ])->assertSessionHasNoErrors();
            $this->assertSame($tierCountAfterFirstCopy, IncentiveTier::count());
            $this->assertTrue(IncentiveTier::whereKey($existingNovemberBrand->getKey())->where('reward_value', 7)->exists());
            $this->post(route('incentives.settings.copy-period'), [
                'source_period' => '2026-11',
                'target_period' => '2026-11',
            ])->assertSessionHasErrors('source_period');
            $this->assertSame($tierCountAfterFirstCopy, IncentiveTier::count());

            $this->put(route('incentives.settings.update', $novemberTier), [
                'effective_period' => '2026-11',
                'branch_id' => $this->branch->id,
                'currency' => 'IDR',
                'type' => 'fl',
                'label' => 'Bintang 1 November',
                'min_target' => '500.000',
                'reward_value' => '12',
            ])->assertRedirect(route('incentives.settings', ['period' => '2026-11']))
                ->assertSessionHasNoErrors();

            $this->assertTrue(IncentiveTier::whereDate('effective_from', '2026-11-01')->where('reward_value', 12)->exists());
            $this->assertTrue(IncentiveTier::whereDate('effective_from', '2026-12-01')->where('reward_value', 10)->exists());

            $this->actingAs($this->staff)->post(route('incentives.store'), $this->payload([
                'transaction_date' => '2026-11-30',
            ]))->assertSessionHasNoErrors();
            $submission = IncentiveSubmission::firstOrFail();
            $this->actingAs($this->ceo)->patch(route('incentives.decision', $submission), ['decision' => 'approved']);
            $this->actingAs($this->finance)->patch(route('incentives.payment', $submission), ['payment_status' => 'paid']);

            $fl = app(IncentiveCalculatorService::class)->calculate('2026-11')->firstWhere('type', 'fl');
            $this->assertEquals(750000, $fl['metric']);
            $this->assertEquals(90000, $fl['incentive']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_motivation_dashboard_combines_incentives_ranks_by_nominal_and_flashes_on_login(): void
    {
        IncentiveTier::create(['branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'fl', 'label' => 'Level 1', 'min_target' => 500000, 'reward_value' => 10]);
        IncentiveTier::create(['branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'fl', 'label' => 'Level 2', 'min_target' => 1000000, 'reward_value' => 12]);
        IncentiveTier::create(['branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'brand', 'min_target' => 3000000, 'reward_value' => 1]);
        IncentiveTier::create(['branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'social', 'label' => 'Bintang 1', 'min_target' => 1, 'reward_value' => 1000]);
        IncentiveTier::create(['branch_id' => $this->branch->id, 'currency' => 'IDR', 'type' => 'social', 'label' => 'Bintang 2', 'min_target' => 10, 'reward_value' => 1250]);

        $taiwanBranch = Branch::create(['name' => 'Taiwan', 'code' => 'TPE']);
        IncentiveTier::create(['branch_id' => $taiwanBranch->id, 'currency' => 'NTD', 'type' => 'fl', 'min_target' => 500000, 'reward_value' => 10]);
        IncentiveTier::create(['branch_id' => $taiwanBranch->id, 'currency' => 'NTD', 'type' => 'brand', 'min_target' => 3000000, 'reward_value' => 1]);
        IncentiveTier::create(['branch_id' => $taiwanBranch->id, 'currency' => 'NTD', 'type' => 'social', 'min_target' => 1, 'reward_value' => 1000]);

        $this->actingAs($this->staff)->post(route('incentives.store'), $this->payload())->assertSessionHasNoErrors();
        $current = IncentiveSubmission::firstOrFail();
        $this->actingAs($this->ceo)->patch(route('incentives.decision', $current), ['decision' => 'approved']);
        $this->actingAs($this->finance)->patch(route('incentives.payment', $current), ['payment_status' => 'paid']);

        $previousPayload = $this->payload([
            'invoice_number' => 'INV-PREVIOUS-001',
            'transaction_date' => now()->subMonthNoOverflow()->toDateString(),
        ]);
        $this->actingAs($this->staff)->post(route('incentives.store'), $previousPayload)->assertSessionHasNoErrors();
        $previous = IncentiveSubmission::where('invoice_number', 'INV-PREVIOUS-001')->firstOrFail();
        $this->actingAs($this->ceo)->patch(route('incentives.decision', $previous), ['decision' => 'approved']);
        $this->actingAs($this->finance)->patch(route('incentives.payment', $previous), ['payment_status' => 'paid']);

        $taiwanPayload = $this->payload([
            'invoice_number' => 'INV-TAIWAN-001',
            'branch_id' => $taiwanBranch->id,
            'currency' => 'NTD',
        ]);
        $this->actingAs($this->staff)->post(route('incentives.store'), $taiwanPayload)->assertSessionHasNoErrors();
        $taiwanSubmission = IncentiveSubmission::where('invoice_number', 'INV-TAIWAN-001')->firstOrFail();
        $this->actingAs($this->ceo)->patch(route('incentives.decision', $taiwanSubmission), ['decision' => 'approved']);
        $this->actingAs($this->finance)->patch(route('incentives.payment', $taiwanSubmission), ['payment_status' => 'paid']);

        $dashboard = app(IncentiveMotivationService::class)->dashboard(now()->format('Y-m'), null, $this->staff);
        $personal = $dashboard['personal']->firstWhere('currency', 'IDR');
        $flGoal = $personal['goals']->firstWhere('type', 'fl');
        $indonesia = $dashboard['leaderboards']->firstWhere('currency', 'IDR');
        $taiwan = $dashboard['leaderboards']->firstWhere('currency', 'NTD');

        $this->assertEquals(76000, $personal['incentive']);
        $this->assertSame(1, $personal['transactions']);
        $this->assertEquals(152000, $personal['year_incentive']);
        $this->assertEquals(0, $personal['comparison_percent']);
        $this->assertEquals(250000, $flGoal['remaining_to_next']);
        $this->assertEquals(120000, $flGoal['next_incentive']);
        $this->assertSame($this->staff->id, $indonesia['monthly']->first()['user_id']);
        $this->assertSame(1, $indonesia['monthly']->first()['rank']);
        $this->assertSame($this->staff->id, $taiwan['monthly']->first()['user_id']);
        $this->assertSame('Taiwan', $taiwan['label']);

        $this->actingAs($this->staff)->get(route('incentives.index'))
            ->assertOk()->assertSee('Pencapaian Saya')->assertSee('Leaderboard Tim')
            ->assertSee('Tinggal Rp 250.000 lagi')->assertSee('Rp 120.000');

        $this->post(route('logout'));
        $this->post(route('login.attempt'), ['email' => $this->staff->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'))->assertSessionHas('incentive_motivation');
    }

    public function test_all_incentive_pages_render_for_their_authorized_roles(): void
    {
        $this->actingAs($this->staff);
        $this->get(route('incentives.index'))->assertOk()->assertSee('Insentif');
        $this->get(route('incentives.create'))->assertOk()->assertSee('Ajukan insentif');

        $this->post(route('incentives.store'), $this->payload())->assertSessionHasNoErrors();
        $submission = IncentiveSubmission::firstOrFail();
        $this->get(route('incentives.show', $submission))->assertOk()->assertSee('INV-TEST-001');
        $this->get(route('incentives.settings'))->assertForbidden();

        $this->actingAs($this->finance);
        $this->get(route('incentives.index'))->assertOk()->assertSee('INV-TEST-001');

        $this->actingAs($this->ceo);
        $this->get(route('incentives.index'))->assertOk();
        $this->get(route('incentives.settings'))->assertOk()->assertSee('Pengaturan target insentif');
        $this->get(route('incentives.edit', $submission))->assertOk()->assertSee('Edit pengajuan');
    }

    public function test_ceo_can_audit_promoter_performance_and_export_filtered_excel(): void
    {
        $this->partner->update(['name' => 'Selfi Audit', 'email' => 'selfi.audit@example.test']);
        IncentiveTier::create([
            'branch_id' => $this->branch->id,
            'currency' => 'IDR',
            'type' => 'brand',
            'label' => 'Bintang Audit',
            'min_target' => 1000000,
            'reward_value' => 3.75,
        ]);

        $paid = IncentiveSubmission::create([
            'invoice_number' => 'INV-AUDIT-PAID',
            'branch_id' => $this->branch->id,
            'transaction_date' => today(),
            'currency' => 'IDR',
            'submitted_by' => $this->partner->id,
            'approval_status' => 'approved',
            'payment_status' => 'paid',
            'total_capital' => 8000000,
            'total_sales' => 10000000,
            'total_profit' => 2000000,
        ]);
        $paid->participants()->create([
            'user_id' => $this->partner->id,
            'incentive_type' => 'brand',
            'share_percent' => 100,
        ]);

        foreach ([
            ['invoice' => 'INV-AUDIT-PENDING', 'approval' => 'pending', 'payment' => 'unpaid'],
            ['invoice' => 'INV-AUDIT-UNPAID', 'approval' => 'approved', 'payment' => 'unpaid'],
        ] as $state) {
            $submission = IncentiveSubmission::create([
                'invoice_number' => $state['invoice'],
                'branch_id' => $this->branch->id,
                'transaction_date' => today(),
                'currency' => 'IDR',
                'submitted_by' => $this->partner->id,
                'approval_status' => $state['approval'],
                'payment_status' => $state['payment'],
                'total_capital' => 4000000,
                'total_sales' => 5000000,
                'total_profit' => 1000000,
            ]);
            $submission->participants()->create([
                'user_id' => $this->partner->id,
                'incentive_type' => 'brand',
                'share_percent' => 100,
            ]);
        }

        $filters = [
            'period' => today()->format('Y-m'),
            'q' => 'Selfi',
            'type' => 'brand',
            'target_status' => 'reached',
        ];
        $response = $this->actingAs($this->ceo)->get(route('incentives.performance', $filters));
        $response->assertOk()
            ->assertSee('Audit Performa Insentif')
            ->assertSee('Selfi Audit')
            ->assertSee('Rp 10.000.000')
            ->assertSee('Rp 8.000.000')
            ->assertSee('Rp 2.000.000')
            ->assertSee('Rp 75.000')
            ->assertSee('1 menunggu approval')
            ->assertSee('1 approved belum lunas')
            ->assertViewHas('rows', fn ($rows) => $rows->count() === 1
                && $rows->first()['eligible_transactions'] === 1
                && $rows->first()['total_transactions'] === 3
                && (float) $rows->first()['profit'] === 2000000.0
                && (float) $rows->first()['incentive'] === 75000.0);

        $export = $this->get(route('incentives.performance.export', $filters));
        $export->assertOk();
        $this->assertStringContainsString('.xlsx', $export->headers->get('content-disposition'));
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $export->headers->get('content-type'));
        $this->assertStringStartsWith('PK', $export->getContent());

        $this->actingAs($this->staff)
            ->get(route('incentives.performance', $filters))
            ->assertForbidden();
        $this->get(route('incentives.performance.export', $filters))->assertForbidden();
    }

    public function test_performance_summary_never_combines_different_currencies(): void
    {
        $taiwan = Branch::create(['name' => 'Cabang Taiwan', 'code' => 'TPE-AUDIT']);
        $taiwanPromoter = User::factory()->create([
            'name' => 'Promotor Taiwan',
            'role' => 'promotor',
            'branch_id' => $taiwan->id,
            'is_active' => true,
            'promotor_type' => 'brand',
        ]);

        foreach ([
            [$this->branch, $this->partner, 'IDR', 1000000, 10, 'INV-AUDIT-IDR'],
            [$taiwan, $taiwanPromoter, 'NTD', 5000, 5, 'INV-AUDIT-NTD'],
        ] as [$branch, $promoter, $currency, $profit, $rate, $invoice]) {
            IncentiveTier::create([
                'branch_id' => $branch->id,
                'currency' => $currency,
                'type' => 'brand',
                'min_target' => 1,
                'reward_value' => $rate,
            ]);
            $submission = IncentiveSubmission::create([
                'invoice_number' => $invoice,
                'branch_id' => $branch->id,
                'transaction_date' => today(),
                'currency' => $currency,
                'submitted_by' => $promoter->id,
                'approval_status' => 'approved',
                'payment_status' => 'paid',
                'total_capital' => 0,
                'total_sales' => $profit,
                'total_profit' => $profit,
            ]);
            $submission->participants()->create([
                'user_id' => $promoter->id,
                'incentive_type' => 'brand',
                'share_percent' => 100,
            ]);
        }

        $totals = app(IncentivePerformanceService::class)
            ->report(today()->format('Y-m'))['summary']['currencies']
            ->keyBy('currency');

        $this->assertCount(2, $totals);
        $this->assertSame(1000000.0, $totals['IDR']['profit']);
        $this->assertSame(100000.0, $totals['IDR']['incentive']);
        $this->assertSame(5000.0, $totals['NTD']['profit']);
        $this->assertSame(250.0, $totals['NTD']['incentive']);
    }

    public function test_only_ceo_can_copy_incentive_configuration_between_periods(): void
    {
        $payload = ['source_period' => '2026-12', 'target_period' => '2026-11'];

        $this->actingAs($this->staff)->post(route('incentives.settings.copy-period'), $payload)->assertForbidden();
        $this->actingAs($this->finance)->post(route('incentives.settings.copy-period'), $payload)->assertForbidden();
    }

    public function test_last_day_of_month_is_included_in_lists_and_calculations(): void
    {
        Carbon::setTestNow('2026-11-30 08:00:00');

        try {
            $this->actingAs($this->staff)->post(route('incentives.store'), $this->payload())
                ->assertSessionHasNoErrors();
            $submission = IncentiveSubmission::firstOrFail();
            $this->actingAs($this->ceo)->patch(route('incentives.decision', $submission), ['decision' => 'approved'])
                ->assertSessionHasNoErrors();
            $this->actingAs($this->finance)->patch(route('incentives.payment', $submission), ['payment_status' => 'paid'])
                ->assertSessionHasNoErrors();

            IncentiveTier::create([
                'branch_id' => $this->branch->id,
                'currency' => 'IDR',
                'type' => 'fl',
                'min_target' => 500000,
                'reward_value' => 10,
            ]);

            $rows = app(IncentiveCalculatorService::class)->calculate('2026-11');

            $this->assertNotNull($rows->firstWhere('type', 'fl'));
            $this->actingAs($this->finance)->get(route('incentives.index', ['period' => '2026-11']))
                ->assertOk()
                ->assertSee('INV-TEST-001');
        } finally {
            Carbon::setTestNow();
        }
    }
}
