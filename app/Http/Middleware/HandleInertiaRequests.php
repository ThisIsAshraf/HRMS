<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Administration\Services\GenderOptionService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\ServerRuntimeLimitsService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\EmployeeCore\Services\EmployeeFamilyRecordService;
use App\Domains\EmployeeCore\Services\EmployeeReferenceService;
use App\Domains\Identity\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if (class_exists(ServerRuntimeLimitsService::class)) {
            app(ServerRuntimeLimitsService::class)->applyProcessRuntimeOverrides();
        }

        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'siteSettings' => static function (): array {
                if (! class_exists(SystemSettingsService::class)) {
                    return [];
                }
                try {
                    $all = app(SystemSettingsService::class)->allSettings();
                    $genderOptions = class_exists(GenderOptionService::class)
                        ? app(GenderOptionService::class)->activeOptions()
                        : [];
                    $referenceSettings = class_exists(EmployeeReferenceService::class)
                        ? app(EmployeeReferenceService::class)->settings()
                        : null;
                    $familySettings = class_exists(EmployeeFamilyRecordService::class)
                        ? app(EmployeeFamilyRecordService::class)->settings()
                        : null;

                    return [
                        'date_format' => (string) ($all['date_format'] ?? 'Y-m-d'),
                        'time_format' => (string) ($all['time_format'] ?? 'h:i:s A'),
                        'default_timezone' => (string) ($all['default_timezone'] ?? 'UTC'),
                        'org_prefix' => (string) ($all['org_prefix'] ?? 'NSG'),
                        'pagination_per_page' => (int) ($all['per_page'] ?? $all['pagination_per_page'] ?? 15),
                        'site_title' => (string) ($all['site_title'] ?? 'Enterprise HRMS'),
                        'server_upload_max_filesize_mb' => (int) ($all['server_upload_max_filesize_mb'] ?? 1024),
                        'server_backup_chunk_kb' => (int) ($all['server_backup_chunk_kb'] ?? 768),
                        'gender_options' => $genderOptions,
                        'reference_settings' => $referenceSettings,
                        'family_settings' => $familySettings,
                    ];
                } catch (\Throwable) {
                    return [];
                }
            },
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'uuid' => $user->uuid,
                    'name' => $user->name,
                    'email' => $user->email,
                    'timezone' => $user->timezone,
                    'mfa_enabled' => $user->mfa_enabled,
                    'roles' => $user->roles()->pluck('code')->all(),
                    'permissions' => $user->roles()
                        ->with('permissions:id,code')
                        ->get()
                        ->pluck('permissions')
                        ->flatten()
                        ->pluck('code')
                        ->unique()
                        ->values()
                        ->all(),
                    'has_global_scope' => $this->scopeService->hasGlobalScope($user),
                    'allowed_legal_entity_ids' => $this->scopeService->allowedLegalEntityIds($user),
                ] : null,
            ],
            'platformSettings' => static function () use ($user): array {
                if (! class_exists(SystemSettingsService::class)) {
                    return [];
                }
                try {
                    $all = app(SystemSettingsService::class)->allSettings();
                    $publicKeys = [
                        'site_title',
                        'site_subtitle',
                        'org_prefix',
                        'login_headline',
                        'login_subtitle',
                        'login_footer',
                        'footer_text',
                        'logo_url',
                        'offer_logo_url',
                        'show_logo',
                        'logo_max_height',
                        'logo_max_width',
                        'primary_color',
                        'sidebar_color',
                        'sidebar_text_color',
                        'accent_color',
                        'login_bg_url',
                        'login_card_transparent',
                        'login_card_opacity',
                        'date_format',
                        'time_format',
                        'default_timezone',
                    ];

                    $allowed = [];
                    foreach ($publicKeys as $k) {
                        if (array_key_exists($k, $all)) {
                            $allowed[$k] = $all[$k];
                        }
                    }

                    if ($user === null) {
                        return $allowed;
                    }

                    foreach ($all as $k => $v) {
                        if (
                            in_array($k, ['per_page', 'ess_banner_text', 'dashboard_theme_preset', 'dashboard_clock_timezone', 'dashboard_clock_label', 'dashboard_clock_format', 'dashboard_allow_clock_switcher', 'dashboard_show_live_clock', 'dashboard_show_entity_filter', 'module_organization', 'module_employees', 'module_leave_attendance', 'module_payroll', 'module_recruitment', 'module_talent_expenses', 'module_reports', 'module_ess', 'label_organization', 'label_employees', 'label_leave_attendance', 'label_payroll', 'label_recruitment', 'label_talent_expenses', 'label_reports'], true)
                            || str_starts_with((string) $k, 'org_tab_')
                            || str_starts_with((string) $k, 'audit_tab_')
                            || str_starts_with((string) $k, 'wf_tab_')
                            || str_starts_with((string) $k, 'leave_tab_')
                            || str_starts_with((string) $k, 'recruit_tab_')
                            || str_starts_with((string) $k, 'talent_tab_')
                        ) {
                            $allowed[$k] = $v;
                        }
                    }

                    return $allowed;
                } catch (\Throwable) {
                    return [];
                }
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
