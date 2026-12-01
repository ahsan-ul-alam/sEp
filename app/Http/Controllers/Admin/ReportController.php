<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Office;
use App\Reports\ReportCatalog;
use App\Reports\ReportDefinition;
use App\Services\AuditLogService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    private const MAX_PDF_ROWS = 2000;

    public function __construct(private ReportCatalog $catalog) {}

    public function index(Request $request): View
    {
        $reports = collect($this->catalog->all())->filter(fn (ReportDefinition $r) => $request->user()->can($r->permission));
        abort_if($reports->isEmpty(), 403);

        return view('admin.reports.index', ['groups' => $reports->groupBy('group')]);
    }

    public function show(Request $request, string $report): View
    {
        $definition = $this->authorizedReport($request, $report);
        $filters = $this->filters($request, $definition);
        $rows = collect($definition->rows($filters, $request->user()))->values();

        return view('admin.reports.show', [
            'report' => $definition,
            'filters' => $filters,
            'rows' => $rows->take(1000),
            'total' => $rows->count(),
            'options' => $this->filterOptions($request),
        ]);
    }

    public function export(Request $request, string $report, string $format, AuditLogService $audit): Response
    {
        $definition = $this->authorizedReport($request, $report);
        $filters = $this->filters($request, $definition);
        $filename = Str::slug($definition->title).'-'.now()->format('Ymd-His');

        $audit->log('report.exported', null, null, ['report' => $definition->key, 'format' => $format, 'filters' => $filters]);

        if ($format === 'pdf') {
            $rows = collect($definition->rows($filters, $request->user()))->take(self::MAX_PDF_ROWS);

            return Pdf::loadView('admin.reports.pdf', ['report' => $definition, 'filters' => $filters, 'rows' => $rows])
                ->setPaper('a4', count($definition->columns) > 6 ? 'landscape' : 'portrait')
                ->download($filename.'.pdf');
        }

        return response()->streamDownload(function () use ($definition, $filters, $request): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $definition->columns);

            foreach ($definition->rows($filters, $request->user()) as $row) {
                fputcsv($out, array_map(fn ($value) => $this->csvSafe($value), $row));
            }

            fclose($out);
        }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorizedReport(Request $request, string $key): ReportDefinition
    {
        $definition = $this->catalog->find($key);
        abort_if($definition === null, 404);
        abort_unless($request->user()->can($definition->permission), 403);

        return $definition;
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request, ReportDefinition $definition): array
    {
        $rules = [
            'date' => ['nullable', 'date'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'month' => ['nullable', 'date_format:Y-m'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'employee' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'office' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:40'],
            'status_employee' => ['nullable', 'string', 'max:40'],
            'status_leave' => ['nullable', 'string', 'max:40'],
            'status_application' => ['nullable', 'string', 'max:40'],
        ];

        $validated = $request->validate(array_intersect_key($rules, array_flip($definition->filters)));

        return array_filter($validated, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Neutralise spreadsheet formula injection in exported cells.
     */
    private function csvSafe(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function filterOptions(Request $request): array
    {
        $user = $request->user();

        return [
            'departments' => Department::query()->when(! $user->hasAllDepartmentAccess(), fn ($q) => $q->whereIn('id', $user->managedDepartmentIds() ?: [0]))->orderBy('name')->pluck('name', 'id'),
            'offices' => Office::query()->orderBy('name')->pluck('name', 'id'),
            'employees' => Employee::query()->accessibleBy($user)->orderBy('full_name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->full_name.' ('.$e->employee_code.')']),
            'statuses' => $this->catalog->statusOptions(),
        ];
    }
}
