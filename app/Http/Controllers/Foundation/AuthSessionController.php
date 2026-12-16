<?php

namespace App\Http\Controllers\Foundation;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Governance\AuditLoggerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthSessionController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function create(): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->filled('login') && ! $request->filled('email')) {
            $request->merge(['email' => $request->input('login')]);
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = Str::lower(trim((string) $validated['email']));
        $throttleKey = $this->throttleKey($identifier, (string) $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ])->status(429);
        }

        $user = User::query()
            ->where('email', $identifier)
            ->orWhere('username', $identifier)
            ->first();

        if (! $user || ! Hash::check((string) $validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            return back()->withErrors([
                'email' => 'Email/username atau password tidak sesuai.',
            ])->onlyInput('email');
        }

        if (! $user->is_active) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            return back()->withErrors([
                'email' => 'Akun Anda berstatus nonaktif. Hubungi administrator.',
            ])->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now('UTC'),
        ])->save();

        if ($user->company_id !== null) {
            app(AuditLoggerService::class)->log(
                companyId: (int) $user->company_id,
                module: 'auth',
                action: 'auth.login',
                subjectType: User::class,
                subjectId: $user->id,
                actor: $user,
                newValues: [
                    'email' => $user->email,
                    'username' => $user->username,
                    'login_identifier' => $identifier,
                ],
                request: $request,
            );
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function throttleKey(string $email, string $ip): string
    {
        return 'login:'.sha1($email.'|'.$ip);
    }
}
