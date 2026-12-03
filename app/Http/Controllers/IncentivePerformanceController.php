<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\IncentivePerformanceExcelExport;
use App\Services\IncentivePerformanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IncentivePerformanceController extends Controller
{
    public function __construct(
        private IncentivePerformanceService $performance,
        private IncentivePerformanceExcelExport $excel,
    ) {}

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $period = $filters['period'] ?? now()->format('Y-m');
        $report = $this->performance->report($period, $filters);

        return view('incentives.performance', [
            ...$report,
            'filters' => $filters,
            'branches' => Branch::orderBy('name')->get(),
        ]);
    }

    public function export(Request $request)
    {
        $filters = $this->filters($request);
        $period = $filters['period'] ?? now()->format('Y-m');
        $report = $this->performance->report($period, $filters);
        $contents = $this->excel->render($report['rows'], $period);

        return response($contents, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="audit-insentif-'.$period.'-'.now()->format('Ymd-His').'.xlsx"',
        ]);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'period' => ['nullable', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'type' => ['nullable', Rule::in(['fl', 'brand'])],
            'target_status' => ['nullable', Rule::in(['reached', 'not_reached', 'no_target'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
    }
}
