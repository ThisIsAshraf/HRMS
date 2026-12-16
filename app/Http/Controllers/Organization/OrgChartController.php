<?php

declare(strict_types=1);

namespace App\Http\Controllers\Organization;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Services\OrgChartExportService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrgChartController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly OrgChartExportService $exportService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.view');

        $dataset = $this->exportService->buildDataset($user);

        return Inertia::render('Organization/OrgChart', [
            'nodes' => $dataset['nodes'],
            'companies' => $dataset['companies'],
            'departments' => $dataset['departments'],
            'chartConfig' => $dataset['chartConfig'],
        ]);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.view');

        return $this->exportService->exportExcel($user, $request->only([
            'company_id',
            'department_id',
            'manager_id',
            'search',
        ]));
    }

    public function exportPdf(Request $request): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'org.view');

        return $this->exportService->exportPdf($user, $request->only([
            'company_id',
            'department_id',
            'manager_id',
            'search',
        ]));
    }
}
