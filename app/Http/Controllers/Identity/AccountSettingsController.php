<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Governance\AuditLoggerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AccountSettingsController extends Controller
{
    public function updateProfile(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($request->has('username')) {
            $rawUsername = Str::lower(trim((string) $request->input('username')));
            $request->merge([
                'username' => $rawUsername === '' ? null : $rawUsername,
            ]);
        }

        $validated = $request->validate(
            [
                'name' => ['required', 'string', 'max:255'],
                'username' => [
                    'nullable',
                    'string',
                    'min:3',
                    'max:50',
                    'regex:/^[a-z0-9._-]+$/',
                    Rule::unique('users', 'username')->ignore($user->id),
                ],
                'phone' => ['nullable', 'string', 'max:30'],
            ],
            [
                'username.regex' => 'Username hanya boleh berisi huruf kecil, angka, titik (.), garis bawah (_), atau tanda hubung (-).',
                'username.unique' => 'Username tersebut sudah digunakan oleh akun lain.',
            ]
        );

        $oldValues = [
            'name' => $user->name,
            'username' => $user->username,
            'phone' => $user->phone,
        ];

        $user->fill([
            'name' => trim((string) $validated['name']),
            'username' => array_key_exists('username', $validated) ? $validated['username'] : $user->username,
            'phone' => isset($validated['phone']) && trim((string) $validated['phone']) !== ''
                ? trim((string) $validated['phone'])
                : null,
        ]);
        $user->save();

        if ($user->company_id !== null) {
            app(AuditLoggerService::class)->log(
                companyId: (int) $user->company_id,
                module: 'auth',
                action: 'account.profile_updated',
                subjectType: User::class,
                subjectId: $user->id,
                actor: $user,
                oldValues: $oldValues,
                newValues: [
                    'name' => $user->name,
                    'username' => $user->username,
                    'phone' => $user->phone,
                ],
                request: $request,
            );
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'username' => $user->username,
                    'phone' => $user->phone,
                ],
            ]);
        }

        return back()->with('success', 'Profil dan username akun berhasil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate(
            [
                'current_password' => ['required', 'string'],
                'password' => [
                    'required',
                    'string',
                    'confirmed',
                    'different:current_password',
                    Password::min(8)->letters()->numbers(),
                ],
                'revoke_other_sessions' => ['sometimes', 'boolean'],
            ],
            [
                'password.different' => 'Password baru harus berbeda dari password saat ini.',
            ]
        );

        if (! Hash::check((string) $validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Password saat ini tidak sesuai.',
            ]);
        }

        $user->forceFill([
            'password' => (string) $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $revokedSessions = 0;
        if ($request->boolean('revoke_other_sessions')) {
            $table = (string) config('session.table', 'sessions');
            if (config('session.driver') === 'database' && Schema::hasTable($table)) {
                $currentSessionId = $request->hasSession() ? $request->session()->getId() : '';
                $revokedSessions = DB::table($table)
                    ->where('user_id', $user->id)
                    ->when($currentSessionId !== '', static fn ($q) => $q->where('id', '!=', $currentSessionId))
                    ->delete();
            }
        }

        if ($user->company_id !== null) {
            app(AuditLoggerService::class)->log(
                companyId: (int) $user->company_id,
                module: 'auth',
                action: 'account.password_changed',
                subjectType: User::class,
                subjectId: $user->id,
                actor: $user,
                newValues: [
                    'password_changed' => true,
                    'revoked_other_sessions' => $revokedSessions,
                ],
                request: $request,
            );
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => 'Password berhasil diperbarui.',
                'revoked_sessions' => $revokedSessions,
            ]);
        }

        return back()->with('success', 'Password akun Anda berhasil diperbarui.');
    }
}
