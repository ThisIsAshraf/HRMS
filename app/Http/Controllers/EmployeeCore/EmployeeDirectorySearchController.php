<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeCore;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\EmployeeCore\Services\EmployeeDirectorySearchService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeDirectorySearchController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly EmployeeDirectorySearchService $searchService,
    ) {}

    public function suggest(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.view');

        $result = $this->searchService->suggest($user, [
            'search' => (string) $request->query('search', ''),
            'role' => (string) $request->query('role', ''),
            'department_id' => (string) $request->query('department_id', ''),
            'legal_entity_id' => (string) $request->query('legal_entity_id', ''),
            'status' => (string) $request->query('status', ''),
        ], 8);

        return response()->json($result);
    }
}
