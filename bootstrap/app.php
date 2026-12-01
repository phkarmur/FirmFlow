<?php

use App\Http\Controllers\HealthController;
use App\Http\Middleware\EnforceAccountSession;
use App\Http\Middleware\FirmFlowCsrf;
use App\Http\Middleware\LogRequest;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::get('/healthz', HealthController::class)->middleware(LogRequest::class)->name('health');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(
            append: [EnforceAccountSession::class],
            prepend: [LogRequest::class],
            replace: [PreventRequestForgery::class => FirmFlowCsrf::class],
        );
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnforceAccountSession::class);
        $middleware->encryptCookies(except: ['csrftoken']);
        $middleware->trimStrings(except: ['new_password']);
        $middleware->convertEmptyStringsToNull(except: [fn (Request $request) => $request->is('profile', 'api/v1/auth/profile')]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['current_password', 'new_password', 'password', 'password_confirmation', 'token', 'pan']);
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['detail' => 'Authentication credentials were not provided.'], 403);
            }
        });
        $exceptions->render(function (HttpException $exception, Request $request) {
            if ($request->is('api/*') && $exception->getStatusCode() === 419) {
                return response()->json(['detail' => 'CSRF Failed: CSRF token missing or incorrect.'], 403);
            }
            if ($request->is('api/*') && $exception->getStatusCode() === 403) {
                return response()->json(['detail' => $exception->getMessage() ?: 'You do not have permission to perform this action.'], 403);
            }
            if ($request->is('api/*') && $exception->getStatusCode() === 404) {
                $previous = $exception->getPrevious();
                $detail = $previous instanceof ModelNotFoundException
                    ? 'No '.class_basename($previous->getModel()).' matches the given query.'
                    : ($exception->getMessage() ?: 'Not found.');

                return response()->json(['detail' => $detail], 404);
            }
            if ($request->is('api/*') && $exception->getStatusCode() === 405) {
                return response()->json(['detail' => 'Method "'.$request->getMethod().'" not allowed.'], 405, $exception->getHeaders());
            }
        });
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json($exception->errors(), 400);
            }
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
