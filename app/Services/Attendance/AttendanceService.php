<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public const MAX_ALLOWED_RADIUS_METERS = 100;

    public const PHOTO_DISK = 'local';

    /**
     * Calculate great-circle distance in meters using the Haversine formula.
     */
    public function calculateDistanceMeters(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2
    ): float {
        $earthRadiusMeters = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return round($earthRadiusMeters * $c, 2);
    }

    public function effectiveRadiusMeters(Branch $branch): int
    {
        $configured = (int) ($branch->attendance_radius_meters ?? self::MAX_ALLOWED_RADIUS_METERS);

        return min(self::MAX_ALLOWED_RADIUS_METERS, max(10, $configured));
    }

    public function todayDateForUser(User $user): string
    {
        $timezone = $this->resolveTimezone($user);

        return CarbonImmutable::now($timezone)->toDateString();
    }

    public function resolveTimezone(User $user): string
    {
        $user->loadMissing('company');

        return $user->company?->timezone ?: 'Asia/Jakarta';
    }

    public function clockIn(
        User $user,
        Branch $branch,
        float $latitude,
        float $longitude,
        UploadedFile $photo,
        ?string $notes = null
    ): Attendance {
        $this->assertBranchEligibleForAttendance($user, $branch);

        $distanceMeters = $this->assertWithinRadius($branch, $latitude, $longitude);
        $timezone = $this->resolveTimezone($user);
        $now = CarbonImmutable::now($timezone);
        $attendanceDate = $now->toDateString();

        $scheduledStart = $branch->work_start_time ?: '09:00';
        $scheduledEnd = $branch->work_end_time ?: '17:00';

        $scheduledStartAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$attendanceDate} {$scheduledStart}", $timezone);
        $lateMinutes = $now->greaterThan($scheduledStartAt)
            ? (int) $scheduledStartAt->diffInMinutes($now)
            : 0;
        $clockInStatus = $lateMinutes > 0
            ? Attendance::STATUS_LATE
            : Attendance::STATUS_ON_TIME;

        $appTimezone = (string) config('app.timezone', 'UTC');
        $storedNow = $now->setTimezone($appTimezone);

        return DB::transaction(function () use (
            $user,
            $branch,
            $attendanceDate,
            $scheduledStart,
            $scheduledEnd,
            $now,
            $storedNow,
            $latitude,
            $longitude,
            $distanceMeters,
            $photo,
            $clockInStatus,
            $lateMinutes,
            $notes
        ): Attendance {
            $existing = Attendance::query()
                ->where('user_id', $user->id)
                ->whereDate('attendance_date', $attendanceDate)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'attendance' => 'Anda sudah melakukan absen masuk hari ini.',
                ]);
            }

            $photoPath = $this->storeSelfie($photo, (int) $user->company_id, (int) $branch->id, (int) $user->id, 'in', $now);

            return Attendance::query()->create([
                'company_id' => $user->company_id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'attendance_date' => $attendanceDate,
                'scheduled_start_time' => $scheduledStart,
                'scheduled_end_time' => $scheduledEnd,
                'clock_in_at' => $storedNow,
                'clock_in_latitude' => $latitude,
                'clock_in_longitude' => $longitude,
                'clock_in_distance_meters' => $distanceMeters,
                'clock_in_photo_disk' => self::PHOTO_DISK,
                'clock_in_photo_path' => $photoPath,
                'clock_in_status' => $clockInStatus,
                'late_minutes' => $lateMinutes,
                'clock_in_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);
        });
    }

    public function clockOut(
        User $user,
        ?Branch $requestedBranch,
        float $latitude,
        float $longitude,
        UploadedFile $photo,
        ?string $notes = null
    ): Attendance {
        $timezone = $this->resolveTimezone($user);
        $now = CarbonImmutable::now($timezone);
        $attendanceDate = $now->toDateString();

        return DB::transaction(function () use (
            $user,
            $requestedBranch,
            $attendanceDate,
            $timezone,
            $now,
            $latitude,
            $longitude,
            $photo,
            $notes
        ): Attendance {
            $attendance = Attendance::query()
                ->with('branch')
                ->where('user_id', $user->id)
                ->whereDate('attendance_date', $attendanceDate)
                ->lockForUpdate()
                ->first();

            if ($attendance === null || $attendance->clock_in_at === null) {
                throw ValidationException::withMessages([
                    'attendance' => 'Anda belum melakukan absen masuk hari ini.',
                ]);
            }

            if ($attendance->clock_out_at !== null) {
                throw ValidationException::withMessages([
                    'attendance' => 'Anda sudah melakukan absen keluar hari ini.',
                ]);
            }

            $branch = $attendance->branch;
            if ($branch === null) {
                throw ValidationException::withMessages([
                    'branch_id' => 'Cabang absensi tidak ditemukan.',
                ]);
            }

            if ($requestedBranch !== null && (int) $requestedBranch->id !== (int) $branch->id) {
                throw ValidationException::withMessages([
                    'branch_id' => "Absen keluar harus dilakukan pada cabang yang sama saat absen masuk ({$branch->name}).",
                ]);
            }

            $this->assertBranchEligibleForAttendance($user, $branch);
            $distanceMeters = $this->assertWithinRadius($branch, $latitude, $longitude);

            $scheduledStart = $attendance->scheduled_start_time ?: ($branch->work_start_time ?: '09:00');
            $scheduledEnd = $attendance->scheduled_end_time ?: ($branch->work_end_time ?: '17:00');

            $scheduledStartAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$attendanceDate} {$scheduledStart}", $timezone);
            $scheduledEndAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$attendanceDate} {$scheduledEnd}", $timezone);
            if ($scheduledEndAt->lessThanOrEqualTo($scheduledStartAt)) {
                $scheduledEndAt = $scheduledEndAt->addDay();
            }

            $earlyLeaveMinutes = $now->lessThan($scheduledEndAt)
                ? (int) $now->diffInMinutes($scheduledEndAt)
                : 0;
            $clockOutStatus = $earlyLeaveMinutes > 0
                ? Attendance::STATUS_EARLY_LEAVE
                : Attendance::STATUS_ON_TIME;

            $clockInAt = CarbonImmutable::parse($attendance->clock_in_at)->setTimezone($timezone);
            $workDurationMinutes = (int) max(0, $clockInAt->diffInMinutes($now));
            $storedNow = $now->setTimezone((string) config('app.timezone', 'UTC'));

            $photoPath = $this->storeSelfie($photo, (int) $user->company_id, (int) $branch->id, (int) $user->id, 'out', $now);

            $attendance->fill([
                'clock_out_at' => $storedNow,
                'clock_out_latitude' => $latitude,
                'clock_out_longitude' => $longitude,
                'clock_out_distance_meters' => $distanceMeters,
                'clock_out_photo_disk' => self::PHOTO_DISK,
                'clock_out_photo_path' => $photoPath,
                'clock_out_status' => $clockOutStatus,
                'early_leave_minutes' => $earlyLeaveMinutes,
                'work_duration_minutes' => $workDurationMinutes,
                'clock_out_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);
            $attendance->save();

            return $attendance->refresh();
        });
    }

    private function assertBranchEligibleForAttendance(User $user, Branch $branch): void
    {
        if (! $user->is_active || $user->company_id === null) {
            throw ValidationException::withMessages([
                'attendance' => 'Akun Anda tidak aktif untuk melakukan absensi.',
            ]);
        }

        if ((int) $branch->company_id !== (int) $user->company_id || ! $user->canAccessBranch($branch)) {
            throw ValidationException::withMessages([
                'branch_id' => 'Anda tidak memiliki akses untuk melakukan absensi di cabang ini.',
            ]);
        }

        if (! $branch->is_active) {
            throw ValidationException::withMessages([
                'branch_id' => "Cabang {$branch->name} sedang nonaktif dan tidak dapat digunakan untuk absensi.",
            ]);
        }

        if ($branch->latitude === null || $branch->longitude === null) {
            throw ValidationException::withMessages([
                'location' => "Koordinat latitude & longitude cabang {$branch->name} belum diatur. Hubungi admin untuk melengkapi lokasi cabang terlebih dahulu.",
            ]);
        }
    }

    private function assertWithinRadius(Branch $branch, float $latitude, float $longitude): float
    {
        $maxRadius = $this->effectiveRadiusMeters($branch);
        $distanceMeters = $this->calculateDistanceMeters(
            $latitude,
            $longitude,
            (float) $branch->latitude,
            (float) $branch->longitude
        );

        if ($distanceMeters > $maxRadius) {
            $formattedDistance = number_format($distanceMeters, 1, ',', '.');

            throw ValidationException::withMessages([
                'location' => "Jarak Anda dari {$branch->name} adalah {$formattedDistance} meter (maksimal {$maxRadius} meter). Anda tidak dapat melakukan absensi di luar radius cabang.",
            ]);
        }

        return $distanceMeters;
    }

    private function storeSelfie(
        UploadedFile $photo,
        int $companyId,
        int $branchId,
        int $userId,
        string $type,
        CarbonImmutable $now
    ): string {
        $ext = strtolower($photo->guessExtension() ?: $photo->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        $filename = sprintf('%s-%d-%s.%s', $type, $userId, Str::uuid()->toString(), $ext);

        return (string) $photo->storeAs(
            "attendances/{$companyId}/{$branchId}/{$now->format('Y-m')}",
            $filename,
            self::PHOTO_DISK
        );
    }
}
