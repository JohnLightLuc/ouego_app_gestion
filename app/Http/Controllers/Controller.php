<?php

namespace App\Http\Controllers;

use App\Models\Week;
use App\Services\WeekService;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Semaine affichée : celle passée en paramètre (et mémorisée), sinon la semaine courante. */
    protected function week(Request $request): ?Week
    {
        if ($request->filled('week') && Week::whereKey($request->integer('week'))->exists()) {
            $request->session()->put('week_id', $request->integer('week'));
        }

        return app(WeekService::class)->current();
    }

    protected function done(string $message)
    {
        return back()->with('success', $message);
    }

    protected static function money(int $amount): string
    {
        return number_format($amount, 0, ',', ' ').' F';
    }
}
