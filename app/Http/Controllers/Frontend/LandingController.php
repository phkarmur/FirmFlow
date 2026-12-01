<?php

namespace App\Http\Controllers\Frontend;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LandingController
{
    public function __invoke(Request $request): JsonResponse|RedirectResponse|View
    {
        if ($request->wantsJson()) {
            return response()->json([
                'app' => 'FirmFlow — CA Practice Management API',
                'version' => '1.0.0',
                'status' => 'healthy',
                'endpoints' => [
                    'docs' => '/api/docs/',
                    'health' => '/healthz',
                    'admin' => '/admin/',
                    'auth' => '/api/v1/auth/',
                    'tasks' => '/api/v1/tasks/',
                    'clients' => '/api/v1/clients/',
                    'services' => '/api/v1/services/',
                    'reports' => '/api/v1/reports/',
                ],
                'frontend_url' => config('app.url'),
            ])->header('Vary', 'Accept');
        }

        if (! $request->user()) {
            return redirect()->guest(route('login'));
        }

        return app()->call(DashboardController::class);
    }
}
