<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\PayrollEmployee;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Models\UserDeletionAudit;
use App\Services\ManualPayrollService;
use App\Services\PayrollAuditService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'promotor_type' => ['nullable', Rule::in(['none', ...array_keys(User::PROMOTOR_TYPES)])],
        ]);

        return view('users.index', [
            'users' => User::with(['branch', 'branches'])
                ->when(($filters['promotor_type'] ?? null) === 'none', fn ($q) => $q->whereNull('promotor_type'))
                ->when(in_array($filters['promotor_type'] ?? null, array_keys(User::PROMOTOR_TYPES), true), fn ($q) => $q->where('promotor_type', $filters['promotor_type']))
                ->orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return view('users.create', [
            'roles' => UserRole::cases(),
            'branches' => Branch::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $selectedBranchIds = $this->requestedBranchIds($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // 'string' bukan 'email' — konsisten dengan akun seed (admin@admin tanpa TLD)
            'email' => ['required', 'string', 'max:100', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::enum(UserRole::class)],
            // extra_roles cuma NAMBAH hak akses. CEO dilarang jadi role tambahan.
            'extra_roles' => ['nullable', 'array'],
            'extra_roles.*' => ['string', Rule::enum(UserRole::class), Rule::notIn([UserRole::Ceo->value])],
            // branch_id tetap menjadi cabang utama agar fitur lama tetap kompatibel.
            'branch_id' => ['required', 'integer', 'exists:branches,id', Rule::in($selectedBranchIds)],
            // Semua cabang yang boleh digunakan untuk absensi.
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['required', 'integer', 'distinct', 'exists:branches,id'],
            'base_salary' => ['nullable', 'integer', 'min:0'],
            'promotor_type' => ['nullable', Rule::in(array_keys(User::PROMOTOR_TYPES))],
        ], [
            'branch_id.in' => 'Cabang utama harus termasuk cabang absensi yang dicentang.',
            'branch_ids.required' => 'Pilih minimal satu cabang absensi.',
            'branch_ids.min' => 'Pilih minimal satu cabang absensi.',
            'extra_roles.*.not_in' => 'CEO tidak bisa dijadikan role tambahan.',
        ]);

        $branchIds = collect($data['branch_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        unset($data['branch_ids']);

        $data['is_active'] = $request->boolean('is_active');
        $data['base_salary'] = $data['base_salary'] ?? 0;
        $data['promotor_type'] = ($data['promotor_type'] ?? null) ?: null;
        $data['extra_roles'] = $this->sanitizeExtraRoles($data['extra_roles'] ?? [], $data['role']);

        $user = DB::transaction(function () use ($data, $branchIds) {
            // Password otomatis di-hash oleh cast 'hashed' di model User.
            $user = User::create($data);
            $user->branches()->sync($branchIds);

            return $user;
        });

        return redirect()->route('users.index')->with('ok', "Akun {$user->name} dibuat.");
    }

    public function edit(User $user)
    {
        $user->load('branches');

        return view('users.edit', [
            'user' => $user,
            'roles' => UserRole::cases(),
            'branches' => Branch::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $previousName = $user->name;
        $previousBaseSalary = (int) $user->base_salary;
        $selectedBranchIds = $this->requestedBranchIds($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:6'], // kosong = password tidak diubah
            'role' => ['required', Rule::enum(UserRole::class)],
            // extra_roles cuma NAMBAH hak akses. CEO dilarang jadi role tambahan.
            'extra_roles' => ['nullable', 'array'],
            'extra_roles.*' => ['string', Rule::enum(UserRole::class), Rule::notIn([UserRole::Ceo->value])],
            'branch_id' => ['required', 'integer', 'exists:branches,id', Rule::in($selectedBranchIds)],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['required', 'integer', 'distinct', 'exists:branches,id'],
            'base_salary' => ['nullable', 'integer', 'min:0'],
            'promotor_type' => ['nullable', Rule::in(array_keys(User::PROMOTOR_TYPES))],
        ], [
            'branch_id.in' => 'Cabang utama harus termasuk cabang absensi yang dicentang.',
            'branch_ids.required' => 'Pilih minimal satu cabang absensi.',
            'branch_ids.min' => 'Pilih minimal satu cabang absensi.',
            'extra_roles.*.not_in' => 'CEO tidak bisa dijadikan role tambahan.',
        ]);

        $branchIds = collect($data['branch_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        unset($data['branch_ids']);

        $data['is_active'] = $request->boolean('is_active');
        $data['promotor_type'] = ($data['promotor_type'] ?? null) ?: null;
        $data['extra_roles'] = $this->sanitizeExtraRoles($data['extra_roles'] ?? [], $data['role']);

        // Anti kunci diri sendiri: CEO tidak boleh menonaktifkan
        // atau menurunkan role akunnya yang sedang dipakai.
        if ($user->id === $request->user()->id) {
            if (! $data['is_active'] || $data['role'] !== UserRole::Ceo->value) {
                return back()->withInput()->withErrors([
                    'role' => 'Tidak bisa menonaktifkan atau mengubah role akun yang sedang Anda pakai.',
                ]);
            }
        }

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        if (blank($data['base_salary'] ?? null)) {
            unset($data['base_salary']);
        }

        DB::transaction(function () use ($user, $data, $branchIds) {
            $user->update($data);
            $user->branches()->sync($branchIds);
        });

        $freshUser = $user->fresh();
        $this->syncCurrentPayrollIdentity($request, $freshUser, $previousName);
        $this->syncCurrentPayrollSalary($request, $freshUser, $previousBaseSalary);

        return redirect()->route('users.index')->with('ok', "Akun {$user->name} diperbarui.");
    }

    public function destroy(Request $request, User $user)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['user' => 'Tidak bisa menghapus akun sendiri.']);
        }

        try {
            DB::transaction(function () use ($request, $user, $data) {
                $snapshot = $this->deletionSnapshot($request, $user, 'soft_deleted', $data['reason']);
                $user->update(['is_active' => false]);
                $user->delete();
                UserDeletionAudit::create($snapshot);
            });
        } catch (QueryException) {
            // FK constraint: user sudah tercatat di tiket/riwayat — data historis tidak boleh yatim.
            return back()->withErrors([
                'user' => "Akun {$user->name} tidak bisa dihapus karena sudah tercatat di riwayat tiket. Gunakan Nonaktifkan.",
            ]);
        }

        return redirect()->route('users.index')->with('ok', "Akun {$user->name} dipindahkan ke Trash dan bisa direstore.");
    }

    public function trash()
    {
        return view('users.trash', [
            'users' => User::onlyTrashed()->orderByDesc('deleted_at')->get(),
            'audits' => UserDeletionAudit::orderByDesc('created_at')->limit(100)->get(),
        ]);
    }

    public function restore(Request $request, int $id)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $user = User::onlyTrashed()->findOrFail($id);

        DB::transaction(function () use ($request, $user, $data) {
            $user->restore();
            $user->update(['is_active' => true]);
            UserDeletionAudit::create($this->deletionSnapshot($request, $user, 'restored', $data['reason']));
        });

        return redirect()->route('users.trash')->with('ok', "Akun {$user->name} direstore dan diaktifkan kembali.");
    }

    public function forceDelete(Request $request, int $id)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirmation_name' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);
        $user = User::onlyTrashed()->findOrFail($id);

        if (! Hash::check($data['password'], $request->user()->password)) {
            return back()->withErrors(['password' => 'Password CEO salah.']);
        }
        if (! hash_equals($user->name, $data['confirmation_name'])) {
            return back()->withErrors(['confirmation_name' => 'Nama konfirmasi harus sama persis dengan nama akun.']);
        }
        $dependencies = $this->historicalDependencies($user->id);
        if ($dependencies !== []) {
            return back()->withErrors([
                'user' => 'Hard delete ditolak karena akun masih memiliki riwayat penting: '.implode(', ', $dependencies).'. Biarkan akun tetap di Trash.',
            ]);
        }

        $snapshot = $this->deletionSnapshot($request, $user, 'hard_deleted', $data['reason']);
        try {
            DB::transaction(function () use ($user, $snapshot) {
                $user->forceDelete();
                UserDeletionAudit::create($snapshot);
            });
        } catch (QueryException) {
            return back()->withErrors(['user' => 'Hard delete ditolak database karena akun masih terhubung dengan data lain.']);
        }

        return redirect()->route('users.trash')->with('ok', "Akun {$snapshot['subject_name']} dihapus permanen. Audit penghapusan tetap tersimpan.");
    }

    private function deletionSnapshot(Request $request, User $subject, string $action, string $reason): array
    {
        return [
            'actor_id' => $request->user()->id,
            'actor_name' => $request->user()->name,
            'subject_user_id' => $subject->id,
            'subject_payroll_uuid' => $subject->payroll_uuid,
            'subject_name' => $subject->name,
            'subject_email' => $subject->email,
            'action' => $action,
            'reason' => $reason,
            'metadata' => ['role' => $subject->role?->value ?? (string) $subject->role],
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ];
    }

    /** @return array<int, string> */
    private function historicalDependencies(int $userId): array
    {
        $checks = [
            'payroll_employees' => ['user_id' => 'Payroll'],
            'payslips' => ['user_id' => 'Slip payroll lama', 'issued_by' => 'Penerbit slip'],
            'attendances' => ['user_id' => 'Absensi'],
            'leave_requests' => ['user_id' => 'Izin/cuti', 'decided_by' => 'Approval izin'],
            'service_tickets' => ['created_by' => 'Pembuat tiket', 'technician_id' => 'Teknisi tiket', 'admin_id' => 'Admin tiket'],
            'attendance_corrections' => ['corrected_by' => 'Koreksi absensi'],
            'calendar_events' => ['created_by' => 'Kalender'],
            'incentive_submissions' => ['submitted_by' => 'Pengajuan insentif', 'decision_by' => 'Keputusan insentif', 'payment_checked_by' => 'Pembayaran insentif'],
            'incentive_participants' => ['user_id' => 'Peserta insentif'],
            'purchases' => ['created_by' => 'Penjualan'],
            'customer_follow_ups' => ['completed_by' => 'Follow-up pelanggan'],
            'social_videos' => ['user_id' => 'Video sosmed', 'added_by' => 'Input video'],
            'postings' => ['posted_by' => 'Posting sosmed', 'corrected_by' => 'Koreksi posting'],
        ];
        $found = [];
        foreach ($checks as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column => $label) {
                if (Schema::hasColumn($table, $column) && DB::table($table)->where($column, $userId)->exists()) {
                    $found[] = $label;
                }
            }
        }

        return array_values(array_unique($found));
    }

    private function syncCurrentPayrollSalary(Request $request, User $user, int $previousBaseSalary): void
    {
        $newBaseSalary = (int) $user->base_salary;
        if ($newBaseSalary === $previousBaseSalary
            || ! Schema::hasTable('payroll_settings')
            || ! Schema::hasTable('payroll_entries')) {
            return;
        }

        $settings = PayrollSetting::first();
        $employee = PayrollEmployee::where('user_id', $user->id)->first();
        $period = $settings ? PayrollPeriod::where('period', $settings->current_period)->first() : null;
        $entry = $employee && $period
            ? PayrollEntry::where('payroll_employee_id', $employee->id)
                ->where('payroll_period_id', $period->id)
                ->first()
            : null;
        if (! $entry) {
            return;
        }

        $before = $entry->toArray();
        DB::transaction(function () use ($request, $entry, $period, $newBaseSalary) {
            $entry->update([
                'base_salary' => $newBaseSalary,
                'updated_by' => $request->user()->id,
            ]);
            $period->update([
                'is_dirty' => true,
                'updated_by' => $request->user()->id,
            ]);
        });

        app(PayrollAuditService::class)->record(
            $request->user(),
            'entry.base_salary_synced',
            $period->period,
            $employee,
            $before,
            $entry->fresh()->toArray(),
            ['source' => 'user_management'],
            PayrollEntry::class,
            $entry->id,
        );
    }

    private function syncCurrentPayrollIdentity(Request $request, User $user, string $previousName): void
    {
        if ($user->name === $previousName
            || ! Schema::hasTable('payroll_settings')
            || ! Schema::hasTable('payroll_entries')) {
            return;
        }

        $settings = PayrollSetting::first();
        $employee = PayrollEmployee::where('user_id', $user->id)->first();
        $period = $settings ? PayrollPeriod::where('period', $settings->current_period)->first() : null;
        $entry = $employee && $period
            ? PayrollEntry::where('payroll_employee_id', $employee->id)
                ->where('payroll_period_id', $period->id)
                ->first()
            : null;

        if ($entry) {
            app(ManualPayrollService::class)->syncEntryIdentity(
                $entry,
                $user,
                $request->user(),
                $previousName,
            );
        }
    }

    /** @return array<int> ID cabang absensi dari checkbox form. */
    protected function requestedBranchIds(Request $request): array
    {
        return collect((array) $request->input('branch_ids', []))
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Bersihkan role tambahan sebelum disimpan:
     * - buang CEO (belt-and-suspenders — validasi sudah menolak, ini jaga kalau lolos),
     * - buang duplikat jabatan utama (mubazir; union sudah menyertakannya),
     * - dedup, dan simpan null kalau kosong biar kolomnya rapi.
     *
     * @param  array<int, string>  $extras
     * @return array<int, string>|null
     */
    protected function sanitizeExtraRoles(array $extras, string $primaryRole): ?array
    {
        $clean = collect($extras)
            ->map(fn ($r) => (string) $r)
            ->reject(fn ($r) => $r === UserRole::Ceo->value)
            ->reject(fn ($r) => $r === $primaryRole)
            ->unique()
            ->values()
            ->all();

        return $clean ?: null;
    }
}
