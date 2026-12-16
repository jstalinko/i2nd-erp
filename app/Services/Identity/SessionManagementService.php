<?php

namespace App\Services\Identity;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SessionManagementService
{
    /**
     * @return list<array{id: string, ip_address: ?string, user_agent: ?string, last_active_at: string, is_current: bool}>
     */
    public function listActiveSessions(User $user, Request $request): array
    {
        $currentSessionId = $request->hasSession() ? $request->session()->getId() : '';
        $table = (string) config('session.table', 'sessions');

        if (config('session.driver') !== 'database' || ! Schema::hasTable($table)) {
            return [[
                'id' => substr(hash('sha256', $currentSessionId), 0, 12),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'last_active_at' => now('UTC')->toIso8601String(),
                'is_current' => true,
            ]];
        }

        return DB::table($table)
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(static fn (object $row): array => [
                'id' => substr(hash('sha256', (string) $row->id), 0, 12),
                'ip_address' => $row->ip_address,
                'user_agent' => $row->user_agent,
                'last_active_at' => Carbon::createFromTimestampUTC((int) $row->last_activity)->toIso8601String(),
                'is_current' => (string) $row->id === $currentSessionId,
            ])
            ->values()
            ->all();
    }

    public function revokeOtherSessions(User $user, Request $request, string $currentPassword): int
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Password saat ini tidak sesuai.',
            ]);
        }

        Auth::logoutOtherDevices($currentPassword);

        $table = (string) config('session.table', 'sessions');

        if (config('session.driver') === 'database' && Schema::hasTable($table)) {
            return DB::table($table)
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return 0;
    }
}
