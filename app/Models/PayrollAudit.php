<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class PayrollAudit extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'before_data' => 'array',
            'after_data' => 'array',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public static function eventLabels(): array
    {
        return [
            'entry.updated' => 'Rincian gaji diperbarui',
            'entry.account_identity_synced' => 'Nama akun disinkronkan',
            'entry.base_salary_synced' => 'Gaji pokok disinkronkan',
            'employee.enrolled' => 'Karyawan ditambahkan ke payroll',
            'employee.reenrolled' => 'Karyawan dimasukkan kembali',
            'employee.removed' => 'Karyawan dikeluarkan dari payroll',
            'employee.imported' => 'Data karyawan diimpor',
            'settings.updated' => 'Pengaturan payroll diperbarui',
            'debt.created' => 'Kasbon/utang ditambahkan',
            'debt.deleted' => 'Kasbon/utang dihapus',
            'debt_payment.created' => 'Cicilan kasbon dicatat',
            'debt_payment.deleted' => 'Catatan cicilan dihapus',
            'backup.created' => 'Backup payroll dibuat',
            'period.imported' => 'Data periode dipulihkan',
            'payroll.finished' => 'Gajian diselesaikan',
            'payroll.reopened' => 'Finalisasi gajian dibatalkan dan slip ditarik',
            'payslip.published' => 'Slip gaji diterbitkan',
            'payslip.revision_published' => 'Revisi slip gaji diterbitkan',
        ];
    }

    public function eventLabel(): string
    {
        return static::eventLabels()[$this->event]
            ?? Str::headline(str_replace(['.', '_'], ' ', $this->event));
    }

    /**
     * @return array<int, array{field: string, before: string, after: string}>
     */
    public function humanChanges(): array
    {
        $before = $this->flattenAuditData($this->before_data);
        $after = $this->flattenAuditData($this->after_data);
        $paths = array_values(array_unique([...array_keys($before), ...array_keys($after)]));
        $changes = [];

        foreach ($paths as $path) {
            $beforeExists = array_key_exists($path, $before);
            $afterExists = array_key_exists($path, $after);
            $beforeValue = $beforeExists ? $before[$path] : null;
            $afterValue = $afterExists ? $after[$path] : null;

            if ($beforeExists && $afterExists && $beforeValue === $afterValue) {
                continue;
            }

            $changes[] = [
                'field' => $this->fieldLabel($path),
                'before' => $beforeExists ? $this->formatAuditValue($path, $beforeValue) : '—',
                'after' => $afterExists ? $this->formatAuditValue($path, $afterValue) : '—',
            ];
        }

        return $changes;
    }

    private function flattenAuditData(?array $data, string $prefix = ''): array
    {
        if ($data === null) {
            return [];
        }

        $flat = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            $path = $prefix === '' ? $key : $prefix.'.'.$key;

            if ($this->isTechnicalField($key)) {
                continue;
            }

            if (is_array($value) && $value !== []) {
                $flat += $this->flattenAuditData($value, $path);
            } elseif (! is_array($value)) {
                $flat[$path] = $value;
            }
        }

        return $flat;
    }

    private function isTechnicalField(string $field): bool
    {
        return in_array($field, [
            'id', 'user_id', 'payroll_employee_id', 'payroll_period_id',
            'created_by', 'updated_by', 'published_by', 'finished_by', 'created_at', 'updated_at',
            'account_uuid', 'payroll_uuid', 'subject_id', 'subject_type',
            'backup_uuid', 'backup_uuids', 'uuid', 'checksum',
            'is_dirty', 'last_backup_revision',
        ], true);
    }

    private function fieldLabel(string $path): string
    {
        $segments = explode('.', $path);
        $field = end($segments);
        $labels = [
            'payroll_name' => 'Nama di payroll & cetakan',
            'notes' => 'Keterangan gaji dari CEO',
            'account_name' => 'Nama akun',
            'display_name' => 'Nama karyawan',
            'base_salary' => 'Gaji pokok',
            'diligence_pay' => 'Uang kerajinan',
            'overtime_pay' => 'Uang lembur',
            'incentive_pay' => 'Insentif / bonus',
            'gross' => 'Total pendapatan kotor',
            'payable' => 'Gaji yang harus dibayar',
            'net' => 'Gaji bersih',
            'off_days' => 'Jumlah hari off',
            'off_excess' => 'Hari off melebihi jatah',
            'off_rate' => 'Tarif potongan off',
            'off_deduction' => 'Total potongan off',
            'off_deduction_rate' => 'Potongan per hari off',
            'custom_off_deduction' => 'Potongan off khusus',
            'diligence_received' => 'Kerajinan yang diterima',
            'diligence_forfeited' => 'Uang kerajinan hangus',
            'other_deductions' => 'Total potongan lain',
            'total_debt' => 'Total kasbon',
            'paid_before' => 'Kasbon yang sudah dibayar',
            'debt_before' => 'Sisa kasbon sebelum gajian',
            'debt_after' => 'Sisa kasbon setelah gajian',
            'debt_deduction' => 'Potongan kasbon',
            'routine_installment' => 'Cicilan rutin',
            'free_off_days' => 'Jatah hari off',
            'default_off_deduction' => 'Potongan off bawaan',
            'forfeit_diligence' => 'Aturan kerajinan hangus',
            'is_included' => 'Status di daftar payroll',
            'is_enrolled' => 'Status karyawan payroll',
            'store_name' => 'Nama toko',
            'paper_size' => 'Ukuran cetakan',
            'period' => 'Periode gaji',
            'current_period' => 'Bulan aktif',
            'reason' => 'Alasan pembatalan',
            'next_period' => 'Periode gaji berikutnya',
            'source_period' => 'Periode sumber',
            'amount' => 'Jumlah',
            'description' => 'Keterangan',
            'debt_date' => 'Tanggal kasbon',
            'payment_date' => 'Tanggal cicilan',
            'label' => 'Nama potongan',
            'source' => 'Sumber',
            'status' => 'Status',
            'revision' => 'Revisi',
            'kind' => 'Jenis backup',
            'published_at' => 'Tanggal diterbitkan',
            'finished_at' => 'Tanggal gajian diselesaikan',
            'mapped_employees' => 'Jumlah karyawan yang berhasil dipetakan',
            'total_source_employees' => 'Jumlah karyawan dari sumber',
        ];
        $label = $labels[$field] ?? Str::headline(str_replace('_', ' ', $field));

        foreach (['other_deductions' => 'Potongan lain', 'recurring_deductions' => 'Potongan rutin'] as $group => $groupLabel) {
            $groupIndex = array_search($group, $segments, true);
            if ($groupIndex !== false && isset($segments[$groupIndex + 1]) && ctype_digit($segments[$groupIndex + 1])) {
                return $groupLabel.' '.((int) $segments[$groupIndex + 1] + 1).' — '.$label;
            }
        }

        return $label;
    }

    private function formatAuditValue(string $path, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $segments = explode('.', $path);
        $field = end($segments);
        if (in_array($field, ['is_included', 'is_enrolled'], true)) {
            return $value ? 'Aktif / ditampilkan' : 'Tidak aktif / dikeluarkan';
        }
        if ($field === 'forfeit_diligence') {
            return $value ? 'Ya, hangus jika melewati jatah off' : 'Tidak hangus';
        }
        if (in_array($field, [
            'base_salary', 'diligence_pay', 'overtime_pay', 'incentive_pay',
            'off_deduction_rate', 'custom_off_deduction', 'debt_deduction',
            'routine_installment', 'default_off_deduction', 'amount', 'gross',
            'payable', 'net', 'off_rate', 'off_deduction', 'diligence_received',
            'other_deductions', 'total_debt', 'paid_before', 'debt_before', 'debt_after',
        ], true) && is_numeric($value)) {
            return 'Rp '.number_format((int) $value, 0, ',', '.');
        }
        if (str_ends_with($field, '_at')) {
            try {
                return Carbon::parse((string) $value)->format('d/m/Y H:i:s');
            } catch (\Throwable) {
                // Biarkan nilai asli tampil jika format tanggal dari data lama tidak dikenal.
            }
        }
        if ($field === 'paper_size') {
            return strtoupper((string) $value);
        }
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        return (string) $value;
    }
}
