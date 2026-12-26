<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SandboxRecruitmentCleanupService
{
    /**
     * Collect files and delete offer letters + linked onboarding intakes for a sandbox entry.
     *
     * @param  array<string, mixed>  $entry
     * @param  array<int, array{0:string,1:string}>  $filesToRemove
     */
    public function collectAndPurgeForDemoEntry(array $entry, array &$filesToRemove): int
    {
        if (! Schema::hasTable('audit_logs')) {
            return 0;
        }

        $email = strtolower(trim((string) ($entry['email'] ?? '')));
        $empNumber = trim((string) ($entry['employee_number'] ?? $entry['demo_ref'] ?? ''));
        $fullName = trim((string) ($entry['full_name'] ?? ''));

        $needles = array_values(array_filter(
            [$email, $empNumber, $fullName],
            static fn (string $v): bool => $v !== '' && strtolower($v) !== 'demo employee'
        ));

        if ($needles === []) {
            return 0;
        }

        $offerRows = DB::table('audit_logs')
            ->where('action', 'offer_letter.generated')
            ->select(['uuid', 'new_values'])
            ->get();

        $matchedOfferUuids = [];
        foreach ($offerRows as $row) {
            $uuid = trim((string) ($row->uuid ?? ''));
            if ($uuid === '') {
                continue;
            }
            $haystack = strtolower((string) ($row->new_values ?? ''));
            foreach ($needles as $needle) {
                if (str_contains($haystack, strtolower($needle))) {
                    $matchedOfferUuids[] = $uuid;
                    break;
                }
            }
        }

        $matchedOfferUuids = array_values(array_unique($matchedOfferUuids));
        if ($matchedOfferUuids === []) {
            return 0;
        }

        $rowsDeleted = 0;

        if (Schema::hasTable('offer_onboarding_intakes')) {
            $intakeIds = DB::table('offer_onboarding_intakes')
                ->whereIn('offer_uuid', $matchedOfferUuids)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($intakeIds !== []) {
                if (Schema::hasTable('offer_onboarding_intake_files')) {
                    $files = DB::table('offer_onboarding_intake_files')
                        ->whereIn('intake_id', $intakeIds)
                        ->get(['storage_disk', 'storage_path']);

                    foreach ($files as $f) {
                        $disk = trim((string) ($f->storage_disk ?: 'local'));
                        $path = ltrim(trim((string) ($f->storage_path ?? '')), '/');
                        if ($path !== '' && Storage::disk($disk)->exists($path)) {
                            $filesToRemove[] = [$disk, $path];
                        }
                    }

                    $rowsDeleted += DB::table('offer_onboarding_intake_files')
                        ->whereIn('intake_id', $intakeIds)
                        ->delete();
                }

                $rowsDeleted += DB::table('offer_onboarding_intakes')
                    ->whereIn('id', $intakeIds)
                    ->delete();
            }
        }

        $rowsDeleted += DB::table('audit_logs')
            ->where('action', 'offer_letter.generated')
            ->whereIn('uuid', $matchedOfferUuids)
            ->delete();

        return $rowsDeleted;
    }
}
