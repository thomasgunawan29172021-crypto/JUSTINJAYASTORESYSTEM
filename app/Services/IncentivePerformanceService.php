<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\IncentiveSubmission;
use App\Models\IncentiveTier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class IncentivePerformanceService
{
    public function __construct(private IncentiveCalculatorService $calculator) {}

    /**
     * @param  array{branch_id?: int|null, type?: string|null, target_status?: string|null, q?: string|null}  $filters
     * @return array{rows: Collection<int, array<string, mixed>>, summary: array<string, mixed>, period: string}
     */
    public function report(string $period, array $filters = []): array
    {
        $start = CarbonImmutable::parse($period.'-01')->startOfMonth();
        $endExclusive = $start->addMonth();
        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $submissions = IncentiveSubmission::with(['participants.user.branch', 'branch'])
            ->where('transaction_date', '>=', $start->toDateString())
            ->where('transaction_date', '<', $endExclusive->toDateString())
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->get();

        $calculated = $this->calculator->calculate($period, $branchId)
            ->keyBy(fn (array $row) => $this->key(
                $row['user']->id,
                $row['branch_id'],
                $row['currency'],
                $row['type'],
            ));
        $activeTiers = $this->activeTiers($start);
        $rows = collect();

        foreach ($submissions as $submission) {
            foreach ($submission->participants as $participant) {
                $user = $participant->user;
                if (! $user || ! $this->matchesUserFilters($user, $participant->incentive_type, $filters)) {
                    continue;
                }

                $key = $this->key($user->id, $submission->branch_id, $submission->currency, $participant->incentive_type);
                $row = $rows->get($key, $this->blankRow(
                    $user,
                    $submission->branch,
                    $submission->currency,
                    $participant->incentive_type,
                ));
                $share = (float) $participant->share_percent / 100;
                $row['total_transactions']++;

                if ($submission->approval_status === 'pending') {
                    $row['pending_approval']++;
                } elseif ($submission->approval_status === 'rejected') {
                    $row['rejected']++;
                } elseif ($submission->approval_status === 'approved' && $submission->payment_status !== 'paid') {
                    $row['approved_unpaid']++;
                }

                if ($submission->approval_status === 'approved' && $submission->payment_status === 'paid') {
                    $row['eligible_transactions']++;
                    $row['eligible_submission_ids'][] = $submission->id;
                    $row['sales'] += (float) $submission->total_sales * $share;
                    $row['capital'] += (float) $submission->total_capital * $share;
                    $row['profit'] += (float) $submission->total_profit * $share;
                }

                $rows->put($key, $row);
            }
        }

        $this->seedPromotersWithoutTransactions($rows, $activeTiers, $filters);

        $rows = $rows->map(function (array $row, string $key) use ($calculated, $activeTiers) {
            $calculation = $calculated->get($key) ?? $this->emptyCalculation($row, $activeTiers);
            $row = array_merge($row, collect($calculation)->only([
                'metric', 'transactions', 'has_tier_configuration', 'has_active_tier',
                'reward_value', 'tier_label', 'tier_target', 'incentive', 'next_target',
                'next_reward_value', 'next_tier_label', 'remaining_to_next',
                'next_incentive', 'progress_percent', 'is_highest_tier',
            ])->all());
            $row['profit'] = (float) $row['metric'];
            $row['target_status'] = ! $row['has_tier_configuration']
                ? 'no_target'
                : ($row['has_active_tier'] ? 'reached' : 'not_reached');
            $row['issues'] = $this->issues($row);

            return $row;
        })->when(
            $filters['target_status'] ?? null,
            fn (Collection $items, string $status) => $items->where('target_status', $status),
        )->sortBy([
            fn (array $a, array $b) => strcasecmp($a['user']->name, $b['user']->name),
            fn (array $a, array $b) => strcasecmp($a['branch']?->name ?? '', $b['branch']?->name ?? ''),
            fn (array $a, array $b) => strcasecmp($a['type'], $b['type']),
        ])->values();

        return [
            'rows' => $rows,
            'summary' => [
                'promoters' => $rows->pluck('user.id')->unique()->count(),
                'transactions' => $rows->pluck('eligible_submission_ids')->flatten()->unique()->count(),
                'currencies' => $rows->groupBy('currency')->map(fn (Collection $currencyRows, string $currency) => [
                    'currency' => $currency,
                    'profit' => (float) $currencyRows->sum('profit'),
                    'incentive' => (float) $currencyRows->sum('incentive'),
                ])->values(),
                'attention' => $rows->filter(fn (array $row) => $row['issues']->isNotEmpty())->count(),
            ],
            'period' => $period,
        ];
    }

    private function seedPromotersWithoutTransactions(Collection $rows, Collection $activeTiers, array $filters): void
    {
        User::with('branch')
            ->where('is_active', true)
            ->whereNotNull('promotor_type')
            ->when($filters['branch_id'] ?? null, fn ($query, $id) => $query->where('branch_id', $id))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('promotor_type', $type))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($user) => $user
                ->where('name', 'like', '%'.$q.'%')
                ->orWhere('email', 'like', '%'.$q.'%')))
            ->get()
            ->each(function (User $user) use ($rows, $activeTiers) {
                if ($rows->contains(fn (array $row) => $row['user']->id === $user->id)) {
                    return;
                }

                $branchId = (int) ($user->branch_id ?? 0);
                $type = (string) $user->promotor_type;
                $currency = $this->defaultCurrency($activeTiers, $branchId, $type);
                $rows->put(
                    $this->key($user->id, $branchId, $currency, $type),
                    $this->blankRow($user, $user->branch, $currency, $type),
                );
            });
    }

    private function matchesUserFilters(User $user, string $type, array $filters): bool
    {
        if (! empty($filters['type']) && $filters['type'] !== $type) {
            return false;
        }
        if (! empty($filters['q'])) {
            $needle = mb_strtolower(trim((string) $filters['q']));
            $haystack = mb_strtolower($user->name.' '.$user->email);

            return str_contains($haystack, $needle);
        }

        return true;
    }

    private function blankRow(User $user, ?Branch $branch, string $currency, string $type): array
    {
        return [
            'user' => $user,
            'branch' => $branch,
            'branch_id' => (int) ($branch?->id ?? $user->branch_id ?? 0),
            'currency' => $currency,
            'type' => $type,
            'total_transactions' => 0,
            'eligible_transactions' => 0,
            'eligible_submission_ids' => [],
            'pending_approval' => 0,
            'approved_unpaid' => 0,
            'rejected' => 0,
            'sales' => 0.0,
            'capital' => 0.0,
            'profit' => 0.0,
        ];
    }

    private function emptyCalculation(array $row, Collection $activeTiers): array
    {
        $tiers = $activeTiers->get($this->tierKey($row['branch_id'], $row['currency'], $row['type']), collect());
        $next = $tiers->first();

        return [
            'metric' => 0.0,
            'transactions' => 0,
            'has_tier_configuration' => $tiers->isNotEmpty(),
            'has_active_tier' => false,
            'reward_value' => 0.0,
            'tier_label' => null,
            'tier_target' => null,
            'incentive' => 0.0,
            'next_target' => $next ? (float) $next->min_target : null,
            'next_reward_value' => $next ? (float) $next->reward_value : null,
            'next_tier_label' => $next?->label,
            'remaining_to_next' => $next ? (float) $next->min_target : 0.0,
            'next_incentive' => $next ? (float) $next->min_target * (float) $next->reward_value / 100 : null,
            'progress_percent' => 0.0,
            'is_highest_tier' => false,
        ];
    }

    private function activeTiers(CarbonImmutable $periodStart): Collection
    {
        return IncentiveTier::whereDate('effective_from', '<=', $periodStart->toDateString())
            ->orderBy('effective_from')
            ->orderBy('min_target')
            ->get()
            ->groupBy(fn (IncentiveTier $tier) => $this->tierKey($tier->branch_id, $tier->currency, $tier->type))
            ->map(function (Collection $group) {
                $latest = $group->max(fn (IncentiveTier $tier) => $tier->effective_from->format('Y-m-d'));

                return $group->filter(fn (IncentiveTier $tier) => $tier->effective_from->format('Y-m-d') === $latest)->values();
            });
    }

    private function defaultCurrency(Collection $activeTiers, int $branchId, string $type): string
    {
        $prefix = $branchId.':';
        $suffix = ':'.$type;
        $key = $activeTiers->keys()->first(fn (string $key) => str_starts_with($key, $prefix) && str_ends_with($key, $suffix));

        return $key ? explode(':', $key)[1] : 'IDR';
    }

    private function issues(array $row): Collection
    {
        $issues = collect();
        if (! $row['has_tier_configuration']) {
            $issues->push('Target belum diatur');
        }
        if ($row['pending_approval'] > 0) {
            $issues->push($row['pending_approval'].' menunggu approval');
        }
        if ($row['approved_unpaid'] > 0) {
            $issues->push($row['approved_unpaid'].' approved belum lunas');
        }
        if ($row['rejected'] > 0) {
            $issues->push($row['rejected'].' ditolak');
        }
        if ($row['total_transactions'] === 0) {
            $issues->push('Belum ada transaksi');
        } elseif ($row['eligible_transactions'] === 0) {
            $issues->push('Belum ada transaksi eligible');
        }
        if ($row['profit'] < 0) {
            $issues->push('Keuntungan negatif');
        }

        return $issues;
    }

    private function key(int $userId, int $branchId, string $currency, string $type): string
    {
        return implode(':', [$userId, $branchId, $currency, $type]);
    }

    private function tierKey(int $branchId, string $currency, string $type): string
    {
        return implode(':', [$branchId, $currency, $type]);
    }
}
