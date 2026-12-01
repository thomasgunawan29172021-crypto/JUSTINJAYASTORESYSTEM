<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\IncentiveSubmission;
use App\Models\IncentiveTier;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IncentiveSettingController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['period' => ['nullable', 'date_format:Y-m']]);
        $period = $request->input('period', $this->nextEffectivePeriod());
        $effectiveDate = $this->periodDate($period);
        $tiers = $this->configurationAt($effectiveDate);

        return view('incentives.settings', [
            'tiers' => $tiers,
            'branches' => Branch::orderBy('name')->get(),
            'editingTier' => $request->filled('edit') ? $tiers->firstWhere('id', $request->integer('edit')) : null,
            'effectiveDate' => $effectiveDate,
            'period' => $period,
            'availablePeriods' => IncentiveTier::query()->select('effective_from')->distinct()
                ->orderByDesc('effective_from')->pluck('effective_from')
                ->map(fn ($date) => CarbonImmutable::parse($date)->format('Y-m'))->unique()->values(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($data) {
            $effectiveDate = $this->periodDate($data['effective_period']);
            $this->ensureSnapshot((int) $data['branch_id'], $data['currency'], $data['type'], $effectiveDate);
            IncentiveTier::updateOrCreate(
                collect($data)->only(['branch_id', 'currency', 'type', 'min_target'])->all() + ['effective_from' => $effectiveDate],
                collect($data)->only(['label', 'reward_value'])->all()
            );
        });

        return $this->redirectToPeriod($data['effective_period'], 'Target berhasil disimpan untuk periode yang dipilih.');
    }

    public function update(Request $request, IncentiveTier $tier)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($tier, $data) {
            $effectiveDate = $this->periodDate($data['effective_period']);
            $this->ensureSnapshot($tier->branch_id, $tier->currency, $tier->type, $effectiveDate);

            $sameGroup = (int) $data['branch_id'] === (int) $tier->branch_id
                && $data['currency'] === $tier->currency && $data['type'] === $tier->type;
            $sourceCount = IncentiveTier::where('branch_id', $tier->branch_id)->where('currency', $tier->currency)
                ->where('type', $tier->type)->whereDate('effective_from', $effectiveDate)->count();
            if (! $sameGroup && $sourceCount <= 1) {
                throw ValidationException::withMessages(['type' => 'Baris terakhir dalam satu grup tidak dapat dipindahkan. Tambahkan target pengganti terlebih dahulu.']);
            }

            // Baris yang diedit selalu menjadi snapshot periode yang dipilih.
            // Snapshot pada periode lain tidak pernah ditimpa.
            IncentiveTier::where('branch_id', $tier->branch_id)
                ->where('currency', $tier->currency)
                ->where('type', $tier->type)
                ->whereDate('effective_from', $effectiveDate)
                ->where('min_target', $tier->min_target)
                ->delete();

            if (! $sameGroup) {
                $this->ensureSnapshot((int) $data['branch_id'], $data['currency'], $data['type'], $effectiveDate);
            }
            IncentiveTier::updateOrCreate(
                collect($data)->only(['branch_id', 'currency', 'type', 'min_target'])->all() + ['effective_from' => $effectiveDate],
                collect($data)->only(['label', 'reward_value'])->all()
            );
        });

        return $this->redirectToPeriod($data['effective_period'], 'Target berhasil diperbarui untuk periode yang dipilih.');
    }

    public function destroy(Request $request, IncentiveTier $tier)
    {
        $request->merge(['effective_period' => $request->input('effective_period', $this->nextEffectivePeriod())]);
        $data = $request->validate(['effective_period' => ['required', 'date_format:Y-m']]);
        DB::transaction(function () use ($tier, $data) {
            $effectiveDate = $this->periodDate($data['effective_period']);
            $this->ensureSnapshot($tier->branch_id, $tier->currency, $tier->type, $effectiveDate);
            $target = IncentiveTier::where('branch_id', $tier->branch_id)
                ->where('currency', $tier->currency)
                ->where('type', $tier->type)
                ->whereDate('effective_from', $effectiveDate);
            if ((clone $target)->count() <= 1) {
                throw ValidationException::withMessages(['tier' => 'Minimal satu tingkat target harus tetap tersedia dalam setiap grup.']);
            }
            $target->where('min_target', $tier->min_target)->delete();
        });

        return $this->redirectToPeriod($data['effective_period'], 'Target dihapus dari periode yang dipilih; periode lain tetap aman.');
    }

    public function copyToAll(Request $request)
    {
        $request->merge(['effective_period' => $request->input('effective_period', $this->nextEffectivePeriod())]);
        $data = $request->validate([
            'source_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'currency' => ['required', Rule::in(array_keys(IncentiveSubmission::CURRENCIES))],
            'type' => ['required', Rule::in(array_keys(IncentiveTier::TYPES))],
            'effective_period' => ['required', 'date_format:Y-m'],
        ]);

        DB::transaction(function () use ($data) {
            $effectiveDate = $this->periodDate($data['effective_period']);
            $this->ensureSnapshot((int) $data['source_branch_id'], $data['currency'], $data['type'], $effectiveDate);
            $source = IncentiveTier::where('branch_id', $data['source_branch_id'])
                ->where('currency', $data['currency'])->where('type', $data['type'])
                ->whereDate('effective_from', $effectiveDate)->orderBy('min_target')->get();

            foreach (Branch::where('id', '!=', $data['source_branch_id'])->pluck('id') as $branchId) {
                IncentiveTier::where('branch_id', $branchId)->where('currency', $data['currency'])
                    ->where('type', $data['type'])->whereDate('effective_from', $effectiveDate)->delete();
                foreach ($source as $tier) {
                    IncentiveTier::create([
                        'branch_id' => $branchId, 'currency' => $tier->currency, 'type' => $tier->type,
                        'effective_from' => $effectiveDate, 'label' => $tier->label,
                        'min_target' => $tier->min_target, 'reward_value' => $tier->reward_value,
                    ]);
                }
            }
        });

        return $this->redirectToPeriod($data['effective_period'], 'Pengaturan grup berhasil disalin ke semua cabang untuk periode yang dipilih.');
    }

    public function copyPeriod(Request $request)
    {
        $data = $request->validate([
            'source_period' => ['required', 'date_format:Y-m', 'different:target_period'],
            'target_period' => ['required', 'date_format:Y-m'],
        ]);
        $sourceDate = $this->periodDate($data['source_period']);
        $targetDate = $this->periodDate($data['target_period']);
        $source = $this->configurationAt($sourceDate);

        if ($source->isEmpty()) {
            throw ValidationException::withMessages([
                'source_period' => 'Tidak ada konfigurasi target yang aktif pada periode sumber.',
            ]);
        }

        $copiedGroups = 0;
        $skippedGroups = 0;
        DB::transaction(function () use ($source, $targetDate, &$copiedGroups, &$skippedGroups) {
            $source->groupBy(fn ($tier) => implode('|', [$tier->branch_id, $tier->currency, $tier->type]))
                ->each(function (Collection $group) use ($targetDate, &$copiedGroups, &$skippedGroups) {
                    $first = $group->first();
                    $targetExists = IncentiveTier::where('branch_id', $first->branch_id)
                        ->where('currency', $first->currency)
                        ->where('type', $first->type)
                        ->whereDate('effective_from', $targetDate)
                        ->exists();

                    // Copy periode bersifat non-destructive dan aman diulang.
                    // Grup tujuan yang sudah punya snapshot tidak pernah ditimpa.
                    if ($targetExists) {
                        $skippedGroups++;

                        return;
                    }

                    $group->each(function (IncentiveTier $tier) use ($targetDate) {
                        IncentiveTier::create([
                            'branch_id' => $tier->branch_id,
                            'currency' => $tier->currency,
                            'type' => $tier->type,
                            'effective_from' => $targetDate,
                            'label' => $tier->label,
                            'min_target' => $tier->min_target,
                            'reward_value' => $tier->reward_value,
                        ]);
                    });
                    $copiedGroups++;
                });
        });

        return $this->redirectToPeriod(
            $data['target_period'],
            'Konfigurasi '.$data['source_period'].' disalin ke '.$data['target_period'].': '.$copiedGroups.' grup ditambahkan, '.$skippedGroups.' grup dilewati karena sudah memiliki snapshot. Tidak ada data yang ditimpa.'
        );
    }

    private function validated(Request $request): array
    {
        $request->merge([
            'min_target' => $this->normalizeMoney($request->input('min_target')),
            'reward_value' => $this->normalizeDecimal($request->input('reward_value')),
            'effective_period' => $request->input('effective_period', $this->nextEffectivePeriod()),
        ]);

        return $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'currency' => ['required', Rule::in(array_keys(IncentiveSubmission::CURRENCIES))],
            'type' => ['required', Rule::in(array_keys(IncentiveTier::TYPES))],
            'effective_period' => ['required', 'date_format:Y-m'],
            'label' => ['nullable', 'string', 'max:80'],
            'min_target' => ['required', 'numeric', 'min:0'],
            'reward_value' => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function nextEffectivePeriod(): string
    {
        return now()->addMonthNoOverflow()->format('Y-m');
    }

    private function periodDate(string $period): string
    {
        return CarbonImmutable::createFromFormat('!Y-m', $period)->startOfMonth()->toDateString();
    }

    private function redirectToPeriod(string $period, string $message)
    {
        return redirect()->route('incentives.settings', ['period' => $period])->with('ok', $message);
    }

    /** Ambil satu snapshot terbaru untuk tiap kombinasi cabang/mata uang/tipe. */
    private function configurationAt(string $date): Collection
    {
        return IncentiveTier::with('branch')->whereDate('effective_from', '<=', $date)
            ->orderBy('effective_from')->orderBy('min_target')->get()
            ->groupBy(fn ($tier) => implode('|', [$tier->branch_id, $tier->currency, $tier->type]))
            ->flatMap(function (Collection $group) {
                $latest = $group->max(fn ($tier) => $tier->effective_from->format('Y-m-d'));

                return $group->filter(fn ($tier) => $tier->effective_from->format('Y-m-d') === $latest);
            })->sortBy(fn ($tier) => sprintf('%08d|%s|%s|%020.2f', $tier->branch_id, $tier->currency, $tier->type, $tier->min_target))->values();
    }

    /** Buat snapshot lengkap untuk periode pilihan sebelum satu baris diubah/dihapus. */
    private function ensureSnapshot(int $branchId, string $currency, string $type, string $effectiveDate): void
    {
        if (IncentiveTier::where('branch_id', $branchId)->where('currency', $currency)->where('type', $type)
            ->whereDate('effective_from', $effectiveDate)->exists()) {
            return;
        }

        $sourceDate = IncentiveTier::where('branch_id', $branchId)->where('currency', $currency)->where('type', $type)
            ->whereDate('effective_from', '<', $effectiveDate)->max('effective_from');
        if (! $sourceDate) {
            return;
        }

        IncentiveTier::where('branch_id', $branchId)->where('currency', $currency)->where('type', $type)
            ->whereDate('effective_from', $sourceDate)->orderBy('min_target')->get()->each(function ($tier) use ($effectiveDate) {
                IncentiveTier::create([
                    'branch_id' => $tier->branch_id, 'currency' => $tier->currency, 'type' => $tier->type,
                    'effective_from' => $effectiveDate, 'label' => $tier->label,
                    'min_target' => $tier->min_target, 'reward_value' => $tier->reward_value,
                ]);
            });
    }

    private function normalizeMoney(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        $value = trim(str_ireplace(['Rp', 'NT$', 'NTD', ' '], '', $value));

        return $value === '' ? $value : str_replace(',', '.', str_replace('.', '', $value));
    }

    private function normalizeDecimal(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        $value = trim(str_replace(' ', '', $value));
        if ($value === '') {
            return $value;
        }

        return str_contains($value, ',') ? str_replace(',', '.', str_replace('.', '', $value)) : $value;
    }
}
