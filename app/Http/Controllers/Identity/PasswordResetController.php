<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    private const MAX_RESET_REQUESTS = 5;

    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $email = Str::lower(trim((string) $validated['email']));
        $throttleKey = 'password-reset:'.sha1($email.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_RESET_REQUESTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak permintaan reset password. Coba lagi dalam {$seconds} detik.",
            ])->status(429);
        }

        RateLimiter::hit($throttleKey, 60);

        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $user->is_active) {
            Password::sendResetLink(['email' => $email]);
        }

        // Generic response to avoid user enumeration
        return back()->with(
            'success',
            'Jika alamat email terdaftar dan aktif, tautan reset password telah dikirim.'
        );
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $email = Str::lower(trim((string) $validated['email']));
        $targetUser = User::query()->where('email', $email)->first();

        if ($targetUser !== null && ! $targetUser->is_active) {
            return back()->withErrors([
                'email' => 'Akun tidak aktif tidak dapat melakukan reset password.',
            ]);
        }

        $status = Password::reset(
            [
                'email' => $email,
                'password' => (string) $validated['password'],
                'password_confirmation' => (string) $request->input('password_confirmation'),
                'token' => (string) $validated['token'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                if (config('session.driver') === 'database' && Schema::hasTable((string) config('session.table', 'sessions'))) {
                    DB::table((string) config('session.table', 'sessions'))
                        ->where('user_id', $user->id)
                        ->delete();
                }

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors([
                'email' => 'Token reset password tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        return redirect()
            ->route('login')
            ->with('success', 'Password berhasil diperbarui. Silakan masuk dengan password baru Anda.');
    }
}
