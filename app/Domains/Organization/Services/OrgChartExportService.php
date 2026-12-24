<?php

declare(strict_types=1);

namespace App\Domains\Organization\Services;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\EmployeeCore\Services\EmployeePhotoStorageService;
use App\Domains\Identity\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrgChartExportService
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly ?EmployeePhotoStorageService $photoStorage = null,
        private readonly ?OrgChartPhotoEncoder $photoEncoder = null,
    ) {}

    /**
     * Build filtered Org Chart dataset and configuration shared by UI, Excel, and PDF.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     nodes: array<int, array<string, mixed>>,
     *     companies: \Illuminate\Support\Collection<int, object>,
     *     departments: \Illuminate\Support\Collection<int, object>,
     *     chartConfig: array<string, mixed>,
     *     settings: array<string, mixed>
     * }
     */
    public function buildDataset(User $user, array $filters = []): array
    {
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);
        $settings = $this->settingsService->allSettings();
        $photoStorage = $this->photoStorage ?? app(EmployeePhotoStorageService::class);

        $companies = DB::table('companies')
            ->whereNull('deleted_at')
            ->select(['id', 'code', 'name', 'company_type'])
            ->orderByRaw("CASE WHEN company_type = 'parent' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        $departments = DB::table('departments')
            ->join('legal_entities', 'legal_entities.id', '=', 'departments.legal_entity_id')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->when($allowedEntityIds !== null, static function ($q) use ($allowedEntityIds): void {
                $q->where(static function ($sub) use ($allowedEntityIds): void {
                    $sub->whereIn('departments.legal_entity_id', $allowedEntityIds)
                        ->orWhere('companies.company_type', '=', 'parent');
                });
            })
            ->whereNull('departments.deleted_at')
            ->select([
                'departments.id',
                'departments.code',
                'departments.name',
                'companies.name as company_name',
                'companies.company_type',
            ])
            ->orderByRaw("CASE WHEN companies.company_type = 'parent' THEN 0 ELSE 1 END")
            ->orderBy('departments.name')
            ->get();

        $rows = DB::table('employments')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('companies', 'companies.id', '=', 'legal_entities.company_id')
            ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
            ->leftJoin('users', 'users.person_id', '=', 'persons.id')
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
            ->leftJoin('branches', 'branches.id', '=', 'ea.branch_id')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->whereNull('employments.deleted_at')
            ->whereIn('employment_statuses.code', ['active', 'probation', 'on_leave'])
            ->select([
                'employments.id',
                'employments.uuid',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'persons.preferred_name',
                'persons.profile_photo_path',
                'users.email as work_email',
                'companies.id as company_id',
                'companies.name as company_name',
                'legal_entities.code as legal_entity_code',
                'ea.id as assignment_id',
                'ea.department_id',
                'departments.name as department_name',
                'departments.code as department_code',
                'job_positions.title as job_title',
                'branches.name as branch_name',
            ])
            ->orderBy('employments.employee_number')
            ->get();

        $assignmentToEmp = [];
        foreach ($rows as $r) {
            if ($r->assignment_id !== null) {
                $assignmentToEmp[(int) $r->assignment_id] = (int) $r->id;
            }
        }

        $managerLinks = $assignmentToEmp !== []
            ? DB::table('assignment_managers')
                ->whereIn('employee_assignment_id', array_keys($assignmentToEmp))
                ->whereNull('effective_to')
                ->orderByRaw("CASE WHEN reporting_type = 'primary' THEN 0 WHEN reporting_type = 'functional' THEN 1 ELSE 2 END")
                ->get()
            : collect();

        $primaryManagerByEmp = [];
        $secondaryManagersByEmp = [];

        foreach ($managerLinks as $link) {
            $empId = $assignmentToEmp[(int) $link->employee_assignment_id] ?? null;
            $mgrId = (int) $link->manager_employment_id;
            if ($empId === null || $empId === $mgrId) {
                continue;
            }

            if ($link->reporting_type === 'primary' && ! isset($primaryManagerByEmp[$empId])) {
                $primaryManagerByEmp[$empId] = $mgrId;
            } else {
                $secondaryManagersByEmp[$empId][] = [
                    'manager_id' => $mgrId,
                    'reporting_type' => (string) $link->reporting_type,
                ];
            }
        }

        $nodes = $rows->map(static function ($r) use ($primaryManagerByEmp, $secondaryManagersByEmp, $photoStorage): array {
            $photoPath = (string) ($r->profile_photo_path ?? '');
            $resolvedPhoto = $photoStorage->resolveFile($photoPath);
            $hasPhoto = $resolvedPhoto !== null;
            $fullName = trim($r->first_name . ' ' . ($r->last_name ?? ''));

            return [
                'id' => (int) $r->id,
                'uuid' => (string) $r->uuid,
                'employee_number' => (string) $r->employee_number,
                'full_name' => $fullName,
                'work_email' => (string) ($r->work_email ?? ''),
                'preferred_name' => $r->preferred_name ? (string) $r->preferred_name : null,
                'has_photo' => $hasPhoto,
                'photo_url' => $hasPhoto ? "/employees/{$r->uuid}/photo?v={$resolvedPhoto['version']}" : null,
                'photo_path' => $hasPhoto ? $photoPath : null,
                'company_id' => (int) $r->company_id,
                'company_name' => (string) $r->company_name,
                'legal_entity_code' => (string) $r->legal_entity_code,
                'department_id' => $r->department_id !== null ? (int) $r->department_id : null,
                'department_name' => (string) ($r->department_name ?? 'Unassigned Department'),
                'department_code' => (string) ($r->department_code ?? 'GEN'),
                'job_title' => (string) ($r->job_title ?? 'Staff Member'),
                'branch_name' => (string) ($r->branch_name ?? ''),
                'primary_manager_id' => $primaryManagerByEmp[(int) $r->id] ?? null,
                'secondary_managers' => $secondaryManagersByEmp[(int) $r->id] ?? [],
            ];
        })->values()->all();

        $companyFilter = trim((string) ($filters['company_id'] ?? ''));
        $deptFilter = trim((string) ($filters['department_id'] ?? ''));
        $managerFilter = trim((string) ($filters['manager_id'] ?? ''));
        $searchFilter = strtolower(trim((string) ($filters['search'] ?? '')));

        if ($companyFilter !== '' || $deptFilter !== '' || $managerFilter !== '' || $searchFilter !== '') {
            $mgrIdInt = $managerFilter !== '' ? (int) $managerFilter : null;
            $nodes = array_values(array_filter($nodes, static function (array $n) use ($companyFilter, $deptFilter, $mgrIdInt, $searchFilter): bool {
                if ($companyFilter !== '' && (string) $n['company_id'] !== $companyFilter) {
                    return false;
                }
                if ($deptFilter !== '' && (string) ($n['department_id'] ?? '') !== $deptFilter) {
                    return false;
                }
                if ($mgrIdInt !== null && $n['id'] !== $mgrIdInt && $n['primary_manager_id'] !== $mgrIdInt) {
                    return false;
                }
                if ($searchFilter !== '') {
                    $hay = strtolower("{$n['full_name']} {$n['job_title']} {$n['department_name']} {$n['employee_number']}");
                    if (! str_contains($hay, $searchFilter)) {
                        return false;
                    }
                }

                return true;
            }));
        }

        $rawDeptOrder = json_decode((string) ($settings['org_chart_department_order'] ?? '[]'), true);
        $deptOrderIds = is_array($rawDeptOrder) ? array_values(array_map('intval', $rawDeptOrder)) : [];
        $deptRankMap = array_flip($deptOrderIds);

        $departments = $departments->sortBy(static function ($d) use ($deptRankMap): array {
            $rank = $deptRankMap[(int) $d->id] ?? 9999;

            return [$rank, (string) $d->name];
        })->values();

        usort($nodes, static function (array $a, array $b) use ($deptRankMap): int {
            $ra = $a['department_id'] !== null ? ($deptRankMap[(int) $a['department_id']] ?? 9999) : 9999;
            $rb = $b['department_id'] !== null ? ($deptRankMap[(int) $b['department_id']] ?? 9999) : 9999;
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }

            return strcmp((string) $a['employee_number'], (string) $b['employee_number']);
        });

        $chartConfig = [
            'template' => (string) ($settings['org_chart_template'] ?? 'executive_pill'),
            'layout' => (string) ($settings['org_chart_layout'] ?? 'tree'),
            'headline' => (string) ($settings['org_chart_headline'] ?? 'Company Structure'),
            'subtitle' => (string) ($settings['org_chart_subtitle'] ?? ($settings['site_title'] ?? 'Noor Staffing Group')),
            'canvas_bg_color' => (string) ($settings['org_chart_canvas_bg_color'] ?? '#fdf2f4'),
            'secondary_color' => (string) ($settings['org_chart_secondary_color'] ?? '#4c0519'),
            'show_photo' => ($settings['org_chart_show_photo'] ?? '1') === '1',
            'show_title' => ($settings['org_chart_show_title'] ?? '1') === '1',
            'show_department' => ($settings['org_chart_show_department'] ?? '1') === '1',
            'show_emp_id' => ($settings['org_chart_show_emp_id'] ?? '1') === '1',
            'show_report_count' => ($settings['org_chart_show_report_count'] ?? '1') === '1',
            'show_dotted_line' => ($settings['org_chart_show_dotted_line'] ?? '1') === '1',
            'default_depth' => max(1, min(6, (int) ($settings['org_chart_default_depth'] ?? 2))),
            'card_accent_color' => (string) ($settings['org_chart_card_accent_color'] ?? ($settings['primary_color'] ?? '#1e4d3b')),
            'default_department_id' => (string) ($settings['org_chart_default_department_id'] ?? ''),
            'department_order' => $deptOrderIds,
        ];

        return [
            'nodes' => $nodes,
            'companies' => $companies,
            'departments' => $departments,
            'chartConfig' => $chartConfig,
            'settings' => $settings,
        ];
    }

    /**
     * Export filtered Org Chart to an Excel (.xlsx) workbook.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportExcel(User $user, array $filters = []): BinaryFileResponse
    {
        $dataset = $this->buildDataset($user, $filters);
        $nodes = $dataset['nodes'];

        $byId = [];
        $reportCounts = [];
        foreach ($nodes as $n) {
            $byId[$n['id']] = $n;
            if ($n['primary_manager_id'] !== null) {
                $reportCounts[$n['primary_manager_id']] = ($reportCounts[$n['primary_manager_id']] ?? 0) + 1;
            }
        }

        $rows = [];
        foreach ($nodes as $n) {
            $mgr = $n['primary_manager_id'] !== null ? ($byId[$n['primary_manager_id']] ?? null) : null;
            $dotted = [];
            foreach ($n['secondary_managers'] as $sec) {
                $secMgr = $byId[$sec['manager_id']] ?? null;
                if ($secMgr !== null) {
                    $dotted[] = "{$secMgr['full_name']} ({$sec['reporting_type']})";
                }
            }

            $rows[] = [
                $n['employee_number'],
                $n['full_name'],
                $n['work_email'],
                $n['job_title'],
                $n['department_name'],
                $n['company_name'],
                $n['legal_entity_code'],
                $n['branch_name'],
                $mgr ? $mgr['full_name'] : 'Top-Level / Executive',
                $mgr ? $mgr['job_title'] : '',
                $mgr ? $mgr['work_email'] : '',
                implode('; ', $dotted),
                $reportCounts[$n['id']] ?? 0,
            ];
        }

        $docCode = $this->settingsService->formatDocumentNumber('ORGCHART', count($rows));
        $filename = "{$docCode}.xlsx";

        $export = new class($rows, (string) ($dataset['chartConfig']['headline'] ?? 'Organization Chart')) implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles {
            /**
             * @param  array<int, array<int, mixed>>  $rows
             */
            public function __construct(
                private readonly array $rows,
                private readonly string $sheetTitle,
            ) {}

            /**
             * @return array<int, array<int, mixed>>
             */
            public function array(): array
            {
                return $this->rows;
            }

            /**
             * @return array<int, string>
             */
            public function headings(): array
            {
                return [
                    'Employee ID',
                    'Full Name',
                    'Work Email',
                    'Job Title',
                    'Department',
                    'Company / Subsidiary',
                    'Entity Code',
                    'Branch',
                    'Primary Manager',
                    'Manager Title',
                    'Manager Email',
                    'Dotted-Line / Co-Managers',
                    'Direct Reports Count',
                ];
            }

            public function title(): string
            {
                return substr(preg_replace('/[^A-Za-z0-9 _-]/', '', $this->sheetTitle) ?: 'Org Chart', 0, 31);
            }

            /**
             * @return array<int|string, array<string, mixed>>
             */
            public function styles(Worksheet $sheet): array
            {
                return [
                    1 => [
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '1E293B']],
                    ],
                ];
            }
        };

        return Excel::download($export, $filename);
    }

    /**
     * Export visual Org Chart to a print-ready Landscape PDF with portraits, titles, departments, and recursive reporting levels.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportPdf(User $user, array $filters = []): HttpResponse
    {
        $dataset = $this->buildDataset($user, $filters);
        $nodes = $dataset['nodes'];
        $cfg = $dataset['chartConfig'];
        $settings = $dataset['settings'];
        $encoder = $this->photoEncoder ?? app(OrgChartPhotoEncoder::class);

        $visibleIds = array_flip(array_column($nodes, 'id'));
        $childrenByManager = [];
        $nodeMap = [];

        foreach ($nodes as &$n) {
            $n['photo_data_uri'] = ! empty($cfg['show_photo'])
                ? $encoder->toPdfDataUri($n['photo_path'], 128)
                : null;
            $n['initials'] = $this->makeInitials($n['full_name']);
            $nodeMap[$n['id']] = $n;

            $mgrId = $n['primary_manager_id'];
            if ($mgrId !== null && isset($visibleIds[$mgrId])) {
                $childrenByManager[$mgrId][] = $n;
            }
        }
        unset($n);

        if (! empty($filters['template']) && in_array($filters['template'], ['executive_pill', 'corporate_banner', 'horizontal_pill', 'department'], true)) {
            $cfg['template'] = (string) $filters['template'];
        }

        $roots = [];
        $managerFilter = trim((string) ($filters['manager_id'] ?? ''));
        if ($managerFilter !== '' && isset($nodeMap[(int) $managerFilter])) {
            $roots[] = $nodeMap[(int) $managerFilter];
        } else {
            foreach ($nodes as $n) {
                $isTop = $n['primary_manager_id'] === null || ! isset($visibleIds[$n['primary_manager_id']]);
                $hasReports = ! empty($childrenByManager[$n['id']]);
                if ($isTop && $hasReports) {
                    $roots[] = $n;
                }
            }
        }

        $descendantCounts = [];
        foreach ($roots as $root) {
            $descendantCounts[(int) $root['id']] = $this->countDescendants((int) $root['id'], $childrenByManager, [(int) $root['id']]);
        }

        $deptGroupsMap = [];
        foreach ($nodes as $n) {
            $dName = (string) ($n['department_name'] ?: 'Unassigned Department');
            if (! isset($deptGroupsMap[$dName])) {
                $deptGroupsMap[$dName] = ['name' => $dName, 'members' => []];
            }
            $deptGroupsMap[$dName]['members'][] = $n;
        }
        $departmentGroups = array_values($deptGroupsMap);

        $docCode = $this->settingsService->formatDocumentNumber('ORGCHART', count($nodes));

        $pdf = Pdf::loadView('exports.org-chart-pdf', [
            'roots' => $roots,
            'childrenByManager' => $childrenByManager,
            'descendantCounts' => $descendantCounts,
            'departmentGroups' => $departmentGroups,
            'nodeMap' => $nodeMap,
            'totalPeople' => count($nodes),
            'chartConfig' => $cfg,
            'settings' => $settings,
            'docCode' => $docCode,
            'generatedAt' => now('UTC')->format('Y-m-d H:i') . ' UTC',
        ])
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setPaper('a4', 'landscape');

        return $pdf->download("{$docCode}.pdf");
    }

    /**
     * @param  array<int, array<int, array<string, mixed>>>  $childrenByManager
     * @param  array<int, int>  $visited
     */
    private function countDescendants(int $managerId, array $childrenByManager, array $visited): int
    {
        $total = 0;
        foreach ($childrenByManager[$managerId] ?? [] as $child) {
            $cid = (int) $child['id'];
            if (in_array($cid, $visited, true)) {
                continue;
            }
            $nextVisited = $visited;
            $nextVisited[] = $cid;
            $total += 1 + $this->countDescendants($cid, $childrenByManager, $nextVisited);
        }

        return $total;
    }

    private function makeInitials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [$name];

        return strtoupper(substr($parts[0] ?? '', 0, 1) . substr($parts[1] ?? '', 0, 1));
    }
}
