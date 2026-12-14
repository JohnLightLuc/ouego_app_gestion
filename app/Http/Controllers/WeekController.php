<?php

namespace App\Http\Controllers;

use App\Services\WeekService;
use Illuminate\Http\Request;

class WeekController extends Controller
{
    public function store(Request $request, WeekService $weeks)
    {
        $week = $weeks->createNext($request->user());
        $request->session()->put('week_id', $week->id);

        return redirect('/budget')->with('success', 'Semaine '.$week->code().' créée : les reliquats et les rubriques réutilisables sont repris.');
    }
}
