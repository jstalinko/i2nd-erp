<?php

namespace App\Http\Controllers\Foundation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Foundation\SwitchActiveContextRequest;
use App\Services\Foundation\ActiveContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class ActiveContextController extends Controller
{
    public function __construct(
        private readonly ActiveContextService $activeContextService,
    ) {}

    public function update(SwitchActiveContextRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();

        $this->activeContextService->switchContext(
            $request->user(),
            $request,
            (int) $validated['branch_id'],
            isset($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => $this->activeContextService->resolveContext($request->user(), $request),
            ]);
        }

        return back()->with('success', 'Konteks cabang dan gudang aktif berhasil diperbarui.');
    }
}
