<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organization;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class OrgChartController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);
        $settings = $this->settingsService->allSettings();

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
            ->leftJoin('employee_assignments as ea', static function ($join): void {
                $join->on('ea.employment_id', '=', 'employments.id')
                    ->where('ea.is_primary', '=', true)
                    ->whereNull('ea.effective_to');
            })
            ->leftJoin('departments', 'departments.id', '=', 'ea.department_id')
            ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
            ->leftJoin('branches', 'branches.id', '=', 'ea.branch_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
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

        $nodes = $rows->map(static function ($r) use ($primaryManagerByEmp, $secondaryManagersByEmp): array {
            $photoPath = (string) ($r->profile_photo_path ?? '');
            $hasPhoto = $photoPath !== '' && (Storage::disk('local')->exists($photoPath) || Storage::disk('public')->exists($photoPath));
            $fullName = trim($r->first_name . ' ' . ($r->last_name ?? ''));

            return [
                'id' => (int) $r->id,
                'uuid' => (string) $r->uuid,
                'employee_number' => (string) $r->employee_number,
                'full_name' => $fullName,
                'preferred_name' => $r->preferred_name ? (string) $r->preferred_name : null,
                'has_photo' => $hasPhoto,
                'photo_url' => $hasPhoto ? "/employees/{$r->uuid}/photo" : null,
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

        $chartConfig = [
            'layout' => (string) ($settings['org_chart_layout'] ?? 'tree'),
            'show_photo' => ($settings['org_chart_show_photo'] ?? '1') === '1',
            'show_title' => ($settings['org_chart_show_title'] ?? '1') === '1',
            'show_department' => ($settings['org_chart_show_department'] ?? '1') === '1',
            'show_emp_id' => ($settings['org_chart_show_emp_id'] ?? '1') === '1',
            'show_report_count' => ($settings['org_chart_show_report_count'] ?? '1') === '1',
            'show_dotted_line' => ($settings['org_chart_show_dotted_line'] ?? '1') === '1',
            'default_depth' => max(1, min(6, (int) ($settings['org_chart_default_depth'] ?? 2))),
            'card_accent_color' => (string) ($settings['org_chart_card_accent_color'] ?? ($settings['primary_color'] ?? '#0284c7')),
            'default_department_id' => (string) ($settings['org_chart_default_department_id'] ?? ''),
        ];

        return Inertia::render('Organization/OrgChart', [
            'nodes' => $nodes,
            'companies' => $companies,
            'departments' => $departments,
            'chartConfig' => $chartConfig,
        ]);
    }
}
