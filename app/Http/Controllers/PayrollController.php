<?php

namespace App\Http\Controllers;

use App\Models\PayrollAudit;
use App\Models\PayrollBackup;
use App\Models\PayrollDebt;
use App\Models\PayrollDebtPayment;
use App\Models\PayrollEmployee;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\ManualPayrollService;
use App\Services\PayrollAuditService;
use App\Services\PayrollBackupService;
use App\Services\PayrollCalculator;
use App\Services\PayrollImportService;
use App\Services\PayrollPublicationService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

class PayrollController extends Controller
{
    public function index(Request $request, ManualPayrollService $payroll, PayrollCalculator $calculator)
    {
        $settings = $payroll->settings($request->user());
        $periodValue = $request->validate(['period' => ['nullable', 'date_format:Y-m']])['period'] ?? $settings->current_period;
        $period = $payroll->period($periodValue, $request->user());
        $isCurrent = $periodValue === $settings->current_period;

        if ($isCurrent) {
            PayrollEmployee::query()
                ->where('is_enrolled', true)
                ->whereHas('user', fn ($query) => $query->where('is_active', true)->whereNull('deleted_at'))
                ->with('user')
                ->each(fn ($employee) => $payroll->ensureEntry($employee, $period, $request->user()));
        }

        $entries = PayrollEntry::query()
            ->where('payroll_period_id', $period->id)
            ->where('is_included', true)
            ->with(['payrollEmployee.user', 'payrollEmployee.debts', 'payrollEmployee.debtPayments'])
            ->orderBy('payroll_name')
            ->get()
            ->map(fn ($entry) => ['entry' => $entry, 'calculation' => $calculator->calculate($entry, $period)]);

        $enrolledIds = PayrollEmployee::where('is_enrolled', true)->pluck('user_id')->filter();

        return view('payroll.index', [
            'settings' => $settings,
            'period' => $period,
            'periods' => PayrollPeriod::orderByDesc('period')->get(),
            'rows' => $entries,
            'isCurrent' => $isCurrent,
            'latestFinished' => PayrollPeriod::whereNotNull('finished_at')->orderByDesc('period')->first(),
            'availableUsers' => User::where('is_active', true)->whereNotIn('id', $enrolledIds)->orderBy('name')->get(),
            'initialUsers' => PayrollEmployee::count() === 0 ? User::where('is_active', true)->orderBy('name')->get() : collect(),
        ]);
    }

    public function onboard(Request $request, ManualPayrollService $payroll)
    {
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);
        $settings = $payroll->settings($request->user());
        $period = $payroll->period($settings->current_period, $request->user());

        foreach (User::where('is_active', true)->whereIn('id', $data['user_ids'])->get() as $user) {
            $employee = $payroll->enroll($user, $request->user());
            $payroll->ensureEntry($employee, $period, $request->user());
        }
        $payroll->markDirty($period, $request->user());

        return redirect()->route('payroll.index')->with('ok', 'Daftar awal karyawan payroll berhasil dibuat.');
    }

    public function addEmployee(Request $request, ManualPayrollService $payroll)
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $user = User::where('is_active', true)->findOrFail($data['user_id']);
        $settings = $payroll->settings($request->user());
        $period = $payroll->period($settings->current_period, $request->user());
        $employee = $payroll->enroll($user, $request->user());
        $payroll->ensureEntry($employee, $period, $request->user());
        $payroll->markDirty($period, $request->user());

        return back()->with('ok', "{$user->name} ditambahkan ke payroll.");
    }

    public function removeEmployee(Request $request, PayrollEmployee $employee, PayrollAuditService $audit, ManualPayrollService $payroll)
    {
        $settings = $payroll->settings($request->user());
        $period = $payroll->period($settings->current_period, $request->user());
        $entry = PayrollEntry::where('payroll_period_id', $period->id)
            ->where('payroll_employee_id', $employee->id)
            ->first();
        $before = ['employee' => $employee->toArray(), 'entry' => $entry?->toArray()];

        $employee->update(['is_enrolled' => false, 'updated_by' => $request->user()->id]);
        $entry?->update(['is_included' => false, 'updated_by' => $request->user()->id]);
        $payroll->markDirty($period, $request->user());
        $audit->record($request->user(), 'employee.removed', $settings->current_period, $employee, $before, [
            'employee' => $employee->fresh()->toArray(),
            'entry' => $entry?->fresh()->toArray(),
        ]);

        return back()->with('ok', "{$employee->display_name} dikeluarkan dari daftar aktif. Riwayatnya tetap aman.");
    }

    public function updateEntry(Request $request, PayrollEntry $entry, ManualPayrollService $payroll, PayrollAuditService $audit, PayrollCalculator $calculator)
    {
        $this->normalizeMoneyInputs($request, [
            'base_salary', 'diligence_pay', 'overtime_pay', 'incentive_pay',
            'off_deduction_rate', 'debt_deduction', 'routine_installment', 'deduction_amounts',
        ]);
        $data = $request->validate([
            'payroll_name' => ['required', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'base_salary' => ['required', 'integer', 'min:0'],
            'diligence_pay' => ['required', 'integer', 'min:0'],
            'overtime_pay' => ['required', 'integer', 'min:0'],
            'incentive_pay' => ['required', 'integer', 'min:0'],
            'off_days' => ['required', 'integer', 'min:0', 'max:366'],
            'off_deduction_rate' => ['required', 'integer', 'min:0'],
            'debt_deduction' => ['required', 'integer', 'min:0'],
            'routine_installment' => ['required', 'integer', 'min:0'],
            'deduction_labels' => ['nullable', 'array'],
            'deduction_labels.*' => ['nullable', 'string', 'max:100'],
            'deduction_amounts' => ['nullable', 'array'],
            'deduction_amounts.*' => ['nullable', 'integer', 'min:0'],
        ]);
        $labels = $data['deduction_labels'] ?? [];
        $amounts = $data['deduction_amounts'] ?? [];
        $deductions = collect($labels)->map(fn ($label, $index) => [
            'label' => trim((string) $label) ?: 'Potongan lain',
            'amount' => max(0, (int) ($amounts[$index] ?? 0)),
        ])->filter(fn ($item) => $item['amount'] > 0 || $item['label'] !== 'Potongan lain')->values()->all();
        unset($data['deduction_labels'], $data['deduction_amounts']);

        $entry->load('payrollPeriod', 'payrollEmployee.user');
        $period = $entry->payrollPeriod;
        $employee = $entry->payrollEmployee;
        $before = ['entry' => $entry->toArray(), 'profile' => $employee?->toArray()];
        $entry->update($data + ['other_deductions' => $deductions, 'updated_by' => $request->user()->id]);

        $settings = $payroll->settings($request->user());
        if ($employee && $period->period === $settings->current_period) {
            $employee->update([
                'display_name' => $data['payroll_name'],
                'diligence_pay' => $data['diligence_pay'],
                'custom_off_deduction' => $data['off_deduction_rate'],
                'routine_installment' => $data['routine_installment'],
                'recurring_deductions' => $deductions,
                'updated_by' => $request->user()->id,
            ]);
            $employee->user?->update(['base_salary' => $data['base_salary']]);
        }
        if ($period->finished_at && $employee) {
            $payroll->syncPayment($entry->fresh(['payrollPeriod', 'payrollEmployee.debts', 'payrollEmployee.debtPayments']), $request->user());
        }
        $payroll->markDirty($period, $request->user());
        $after = ['entry' => $entry->fresh()->toArray(), 'profile' => $employee?->fresh()->toArray()];
        $audit->record($request->user(), 'entry.updated', $period->period, $employee, $before, $after, [], PayrollEntry::class, $entry->id);

        if ($request->expectsJson()) {
            $freshEntry = $entry->fresh(['payrollPeriod', 'payrollEmployee.debts', 'payrollEmployee.debtPayments']);

            return response()->json([
                'message' => "Data gaji {$data['payroll_name']} tersimpan.",
                'calculation' => $calculator->calculate($freshEntry, $freshEntry->payrollPeriod),
                'saved_at' => now()->format('H:i:s'),
            ]);
        }

        return back()->with('ok', "Data gaji {$data['payroll_name']} tersimpan.");
    }

    public function updateSettings(Request $request, ManualPayrollService $payroll, PayrollAuditService $audit)
    {
        $this->normalizeMoneyInputs($request, ['default_off_deduction']);
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'store_name' => ['required', 'string', 'max:150'],
            'free_off_days' => ['required', 'integer', 'min:0', 'max:31'],
            'default_off_deduction' => ['required', 'integer', 'min:0'],
            'paper_size' => ['required', Rule::in(['a4', 'nota'])],
        ]);
        $data['forfeit_diligence'] = $request->boolean('forfeit_diligence');
        $period = $payroll->period($data['period'], $request->user());
        $before = $period->only(['store_name', 'free_off_days', 'default_off_deduction', 'forfeit_diligence', 'paper_size']);
        $period->update($data + ['updated_by' => $request->user()->id, 'is_dirty' => true]);
        $settings = $payroll->settings($request->user());
        if ($settings->current_period === $period->period) {
            $settings->update(collect($data)->except('period')->all() + ['updated_by' => $request->user()->id]);
        }
        $audit->record($request->user(), 'settings.updated', $period->period, null, $before, $period->fresh()->only(array_keys($before)), [], PayrollPeriod::class, $period->id);

        return back()->with('ok', 'Pengaturan payroll tersimpan.');
    }

    public function addDebt(Request $request, PayrollEmployee $employee, ManualPayrollService $payroll, PayrollAuditService $audit)
    {
        $this->normalizeMoneyInputs($request, ['amount']);
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'debt_date' => ['nullable', 'date'],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:150'],
        ]);
        $debtData = $data;
        unset($debtData['period']);
        $debt = $employee->debts()->create($debtData + ['created_by' => $request->user()->id]);
        $period = $payroll->period($data['period'], $request->user());
        $payroll->markDirty($period, $request->user());
        $audit->record($request->user(), 'debt.created', $period->period, $employee, null, $debt->toArray(), [], PayrollDebt::class, $debt->id);

        return back()->with('ok', 'Utang/kasbon ditambahkan.');
    }

    public function deleteDebt(Request $request, PayrollDebt $debt, ManualPayrollService $payroll, PayrollAuditService $audit)
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m']]);
        $employee = $debt->payrollEmployee;
        $before = $debt->toArray();
        $debt->delete();
        $period = $payroll->period($data['period'], $request->user());
        $payroll->markDirty($period, $request->user());
        $audit->record($request->user(), 'debt.deleted', $period->period, $employee, $before, null, [], PayrollDebt::class, $before['id']);

        return back()->with('ok', 'Catatan utang dihapus.');
    }

    public function addPayment(Request $request, PayrollEmployee $employee, ManualPayrollService $payroll, PayrollAuditService $audit)
    {
        $this->normalizeMoneyInputs($request, ['amount']);
        $data = $request->validate([
            'view_period' => ['required', 'date_format:Y-m'],
            'payment_date' => ['nullable', 'date'],
            'period' => ['nullable', 'date_format:Y-m'],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:150'],
        ]);
        $viewPeriod = $data['view_period'];
        unset($data['view_period']);
        $payment = $employee->debtPayments()->create($data + ['source' => 'manual', 'created_by' => $request->user()->id]);
        $period = $payroll->period($viewPeriod, $request->user());
        $payroll->markDirty($period, $request->user());
        $audit->record($request->user(), 'debt_payment.created', $viewPeriod, $employee, null, $payment->toArray(), [], PayrollDebtPayment::class, $payment->id);

        return back()->with('ok', 'Riwayat cicilan manual ditambahkan.');
    }

    public function deletePayment(Request $request, PayrollDebtPayment $payment, ManualPayrollService $payroll, PayrollAuditService $audit)
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m']]);
        $employee = $payment->payrollEmployee;
        $before = $payment->toArray();
        $payment->delete();
        $period = $payroll->period($data['period'], $request->user());
        $payroll->markDirty($period, $request->user());
        $audit->record($request->user(), 'debt_payment.deleted', $period->period, $employee, $before, null, [], PayrollDebtPayment::class, $before['id']);

        return back()->with('ok', 'Riwayat cicilan dihapus.');
    }

    public function finish(Request $request, ManualPayrollService $payroll, PayrollBackupService $backups)
    {
        $settings = $payroll->settings($request->user());
        $period = PayrollPeriod::where('period', $settings->current_period)->firstOrFail();
        $result = $backups->finish($period, $request->user());

        return redirect()->route('payroll.index', ['period' => $result['next_period']])
            ->with('ok', count($result['backups']).' backup immutable dibuat. Payroll berpindah ke '.$result['next_period'].'.');
    }

    public function reopen(Request $request, PayrollPeriod $period, PayrollBackupService $backups)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $backups->reopen($period, $request->user(), $data['reason']);

        return redirect()->route('payroll.index', ['period' => $period->period])
            ->with('ok', 'Finalisasi dibatalkan. Slip dan notifikasi ditarik; periode kembali aktif untuk diperbaiki.');
    }

    public function publishRevision(Request $request, PayrollEntry $entry, PayrollPublicationService $publications)
    {
        $entry->load('payrollPeriod');
        abort_unless($entry->is_included, 422, 'Karyawan ini sudah dikeluarkan dari periode payroll.');
        abort_unless(
            $entry->payrollPeriod->finished_at,
            422,
            'Periode ini belum pernah diselesaikan. Gunakan tombol Selesai Gajian untuk publikasi pertama.'
        );

        $publication = $publications->publishEntry($entry, $request->user(), true);

        return back()->with('ok', "Revisi slip {$entry->payroll_name} diterbitkan (revisi {$publication->revision}).");
    }

    public function printEntry(PayrollEntry $entry, PayrollCalculator $calculator)
    {
        $entry->load(['payrollPeriod', 'payrollEmployee.debts', 'payrollEmployee.debtPayments']);
        abort_unless($entry->is_included, 404);
        $period = $entry->payrollPeriod;
        $calculation = $calculator->calculate($entry, $period);

        return view('my-salary.print', [
            'payload' => [
                'store_name' => $period->store_name,
                'entry' => $entry->toArray(),
                'calculation' => $calculation,
            ],
            'periodValue' => $period->period,
            'employeeName' => $entry->payroll_name,
            'documentDate' => now(),
            'documentStatus' => 'Pratinjau CEO',
        ]);
    }

    public function backups(Request $request)
    {
        $backups = PayrollBackup::query()
            ->when($request->filled('period'), fn ($query) => $query->where('period', $request->string('period')))
            ->orderByDesc('created_at')->paginate(20)->withQueryString();

        return view('payroll.backups.index', compact('backups'));
    }

    public function showBackup(PayrollBackup $backup)
    {
        return view('payroll.backups.show', compact('backup'));
    }

    public function exportBackup(PayrollBackup $backup)
    {
        $filename = 'payroll-'.$backup->period.'-revisi-'.$backup->revision.'.json';
        $content = json_encode($backup->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return response($content, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function importForm()
    {
        return view('payroll.import', ['preview' => null]);
    }

    public function importPreview(Request $request, PayrollImportService $importer)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:json,txt', 'max:5120']]);
        try {
            $source = json_decode($request->file('file')->get(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['file' => 'File JSON rusak atau tidak valid.']);
        }

        return $this->renderImportPreview($request, $importer->normalize($source));
    }

    public function restorePreview(Request $request, PayrollBackup $backup)
    {
        return $this->renderImportPreview($request, $backup->payload, $backup);
    }

    public function importApply(Request $request, PayrollImportService $importer)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'target_period' => ['required', 'date_format:Y-m'],
            'mapping' => ['nullable', 'array'],
            'mapping.*' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $sessionKey = 'payroll_import.'.$data['token'];
        $payload = $request->session()->get($sessionKey);
        if (! is_array($payload)) {
            throw ValidationException::withMessages(['file' => 'Sesi impor sudah kedaluwarsa. Pilih file/backup lagi.']);
        }
        $period = $importer->apply($payload, $data['mapping'] ?? [], $data['target_period'], $request->user());
        $request->session()->forget($sessionKey);

        return redirect()->route('payroll.index', ['period' => $period->period])
            ->with('ok', 'Seluruh periode berhasil diganti dari backup. Backup sumber tetap utuh.');
    }

    public function audit(Request $request)
    {
        $filters = $request->validate([
            'period' => ['nullable', 'date_format:Y-m'],
            'event' => ['nullable', 'string', 'max:80'],
            'actor' => ['nullable', 'string', 'max:100'],
            'employee' => ['nullable', 'string', 'max:100'],
        ]);
        $audits = PayrollAudit::query()
            ->when($filters['period'] ?? null, fn ($query, $value) => $query->where('period', $value))
            ->when($filters['event'] ?? null, fn ($query, $value) => $query->where('event', $value))
            ->when($filters['actor'] ?? null, fn ($query, $value) => $query->where('actor_name', 'like', '%'.$value.'%'))
            ->when($filters['employee'] ?? null, fn ($query, $value) => $query->where('employee_name', 'like', '%'.$value.'%'))
            ->orderByDesc('created_at')->paginate(30)->withQueryString();

        $eventOptions = PayrollAudit::eventLabels();

        return view('payroll.audit', compact('audits', 'filters', 'eventOptions'));
    }

    public function print(Request $request, PayrollCalculator $calculator)
    {
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'type' => ['required', Rule::in(['slips', 'summary'])],
        ]);
        $period = PayrollPeriod::where('period', $data['period'])->firstOrFail();
        $rows = PayrollEntry::where('payroll_period_id', $period->id)
            ->where('is_included', true)
            ->with(['payrollEmployee.debts', 'payrollEmployee.debtPayments'])
            ->orderBy('payroll_name')->get()
            ->map(fn ($entry) => ['entry' => $entry, 'calculation' => $calculator->calculate($entry, $period)]);

        return view('payroll.print', ['period' => $period, 'rows' => $rows, 'type' => $data['type']]);
    }

    private function renderImportPreview(Request $request, array $payload, ?PayrollBackup $backup = null)
    {
        $token = (string) Str::uuid();
        $request->session()->put('payroll_import.'.$token, $payload);
        $users = User::where('is_active', true)->orderBy('name')->get();
        $preselected = [];
        foreach ($payload['employees'] ?? [] as $index => $employee) {
            $match = null;
            if (! empty($employee['account_uuid'])) {
                $match = $users->firstWhere('payroll_uuid', $employee['account_uuid']);
            }
            if (! $match && ! empty($employee['user_id'])) {
                $match = $users->firstWhere('id', (int) $employee['user_id']);
            }
            $preselected[$index] = $match?->id;
        }

        return view('payroll.import', compact('payload', 'token', 'users', 'preselected', 'backup') + ['preview' => $payload]);
    }

    /** @param array<int, string> $fields */
    private function normalizeMoneyInputs(Request $request, array $fields): void
    {
        $normalized = [];
        $clean = fn ($item) => is_string($item)
            ? str_replace('.', '', preg_replace('/^\s*rp\s*/i', '', trim($item)))
            : $item;
        foreach ($fields as $field) {
            if (! $request->exists($field)) {
                continue;
            }
            $value = $request->input($field);
            $normalized[$field] = is_array($value)
                ? array_map($clean, $value)
                : $clean($value);
        }
        $request->merge($normalized);
    }
}
