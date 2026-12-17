<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ClockInRequest;
use App\Http\Requests\Attendance\ClockOutRequest;
use App\Models\Attendance;
use App\Models\Branch;
use App\Services\Attendance\AttendanceService;
use App\Services\Foundation\ActiveContextService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly ActiveContextService $activeContextService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        Gate::authorize('viewAny', Attendance::class);

        $timezone = $this->attendanceService->resolveTimezone($user);
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();

        $canViewAll = $user->can('viewAll', Attendance::class);
        $canExport = $user->can('export', Attendance::class);
        $canManageBranches = $user->can('create', Branch::class);

        $accessibleBranches = Branch::query()
            ->accessibleBy($user)
            ->active()
            ->orderBy('code')
            ->get();

        $activeBranchId = $request->hasSession()
            ? $request->session()->get(ActiveContextService::SESSION_BRANCH_KEY)
            : null;
        $defaultBranchId = $accessibleBranches->firstWhere('id', (int) $activeBranchId)?->id
            ?? $accessibleBranches->first()?->id;

        $todayAttendance = Attendance::query()
            ->with(['branch:id,code,name,city,latitude,longitude,work_start_time,work_end_time,attendance_radius_meters', 'user:id,name,email'])
            ->where('user_id', $user->id)
            ->whereDate('attendance_date', $today)
            ->first();

        $myDateFrom = (string) $request->query('my_from', $now->startOfMonth()->toDateString());
        $myDateTo = (string) $request->query('my_to', $today);

        $myAttendances = Attendance::query()
            ->with(['branch:id,code,name,city', 'user:id,name,email'])
            ->where('user_id', $user->id)
            ->when($myDateFrom !== '', static fn ($q) => $q->whereDate('attendance_date', '>=', $myDateFrom))
            ->when($myDateTo !== '', static fn ($q) => $q->whereDate('attendance_date', '<=', $myDateTo))
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'my_page')
            ->withQueryString();

        $teamDateFrom = (string) $request->query('date_from', $today);
        $teamDateTo = (string) $request->query('date_to', $today);
        $teamBranchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $teamStatus = (string) $request->query('status', 'all');
        $teamSearch = trim((string) $request->query('search', ''));

        $teamAttendances = null;
        $teamSummary = null;

        if ($canViewAll) {
            $baseTeamQuery = Attendance::query()
                ->accessibleBy($user)
                ->with(['branch:id,code,name,city', 'user:id,name,email,username'])
                ->when($teamDateFrom !== '', static fn ($q) => $q->whereDate('attendance_date', '>=', $teamDateFrom))
                ->when($teamDateTo !== '', static fn ($q) => $q->whereDate('attendance_date', '<=', $teamDateTo))
                ->when($teamBranchId !== null, static fn ($q) => $q->where('branch_id', $teamBranchId))
                ->when($teamSearch !== '', static function ($q) use ($teamSearch): void {
                    $q->whereHas('user', static function ($uq) use ($teamSearch): void {
                        $uq->where('name', 'like', "%{$teamSearch}%")
                            ->orWhere('email', 'like', "%{$teamSearch}%")
                            ->orWhere('username', 'like', "%{$teamSearch}%");
                    });
                });

            $summaryRows = (clone $baseTeamQuery)->get(['id', 'clock_in_status', 'clock_out_at', 'clock_out_status']);
            $teamSummary = [
                'total' => $summaryRows->count(),
                'on_time' => $summaryRows->where('clock_in_status', Attendance::STATUS_ON_TIME)->count(),
                'late' => $summaryRows->where('clock_in_status', Attendance::STATUS_LATE)->count(),
                'not_clocked_out' => $summaryRows->whereNull('clock_out_at')->count(),
            ];

            $filteredTeamQuery = (clone $baseTeamQuery)
                ->when($teamStatus === 'on_time', static fn ($q) => $q->where('clock_in_status', Attendance::STATUS_ON_TIME))
                ->when($teamStatus === 'late', static fn ($q) => $q->where('clock_in_status', Attendance::STATUS_LATE))
                ->when($teamStatus === 'not_clocked_out', static fn ($q) => $q->whereNull('clock_out_at'))
                ->when($teamStatus === 'early_leave', static fn ($q) => $q->where('clock_out_status', Attendance::STATUS_EARLY_LEAVE))
                ->orderByDesc('attendance_date')
                ->orderByDesc('clock_in_at');

            $teamAttendances = $filteredTeamQuery
                ->paginate(20, ['*'], 'team_page')
                ->withQueryString()
                ->through(fn (Attendance $attendance): array => $this->formatAttendance($attendance, $timezone));
        }

        $payload = [
            'serverTime' => [
                'iso' => $now->toIso8601String(),
                'today' => $today,
                'timezone' => $timezone,
            ],
            'maxRadiusMeters' => AttendanceService::MAX_ALLOWED_RADIUS_METERS,
            'defaultBranchId' => $todayAttendance?->branch_id ?? $defaultBranchId,
            'branches' => $accessibleBranches->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'city' => $branch->city,
                'address' => $branch->address,
                'latitude' => $branch->latitude,
                'longitude' => $branch->longitude,
                'google_maps_url' => $branch->resolvedGoogleMapsUrl(),
                'work_start_time' => $branch->work_start_time ?? '09:00',
                'work_end_time' => $branch->work_end_time ?? '17:00',
                'attendance_radius_meters' => $this->attendanceService->effectiveRadiusMeters($branch),
            ])->values()->all(),
            'todayAttendance' => $todayAttendance ? $this->formatAttendance($todayAttendance, $timezone) : null,
            'myAttendances' => $myAttendances->through(fn (Attendance $attendance): array => $this->formatAttendance($attendance, $timezone)),
            'teamAttendances' => $teamAttendances,
            'teamSummary' => $teamSummary,
            'filters' => [
                'tab' => (string) $request->query('tab', 'self'),
                'my_from' => $myDateFrom,
                'my_to' => $myDateTo,
                'date_from' => $teamDateFrom,
                'date_to' => $teamDateTo,
                'branch_id' => $teamBranchId ? (string) $teamBranchId : '',
                'status' => $teamStatus,
                'search' => $teamSearch,
            ],
            'canViewAll' => $canViewAll,
            'canExport' => $canExport,
            'canManageBranches' => $canManageBranches,
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Attendance/Index', $payload);
    }

    public function clockIn(ClockInRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);

        $attendance = $this->attendanceService->clockIn(
            $user,
            $branch,
            (float) $validated['latitude'],
            (float) $validated['longitude'],
            $request->file('photo'),
            $validated['notes'] ?? null
        );

        $timezone = $this->attendanceService->resolveTimezone($user);
        $formatted = $this->formatAttendance($attendance->load(['branch:id,code,name,city', 'user:id,name,email']), $timezone);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $formatted], 201);
        }

        $statusText = $attendance->clock_in_status === Attendance::STATUS_LATE
            ? "Terlambat {$attendance->late_minutes} menit"
            : 'Tepat Waktu';

        return redirect()
            ->route('attendances.index')
            ->with('success', "Absen masuk di {$branch->name} berhasil dicatat ({$statusText}).");
    }

    public function clockOut(ClockOutRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $requestedBranch = isset($validated['branch_id']) && $validated['branch_id'] !== null
            ? Branch::query()->find((int) $validated['branch_id'])
            : null;

        $attendance = $this->attendanceService->clockOut(
            $user,
            $requestedBranch,
            (float) $validated['latitude'],
            (float) $validated['longitude'],
            $request->file('photo'),
            $validated['notes'] ?? null
        );

        $timezone = $this->attendanceService->resolveTimezone($user);
        $formatted = $this->formatAttendance($attendance->load(['branch:id,code,name,city', 'user:id,name,email']), $timezone);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $formatted]);
        }

        return redirect()
            ->route('attendances.index')
            ->with('success', 'Absen keluar berhasil dicatat. Terima kasih atas kerja keras Anda hari ini.');
    }

    public function photo(Request $request, Attendance $attendance, string $type): StreamedResponse
    {
        Gate::authorize('view', $attendance);

        if (! in_array($type, ['clock-in', 'clock-out'], true)) {
            abort(404);
        }

        $disk = $type === 'clock-in'
            ? ($attendance->clock_in_photo_disk ?: AttendanceService::PHOTO_DISK)
            : ($attendance->clock_out_photo_disk ?: AttendanceService::PHOTO_DISK);
        $path = $type === 'clock-in'
            ? $attendance->clock_in_photo_path
            : $attendance->clock_out_photo_path;

        if (! $path || ! Storage::disk($disk)->exists($path)) {
            abort(404);
        }

        return Storage::disk($disk)->response($path);
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        Gate::authorize('export', Attendance::class);

        $timezone = $this->attendanceService->resolveTimezone($user);
        $today = CarbonImmutable::now($timezone)->toDateString();

        $dateFrom = (string) $request->query('date_from', $today);
        $dateTo = (string) $request->query('date_to', $today);
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $status = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));

        $rows = Attendance::query()
            ->accessibleBy($user)
            ->with(['branch:id,code,name', 'user:id,name,email'])
            ->when($dateFrom !== '', static fn ($q) => $q->whereDate('attendance_date', '>=', $dateFrom))
            ->when($dateTo !== '', static fn ($q) => $q->whereDate('attendance_date', '<=', $dateTo))
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->when($search !== '', static function ($q) use ($search): void {
                $q->whereHas('user', static function ($uq) use ($search): void {
                    $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($status === 'on_time', static fn ($q) => $q->where('clock_in_status', Attendance::STATUS_ON_TIME))
            ->when($status === 'late', static fn ($q) => $q->where('clock_in_status', Attendance::STATUS_LATE))
            ->when($status === 'not_clocked_out', static fn ($q) => $q->whereNull('clock_out_at'))
            ->when($status === 'early_leave', static fn ($q) => $q->where('clock_out_status', Attendance::STATUS_EARLY_LEAVE))
            ->orderByDesc('attendance_date')
            ->orderByDesc('clock_in_at')
            ->get();

        return response()->streamDownload(function () use ($rows, $timezone): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'tanggal',
                'karyawan',
                'email',
                'kode_cabang',
                'nama_cabang',
                'jadwal_masuk',
                'jadwal_keluar',
                'jam_masuk',
                'status_masuk',
                'terlambat_menit',
                'jarak_masuk_m',
                'jam_keluar',
                'status_keluar',
                'pulang_cepat_menit',
                'jarak_keluar_m',
                'durasi_kerja_menit',
                'catatan_masuk',
                'catatan_keluar',
            ]);

            foreach ($rows as $row) {
                $clockInLocal = $row->clock_in_at ? CarbonImmutable::parse($row->clock_in_at)->setTimezone($timezone)->format('H:i:s') : '';
                $clockOutLocal = $row->clock_out_at ? CarbonImmutable::parse($row->clock_out_at)->setTimezone($timezone)->format('H:i:s') : '';

                fputcsv($handle, [
                    $row->attendance_date?->format('Y-m-d') ?? '',
                    $row->user?->name ?? '',
                    $row->user?->email ?? '',
                    $row->branch?->code ?? '',
                    $row->branch?->name ?? '',
                    $row->scheduled_start_time ?? '',
                    $row->scheduled_end_time ?? '',
                    $clockInLocal,
                    $row->clock_in_status ?? '',
                    $row->late_minutes,
                    $row->clock_in_distance_meters ?? '',
                    $clockOutLocal,
                    $row->clock_out_status ?? '',
                    $row->early_leave_minutes,
                    $row->clock_out_distance_meters ?? '',
                    $row->work_duration_minutes ?? '',
                    $row->clock_in_notes ?? '',
                    $row->clock_out_notes ?? '',
                ]);
            }

            fclose($handle);
        }, "absensi-{$dateFrom}-sd-{$dateTo}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAttendance(Attendance $attendance, string $timezone): array
    {
        $clockInAt = $attendance->clock_in_at
            ? CarbonImmutable::parse($attendance->clock_in_at)->setTimezone($timezone)
            : null;
        $clockOutAt = $attendance->clock_out_at
            ? CarbonImmutable::parse($attendance->clock_out_at)->setTimezone($timezone)
            : null;

        return [
            'id' => $attendance->id,
            'attendance_date' => $attendance->attendance_date?->format('Y-m-d'),
            'branch_id' => $attendance->branch_id,
            'branch' => $attendance->branch ? [
                'id' => $attendance->branch->id,
                'code' => $attendance->branch->code,
                'name' => $attendance->branch->name,
                'city' => $attendance->branch->city ?? null,
            ] : null,
            'user' => $attendance->user ? [
                'id' => $attendance->user->id,
                'name' => $attendance->user->name,
                'email' => $attendance->user->email,
            ] : null,
            'scheduled_start_time' => $attendance->scheduled_start_time,
            'scheduled_end_time' => $attendance->scheduled_end_time,
            'clock_in_at' => $clockInAt?->toIso8601String(),
            'clock_in_time' => $clockInAt?->format('H:i:s'),
            'clock_in_latitude' => $attendance->clock_in_latitude,
            'clock_in_longitude' => $attendance->clock_in_longitude,
            'clock_in_distance_meters' => $attendance->clock_in_distance_meters,
            'clock_in_photo_url' => $attendance->clock_in_photo_path
                ? route('attendances.photo', ['attendance' => $attendance->id, 'type' => 'clock-in'])
                : null,
            'clock_in_status' => $attendance->clock_in_status,
            'late_minutes' => $attendance->late_minutes,
            'clock_in_notes' => $attendance->clock_in_notes,
            'clock_out_at' => $clockOutAt?->toIso8601String(),
            'clock_out_time' => $clockOutAt?->format('H:i:s'),
            'clock_out_latitude' => $attendance->clock_out_latitude,
            'clock_out_longitude' => $attendance->clock_out_longitude,
            'clock_out_distance_meters' => $attendance->clock_out_distance_meters,
            'clock_out_photo_url' => $attendance->clock_out_photo_path
                ? route('attendances.photo', ['attendance' => $attendance->id, 'type' => 'clock-out'])
                : null,
            'clock_out_status' => $attendance->clock_out_status,
            'early_leave_minutes' => $attendance->early_leave_minutes,
            'work_duration_minutes' => $attendance->work_duration_minutes,
            'clock_out_notes' => $attendance->clock_out_notes,
        ];
    }
}
