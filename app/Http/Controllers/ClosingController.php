<?php

namespace App\Http\Controllers;

use App\Models\Week;
use App\Services\WeekService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Clôture de la semaine et report des reliquats (GC-F11). */
class ClosingController extends Controller
{
    public function show(Request $request, WeekService $weeks)
    {
        $week = $this->week($request);
        if (! $week) {
            return Inertia::render('Closing', ['week' => null]);
        }

        return Inertia::render('Closing', [
            'week' => $week->toOption() + [
                'closing_comment' => $week->closing_comment,
                'closed_at' => $week->closed_at?->format('d/m/Y'),
                'closer' => $week->closer?->name,
                'next' => $week->next()?->code(),
            ],
            'checks' => in_array($week->status, ['validee', 'decaissee', 'en_cours'], true) ? $weeks->closingChecks($week) : [],
            'summary' => $weeks->summary($week),
        ]);
    }

    public function prepare(Request $request, Week $week, WeekService $weeks)
    {
        $weeks->prepareClosing($week, $request->user());

        return $this->done('Préparation de clôture envoyée au Directeur Général.');
    }

    public function sendBack(Request $request, Week $week, WeekService $weeks)
    {
        $weeks->sendBack($week, $request->user());

        return $this->done('Clôture renvoyée à l\'Office Manager.');
    }

    public function close(Request $request, Week $week, WeekService $weeks)
    {
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:1000']]);
        $weeks->close($week, $data['comment'] ?? null, $request->user());

        return $this->done('Semaine '.$week->code().' clôturée : les reliquats sont reportés sur la semaine suivante.');
    }

    public function reopen(Request $request, Week $week, WeekService $weeks)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $weeks->reopen($week, $data['reason'], $request->user());

        return $this->done('Semaine '.$week->code().' rouverte. La réouverture est tracée dans le journal d\'audit.');
    }
}
