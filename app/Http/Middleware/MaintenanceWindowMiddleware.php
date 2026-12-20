<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Administration\Services\SystemSettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceWindowMiddleware
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $cfg = $this->settingsService->allSettings();
        } catch (\Throwable) {
            return $next($request);
        }

        $enabled = in_array(strtolower(trim((string) ($cfg['maintenance_mode_enabled'] ?? '0'))), ['1', 'true', 'yes', 'on'], true);
        if (! $enabled) {
            return $next($request);
        }

        $path = ltrim($request->path(), '/');
        if ($path === 'up' || str_starts_with($path, 'login') || str_starts_with($path, 'logout')) {
            return $next($request);
        }

        $bypassToken = trim((string) ($cfg['maintenance_bypass_token'] ?? ''));
        if ($bypassToken !== '' && hash_equals($bypassToken, (string) $request->query('maintenance_bypass', $request->header('X-Maintenance-Bypass', '')))) {
            $request->session()->put('maintenance_bypass_ok', true);
        }
        if ($request->hasSession() && $request->session()->get('maintenance_bypass_ok') === true) {
            return $next($request);
        }

        $allowedIps = array_values(array_filter(array_map('trim', explode(',', (string) ($cfg['maintenance_allowed_ips'] ?? '')))));
        if ($allowedIps !== [] && in_array((string) $request->ip(), $allowedIps, true)) {
            return $next($request);
        }

        $user = $request->user();
        if ($user && method_exists($user, 'roles') && $user->roles()->where('code', 'global_super_admin')->exists()) {
            return $next($request);
        }

        $title = trim((string) ($cfg['maintenance_title'] ?? 'Scheduled Maintenance Window'));
        $message = trim((string) ($cfg['maintenance_message'] ?? 'We are performing scheduled system upgrades. Please check back shortly.'));
        $eta = trim((string) ($cfg['maintenance_eta'] ?? ''));
        $retryAfter = max(60, min(86400, (int) ($cfg['maintenance_retry_after'] ?? 300)));

        if ($request->expectsJson() || $request->header('X-Inertia')) {
            return response()->json([
                'message' => $message,
                'maintenance' => true,
                'title' => $title,
                'eta' => $eta,
            ], 503, ['Retry-After' => (string) $retryAfter]);
        }

        return response()->view('errors.maintenance', [
            'title' => $title,
            'message' => $message,
            'eta' => $eta,
            'siteTitle' => (string) ($cfg['site_title'] ?? 'Enterprise HRMS'),
            'primaryColor' => (string) ($cfg['primary_color'] ?? '#0284c7'),
            'sidebarColor' => (string) ($cfg['sidebar_color'] ?? '#7d1c2f'),
        ], 503, ['Retry-After' => (string) $retryAfter]);
    }
}
