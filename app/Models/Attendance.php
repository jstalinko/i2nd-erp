<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    public const STATUS_ON_TIME = 'ON_TIME';

    public const STATUS_LATE = 'LATE';

    public const STATUS_EARLY_LEAVE = 'EARLY_LEAVE';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'user_id',
        'attendance_date',
        'scheduled_start_time',
        'scheduled_end_time',
        'clock_in_at',
        'clock_in_latitude',
        'clock_in_longitude',
        'clock_in_distance_meters',
        'clock_in_photo_disk',
        'clock_in_photo_path',
        'clock_in_status',
        'late_minutes',
        'clock_in_notes',
        'clock_out_at',
        'clock_out_latitude',
        'clock_out_longitude',
        'clock_out_distance_meters',
        'clock_out_photo_disk',
        'clock_out_photo_path',
        'clock_out_status',
        'early_leave_minutes',
        'work_duration_minutes',
        'clock_out_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attendance_date' => 'date:Y-m-d',
            'clock_in_at' => 'datetime',
            'clock_in_latitude' => 'float',
            'clock_in_longitude' => 'float',
            'clock_in_distance_meters' => 'float',
            'late_minutes' => 'integer',
            'clock_out_at' => 'datetime',
            'clock_out_latitude' => 'float',
            'clock_out_longitude' => 'float',
            'clock_out_distance_meters' => 'float',
            'early_leave_minutes' => 'integer',
            'work_duration_minutes' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where('attendances.company_id', $companyId);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('attendances.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        return $query->whereIn('attendances.branch_id', $user->accessibleBranchIds());
    }
}
