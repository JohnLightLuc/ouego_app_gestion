<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Déconnexion automatique après une période d'inactivité paramétrable (30 minutes par défaut). */
class IdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $last = (int) $request->session()->get('last_activity_at', time());
            $limit = (int) Settings::get('idle_logout_minutes') * 60;

            if (time() - $last > $limit) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect('/connexion')->with('error', 'Session expirée après inactivité. Reconnectez-vous.');
            }
            $request->session()->put('last_activity_at', time());
        }

        return $next($request);
    }
}
