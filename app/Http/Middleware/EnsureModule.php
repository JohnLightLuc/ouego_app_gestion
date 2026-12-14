<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un utilisateur autorisé n'accède qu'aux modules qui lui ont été attribués. */
class EnsureModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless($request->user()?->hasModule($module), 403, 'Vous n\'avez pas accès à ce module.');

        return $next($request);
    }
}
