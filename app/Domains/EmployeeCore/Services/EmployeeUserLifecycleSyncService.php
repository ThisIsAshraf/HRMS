<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\EmployeeCore\Models\Employment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmployeeUserLifecycleSyncService
{
    /** @var list<string> */
    private const INACTIVE_STATUS_CODES = ['resigned', 'retired', 'terminated'];

    /** @var list<string> */
    private const ACTIVE_STATUS_CODES = ['active', 'on_leave', 'probation'];

    public function syncEmployeeDeleted(Employment $employment): void
    {
        $now = now('UTC');

        // 1. Remove active manager links where this employment was a reporting manager
        if (Schema::hasTable('assignment_managers')) {
            DB::table('assignment_managers')
                ->where('manager_employment_id', $employment->id)
                ->delete();
        }

        // 2. Only disable/soft-delete linked user if person has no other active employments
        $hasOtherEmployment = DB::table('employments')
            ->where('person_id', $employment->person_id)
            ->where('id', '!=', $employment->id)
            ->whereNull('deleted_at')
            ->exists();

        if ($hasOtherEmployment) {
            return;
        }

        $userIds = DB::table('users')
            ->where('person_id', $employment->person_id)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->all();

        if ($userIds === []) {
            return;
        }

        DB::table('users')
            ->whereIn('id', $userIds)
            ->update([
                'is_active' => false,
                'remember_token' => null,
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);

        $this->revokeUserSessions($userIds);
    }

    public function syncEmployeeStatusChanged(Employment $employment, string $statusCode): void
    {
        $code = strtolower(trim($statusCode));
        $now = now('UTC');

        $userIds = DB::table('users')
            ->where('person_id', $employment->person_id)
            ->pluck('id')
            ->all();

        if ($userIds === []) {
            return;
        }

        if (in_array($code, self::INACTIVE_STATUS_CODES, true)) {
            DB::table('users')
                ->whereIn('id', $userIds)
                ->update([
                    'is_active' => false,
                    'remember_token' => null,
                    'updated_at' => $now,
                ]);

            $this->revokeUserSessions($userIds);
            return;
        }

        if (in_array($code, self::ACTIVE_STATUS_CODES, true)) {
            DB::table('users')
                ->whereIn('id', $userIds)
                ->update([
                    'is_active' => true,
                    'deleted_at' => null,
                    'updated_at' => $now,
                ]);
        }
    }

    public function syncUserDisabled(int $userId): void
    {
        DB::table('users')
            ->where('id', $userId)
            ->update([
                'remember_token' => null,
                'updated_at' => now('UTC'),
            ]);

        $this->revokeUserSessions([$userId]);
    }

    public function syncOrphanedDeletedEmployees(): int
    {
        $now = now('UTC');

        $orphanUserIds = DB::table('users')
            ->whereNotNull('users.person_id')
            ->whereNull('users.deleted_at')
            ->whereExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('employments')
                    ->whereColumn('employments.person_id', 'users.person_id')
                    ->whereNotNull('employments.deleted_at');
            })
            ->whereNotExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('employments')
                    ->whereColumn('employments.person_id', 'users.person_id')
                    ->whereNull('employments.deleted_at');
            })
            ->pluck('users.id')
            ->all();

        if ($orphanUserIds === []) {
            return 0;
        }

        DB::table('users')
            ->whereIn('id', $orphanUserIds)
            ->update([
                'is_active' => false,
                'remember_token' => null,
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);

        $this->revokeUserSessions($orphanUserIds);

        return count($orphanUserIds);
    }

    /** @param array<int, int|string> $userIds */
    private function revokeUserSessions(array $userIds): void
    {
        if ($userIds !== [] && Schema::hasTable('sessions')) {
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();
        }
    }
}
