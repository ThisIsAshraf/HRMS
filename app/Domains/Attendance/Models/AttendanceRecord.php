<?php

declare(strict_types=1);

namespace App\Domains\Attendance\Models;

use App\Domains\EmployeeCore\Models\Employment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    protected $table = 'attendance_records';

    protected $fillable = [
        'employment_id',
        'attendance_source_id',
        'attendance_device_id',
        'work_date',
        'clock_in_at_utc',
        'clock_out_at_utc',
        'work_timezone',
        'worked_minutes',
        'late_minutes',
        'early_departure_minutes',
        'overtime_minutes',
        'status',
        'clock_in_latitude',
        'clock_in_longitude',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'clock_in_at_utc' => 'datetime',
            'clock_out_at_utc' => 'datetime',
            'worked_minutes' => 'integer',
            'late_minutes' => 'integer',
            'early_departure_minutes' => 'integer',
            'overtime_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class, 'employment_id');
    }
}
