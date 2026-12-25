<?php

use App\Domains\Identity\Models\User;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventBackHistory;
use App\Http\Middleware\SecurityHeaders;
use App\Providers\PortableHashingServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        PortableHashingServiceProvider::class,
    ])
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
            SecurityHeaders::class,
            \App\Http\Middleware\MaintenanceWindowMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Illuminate\Auth\AuthenticationException) {
                return null;
            }

            if ($e instanceof \Illuminate\Session\TokenMismatchException) {
                if ($request->header('X-Inertia')) {
                    return redirect()->back(303)->with('error', 'Your session expired. Please refresh and try again.');
                }

                return null;
            }

            $status = $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                ? $e->getStatusCode()
                : ($e instanceof \Illuminate\Auth\Access\AuthorizationException ? 403 : 500);

            $cfg = [];
            try {
                if (class_exists(\App\Domains\Administration\Services\SystemSettingsService::class)) {
                    $cfg = app(\App\Domains\Administration\Services\SystemSettingsService::class)->allSettings();
                }
            } catch (\Throwable) {
                $cfg = [];
            }

            $resolveHomeTarget = static function (?User $user): string {
                if (! $user) {
                    return '/login';
                }
                $roles = $user->roles()->pluck('code')->all();

                return array_intersect($roles, [
                    'global_super_admin',
                    'global_hr_admin',
                    'regional_hr_manager',
                    'country_hr_manager',
                    'branch_hr_manager',
                    'payroll_admin',
                    'finance_officer',
                    'it_admin',
                    'auditor',
                ]) !== []
                    ? '/dashboard'
                    : (array_intersect($roles, ['department_manager', 'reporting_manager']) !== [] ? '/approvals' : '/ess');
            };

            $rawMsg = trim($e->getMessage());
            $looksInternal = $rawMsg === ''
                || str_contains($rawMsg, 'No query results for model')
                || str_contains($rawMsg, 'App\\')
                || preg_match('/\b[a-z0-9_-]+\.[a-z0-9_-]+(?:\.[a-z0-9_-]+)?\b/i', $rawMsg) === 1;

            $friendlyMessage = match ($status) {
                403 => ! $looksInternal ? $rawMsg : 'You do not have permission to perform this action.',
                404 => ! $looksInternal ? $rawMsg : 'The requested record could not be found.',
                default => (string) ($cfg['error_page_message'] ?? 'A temporary system issue occurred. Please contact your administrator.'),
            };

            if ($request->header('X-Inertia')) {
                if (! $request->isMethod('GET')) {
                    return redirect()->back(303)->with('error', $friendlyMessage);
                }

                $previous = url()->previous();
                if ($previous !== '' && $previous !== $request->fullUrl()) {
                    return redirect()->to($previous, 303)->with('error', $friendlyMessage);
                }

                return redirect()->to($resolveHomeTarget($request->user()), 303)->with('error', $friendlyMessage);
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => $friendlyMessage, 'status' => $status], $status);
            }

            if ($status === 403 && (($cfg['error_redirect_on_forbidden'] ?? '1') === '1')) {
                return redirect()->to($resolveHomeTarget($request->user()))->with('error', 'You do not have permission to access that page.');
            }

            $title = $status === 403
                ? 'Access Restricted'
                : (string) ($cfg['error_page_title'] ?? 'Unable to Complete Request');
            $message = $status === 403
                ? 'You do not have permission to access this page.'
                : (string) ($cfg['error_page_message'] ?? 'A temporary system issue occurred. Raw diagnostics are hidden for security.');

            return response()->view('errors.system', [
                'status' => $status,
                'title' => $title,
                'message' => $message,
                'siteTitle' => (string) ($cfg['site_title'] ?? 'Enterprise HRMS'),
                'primaryColor' => (string) ($cfg['primary_color'] ?? '#0284c7'),
                'sidebarColor' => (string) ($cfg['sidebar_color'] ?? '#7d1c2f'),
            ], $status);
        });
    })->create();
