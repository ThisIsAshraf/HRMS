<?php

use App\Domains\Identity\Models\User;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventBackHistory;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');

        $middleware->redirectUsersTo(function (Request $request): string {
            /** @var User|null $user */
            $user = $request->user();
            if (! $user) {
                return '/login';
            }

            $roleCodes = $user->roles()->pluck('code')->all();
            $hasAdminRole = array_intersect($roleCodes, [
                'global_super_admin',
                'global_hr_admin',
                'regional_hr_manager',
                'country_hr_manager',
                'branch_hr_manager',
                'payroll_admin',
                'finance_officer',
                'it_admin',
                'auditor',
            ]) !== [];

            if ($hasAdminRole) {
                return '/dashboard';
            }

            if (array_intersect($roleCodes, ['department_manager', 'reporting_manager']) !== []) {
                return '/approvals';
            }

            return '/ess';
        });

        $middleware->web(append: [
            HandleInertiaRequests::class,
            PreventBackHistory::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
