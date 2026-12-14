<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only(['user', 'action', 'q']);
        $logs = AuditLog::with('user')
            ->when($filters['user'] ?? null, fn ($q, $v) => $v === 'system' ? $q->whereNull('user_id') : $q->where('user_id', $v))
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where('label', 'like', '%'.$v.'%'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)->withQueryString()
            ->through(fn (AuditLog $l) => [
                'id' => $l->id,
                'when' => $l->created_at->format('d/m/Y H:i'),
                'user' => $l->user?->name ?? 'Système',
                'action' => $l->action,
                'action_label' => AuditLog::ACTIONS[$l->action] ?? $l->action,
                'subject' => AuditLog::SUBJECTS[$l->subject_type] ?? $l->subject_type,
                'label' => $l->label,
                'before' => $l->before,
                'after' => $l->after,
            ]);

        return Inertia::render('Audit', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::orderBy('name')->get(['id', 'name']),
            'actions' => AuditLog::ACTIONS,
        ]);
    }
}
