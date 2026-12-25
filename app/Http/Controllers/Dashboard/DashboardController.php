<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dashboard;

use App\Domains\Administration\Services\CommandDashboardService;
use App\Domains\Administration\Services\MilestoneAlertService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly MilestoneAlertService $milestoneAlertService,
        private readonly CommandDashboardService $commandDashboardService,
    ) {}

    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $this->scopeService->hasGlobalScope($user)
            && ! $this->scopeService->isManagerOnly($user)
            && $this->scopeService->allowedLegalEntityIds($user) === []) {
            return redirect()->route('ess.index');
        }

        $roleCodes = $user->roles()->pluck('code')->all();
        $adminRoles = [
            'global_super_admin',
            'global_hr_admin',
            'regional_hr_manager',
            'country_hr_manager',
            'branch_hr_manager',
            'payroll_admin',
            'finance_officer',
            'it_admin',
            'auditor',
        ];
        if (array_intersect($roleCodes, $adminRoles) === []) {
            if (array_intersect($roleCodes, ['department_manager', 'reporting_manager']) !== []) {
                return redirect()->route('approvals.index');
            }

            return redirect()->route('ess.index');
        }

        $bundle = $this->commandDashboardService->buildDashboardBundle($user);
        $milestoneCfg = $this->milestoneAlertService->settings();
        $milestones = $this->milestoneAlertService->collectUpcomingMilestones($user);

        return Inertia::render('Dashboard', [
            'legalEntities' => $bundle['legalEntities'],
            'metrics' => $bundle['metrics'],
            'dashboardConfig' => $bundle['dashboardConfig'],
            'analytics' => $bundle['analytics'],
            'milestoneAlerts' => [
                'popup_enabled' => ($milestoneCfg['milestone_dashboard_popup_enabled'] ?? '1') === '1',
                'dismissed_today' => $this->milestoneAlertService->isPopupDismissedToday($user),
                'lead_days' => $milestones['lead_days'],
                'counts' => $milestones['counts'],
                'items' => $milestones['items'],
                'widget_config' => $this->milestoneAlertService->widgetConfig($milestoneCfg),
            ],
        ]);
    }

    public function showLegalEntity(Request $request, string $uuid): Response
    {
        /** @var User $user */
        $user = $request->user();

        $entity = DB::table('legal_entities')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
            ->where('legal_entities.uuid', $uuid)
            ->select([
                'legal_entities.*',
                'countries.name as country_name',
                'currencies.code as currency_code',
            ])
            ->first();

        abort_if(! $entity, 404);

        $this->scopeService->authorizeLegalEntity($user, (int) $entity->id, 'view_legal_entity');

        return Inertia::render('Organization/LegalEntityShow', [
            'entity' => $entity,
        ]);
    }
}
