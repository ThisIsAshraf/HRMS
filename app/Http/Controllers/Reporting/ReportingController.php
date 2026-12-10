<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reporting;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Domains\Reporting\Services\ReportingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly ReportingService $reportingService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        $dataset = (string) $request->query('dataset', 'employees');
        if (! in_array($dataset, ['employees', 'payroll_summary', 'leave_balances', 'documents_expiry'], true)) {
            $dataset = 'employees';
        }

        return Inertia::render('Reporting/Index', [
            'activeDataset' => $dataset,
            'rows' => $this->reportingService->runDataset($user, $dataset),
            'savedReports' => DB::table('saved_reports')->orderByDesc('id')->get(),
        ]);
    }

    public function export(Request $request, string $dataset): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        return $this->reportingService->exportCsv($user, $dataset);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'reports.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'base_dataset' => ['required', 'in:employees,payroll_summary,leave_balances,documents_expiry'],
        ]);

        $this->reportingService->saveReportTemplate($user, $validated['name'], $validated['base_dataset'], ['*']);

        return redirect()->back()->with('success', 'Custom report definition saved.');
    }
}
