<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Services\Identity\SessionManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SessionController extends Controller
{
    public function __construct(
        private readonly SessionManagementService $sessionService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $sessions = $this->sessionService->listActiveSessions($request->user(), $request);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $sessions]);
        }

        return Inertia::render('Identity/Sessions', [
            'sessions' => $sessions,
            'lastLoginAt' => $request->user()->last_login_at?->toIso8601String(),
        ]);
    }

    public function destroyOthers(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $revokedCount = $this->sessionService->revokeOtherSessions(
            $request->user(),
            $request,
            (string) $validated['password']
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'revoked_sessions' => $revokedCount,
            ]);
        }

        return back()->with('success', 'Sesi pada perangkat lain berhasil diakhiri.');
    }
}
