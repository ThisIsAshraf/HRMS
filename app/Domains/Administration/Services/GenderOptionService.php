<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GenderOptionService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function defaultOptions(): array
    {
        return [
            [
                'id' => 1,
                'option_number' => $this->settingsService->formatDocumentNumber('GEN', 1),
                'code' => 'male',
                'name' => 'Male',
                'sort_order' => 1,
                'is_active' => true,
                'usage_count' => 0,
            ],
            [
                'id' => 2,
                'option_number' => $this->settingsService->formatDocumentNumber('GEN', 2),
                'code' => 'female',
                'name' => 'Female',
                'sort_order' => 2,
                'is_active' => true,
                'usage_count' => 0,
            ],
            [
                'id' => 3,
                'option_number' => $this->settingsService->formatDocumentNumber('GEN', 3),
                'code' => 'non_binary',
                'name' => 'Non-Binary',
                'sort_order' => 3,
                'is_active' => true,
                'usage_count' => 0,
            ],
            [
                'id' => 4,
                'option_number' => $this->settingsService->formatDocumentNumber('GEN', 4),
                'code' => 'prefer_not_to_say',
                'name' => 'Prefer Not to Say',
                'sort_order' => 4,
                'is_active' => true,
                'usage_count' => 0,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeOptions(): array
    {
        if (! Schema::hasTable('gender_options')) {
            return $this->defaultOptions();
        }

        return DB::table('gender_options')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'option_number', 'code', 'name', 'sort_order', 'is_active'])
            ->map(static fn ($row): array => [
                'id' => (int) $row->id,
                'option_number' => (string) $row->option_number,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'sort_order' => (int) $row->sort_order,
                'is_active' => (bool) $row->is_active,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allOptionsWithUsage(): array
    {
        if (! Schema::hasTable('gender_options')) {
            return $this->defaultOptions();
        }

        $usageMap = [];
        if (Schema::hasTable('persons')) {
            $usageMap = DB::table('persons')
                ->whereNotNull('gender_code')
                ->where('gender_code', '!=', '')
                ->whereNull('deleted_at')
                ->select(['gender_code', DB::raw('COUNT(*) as total')])
                ->groupBy('gender_code')
                ->pluck('total', 'gender_code')
                ->all();
        }

        return DB::table('gender_options')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static fn ($row): array => [
                'id' => (int) $row->id,
                'option_number' => (string) $row->option_number,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'sort_order' => (int) $row->sort_order,
                'is_active' => (bool) $row->is_active,
                'usage_count' => (int) ($usageMap[(string) $row->code] ?? 0),
            ])
            ->values()
            ->all();
    }

    public function nextOptionNumber(): string
    {
        if (! Schema::hasTable('gender_options')) {
            return $this->settingsService->formatDocumentNumber('GEN', 1);
        }

        $seq = ((int) DB::table('gender_options')->max('id')) + 1;
        do {
            $candidate = $this->settingsService->formatDocumentNumber('GEN', $seq);
            $exists = DB::table('gender_options')->where('option_number', $candidate)->exists();
            $seq++;
        } while ($exists);

        return $candidate;
    }
}
