<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\Week;
use App\Services\WeekService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'role_label' => User::ROLES[$user->role] ?? $user->role,
                    'modules' => $user->modules,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'weeks' => fn () => $user ? Week::orderByDesc('starts_on')->limit(40)->get()->map->toOption()->all() : [],
            'currentWeek' => fn () => $user ? app(WeekService::class)->current()?->toOption() : null,
            'today' => now()->toDateString(),
        ];
    }
}
