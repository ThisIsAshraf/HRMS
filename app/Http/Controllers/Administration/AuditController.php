<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        return Inertia::render('Administration/AuditLogs', [
            'loginLogs' => DB::table('login_logs')->orderByDesc('id')->limit(30)->get(),
            'securityEvents' => DB::table('security_events')->orderByDesc('id')->limit(30)->get(),
            'dataAccessLogs' => DB::table('data_access_logs')->orderByDesc('id')->limit(30)->get(),
            'auditLogs' => DB::table('audit_logs')->orderByDesc('id')->limit(30)->get(),
        ]);
    }
}
