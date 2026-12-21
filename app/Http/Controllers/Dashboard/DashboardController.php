<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dashboard;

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
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $entitiesQuery = DB::table('legal_entities')
            ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
            ->join('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
            ->select([
                'legal_entities.id',
                'legal_entities.uuid',
                'legal_entities.code',
                'legal_entities.legal_name',
                'legal_entities.timezone',
                'legal_entities.status',
                'countries.name as country_name',
                'countries.iso2 as country_iso2',
                'currencies.code as currency_code',
                'currencies.symbol as currency_symbol',
            ]);

        if ($allowedEntityIds !== null) {
            $entitiesQuery->whereIn('legal_entities.id', $allowedEntityIds);
        }

        $legalEntities = $entitiesQuery->orderBy('legal_entities.id')->get();

        $activeEmployeesCount = DB::table('employments')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
            ->whereNull('deleted_at')
            ->count();

        $branchesCount = DB::table('branches')
            ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
            ->whereNull('deleted_at')
            ->count();

        $milestoneCfg = $this->milestoneAlertService->settings();
        $milestones = $this->milestoneAlertService->collectUpcomingMilestones($user);

        return Inertia::render('Dashboard', [
            'legalEntities' => $legalEntities,
            'metrics' => [
                'legal_entities_count' => $legalEntities->count(),
                'branches_count' => $branchesCount,
                'active_employees_count' => $activeEmployeesCount,
            ],
            'milestoneAlerts' => [
                'popup_enabled' => ($milestoneCfg['milestone_dashboard_popup_enabled'] ?? '1') === '1',
                'dismissed_today' => $this->milestoneAlertService->isPopupDismissedToday($user),
                'lead_days' => $milestones['lead_days'],
                'counts' => $milestones['counts'],
                'items' => $milestones['items'],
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
