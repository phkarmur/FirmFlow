<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

final class FirmFlowCsrf extends PreventRequestForgery
{
    public function handle($request, Closure $next)
    {
        if ($request->is('api/*') && ! $request->headers->has('X-CSRF-TOKEN') && $request->headers->has('X-CSRFToken')) {
            $request->headers->set('X-CSRF-TOKEN', $request->header('X-CSRFToken'));
        }

        return parent::handle($request, $next);
    }

    protected function inExceptArray($request): bool
    {
        // The legacy API starts authentication before a client has a CSRF cookie.
        // A browser on a different origin cannot submit these requests as ordinary forms.
        return $request->routeIs('api.auth.login', 'api.auth.reset.request', 'api.auth.reset.confirm')
            && $request->isJson()
            && ! $request->user()
            && (! $request->headers->has('Origin') || $request->header('Origin') === $request->getSchemeAndHttpHost())
            && $request->header('Sec-Fetch-Site') !== 'cross-site';
    }
}
