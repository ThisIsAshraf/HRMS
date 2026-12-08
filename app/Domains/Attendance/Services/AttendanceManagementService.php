<?php

declare(strict_types=1);

namespace App\Domains\Attendance\Services;

use App\Domains\Attendance\Models\AttendanceRecord;
use App\Domains\Attendance\Models\Shift;
use App\Domains\EmployeeCore\Models\Employment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AttendanceManagementService
{
    public function clockIn(Employment $employment, string $utcTimestamp, string $sourceCode = 'web_portal'): AttendanceRecord
    {
        $utc = CarbonImmutable::parse($utcTimestamp, 'UTC');
        $local = $utc->setTimezone($employment->work_timezone);
        $workDate = $local->toDateString();

        $sourceId = (int) DB::table('attendance_sources')->where('code', $sourceCode)->value('id');
        $shift = $this->resolveActiveShift($employment, $workDate);

        $lateMinutes = 0;
        if ($shift !== null) {
            $shiftStartLocal = CarbonImmutable::parse("{$workDate} {$shift->start_time}", $employment->work_timezone);
            $graceThreshold = $shiftStartLocal->addMinutes($shift->grace_late_minutes);
            if ($local->gt($graceThreshold)) {
                $lateMinutes = (int) $shiftStartLocal->diffInMinutes($local);
            }
        }

        /** @var AttendanceRecord|null $existing */
        $existing = AttendanceRecord::where('employment_id', $employment->id)
            ->whereDate('work_date', $workDate)
            ->first();

        if ($existing !== null) {
            $existing->update([
                'attendance_source_id' => $sourceId,
                'clock_in_at_utc' => $utc,
                'work_timezone' => $employment->work_timezone,
                'late_minutes' => $lateMinutes,
                'status' => 'present',
            ]);

            return $existing->fresh() ?? $existing;
        }

        return AttendanceRecord::create([
            'employment_id' => $employment->id,
            'attendance_source_id' => $sourceId,
            'work_date' => $workDate,
            'clock_in_at_utc' => $utc,
            'work_timezone' => $employment->work_timezone,
            'late_minutes' => $lateMinutes,
            'status' => 'present',
        ]);
    }

    public function clockOut(Employment $employment, string $utcTimestamp): AttendanceRecord
    {
        $utc = CarbonImmutable::parse($utcTimestamp, 'UTC');
        $local = $utc->setTimezone($employment->work_timezone);
        $workDate = $local->toDateString();

        /** @var AttendanceRecord $record */
        $record = AttendanceRecord::where('employment_id', $employment->id)
            ->whereDate('work_date', $workDate)
            ->firstOrFail();

        $workedMinutes = 0;
        $overtimeMinutes = 0;
        $earlyDepartureMinutes = 0;

        if ($record->clock_in_at_utc !== null) {
            $clockInUtc = CarbonImmutable::parse((string) $record->clock_in_at_utc, 'UTC');
            $shift = $this->resolveActiveShift($employment, $workDate);
            $breakMinutes = $shift !== null ? $shift->break_duration_minutes : 60;
            $grossMinutes = (int) $clockInUtc->diffInMinutes($utc);
            $workedMinutes = max(0, $grossMinutes - $breakMinutes);

            if ($shift !== null) {
                $shiftEndLocal = CarbonImmutable::parse("{$workDate} {$shift->end_time}", $employment->work_timezone);
                $earlyThreshold = $shiftEndLocal->subMinutes($shift->grace_early_minutes);

                if ($local->lt($earlyThreshold)) {
                    $earlyDepartureMinutes = (int) $local->diffInMinutes($shiftEndLocal);
                } elseif ($local->gt($shiftEndLocal)) {
                    $overtimeMinutes = (int) $shiftEndLocal->diffInMinutes($local);
                }
            } elseif ($workedMinutes > 480) {
                $overtimeMinutes = $workedMinutes - 480;
            }
        }

        $record->update([
            'clock_out_at_utc' => $utc,
            'worked_minutes' => $workedMinutes,
            'early_departure_minutes' => $earlyDepartureMinutes,
            'overtime_minutes' => $overtimeMinutes,
        ]);

        return $record->fresh() ?? $record;
    }

    private function resolveActiveShift(Employment $employment, string $workDate): ?Shift
    {
        $shiftId = DB::table('shift_assignments')
            ->where('employment_id', $employment->id)
            ->whereDate('effective_from', '<=', $workDate)
            ->where(function ($q) use ($workDate): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $workDate);
            })
            ->value('shift_id');

        if ($shiftId !== null) {
            return Shift::find((int) $shiftId);
        }

        return Shift::where('legal_entity_id', $employment->legal_entity_id)
            ->where('is_active', true)
            ->first();
    }
}
