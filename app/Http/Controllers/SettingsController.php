<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Models\Setting;
use App\Models\User;
use App\Services\Settings;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/** Paramètres, jours fériés, utilisateurs et droits (GC-F14) — réservé au Directeur Général. */
class SettingsController extends Controller
{
    public function index(Request $request)
    {
        $values = Settings::all();
        $groups = [];
        foreach (Settings::DEFINITIONS as $key => $def) {
            $groups[$def['group']][] = ['key' => $key, 'label' => $def['label'], 'help' => $def['help'], 'unit' => $def['unit'], 'value' => $values[$key]];
        }

        return Inertia::render('Settings', [
            'tab' => $request->query('tab', 'rules'),
            'groups' => collect($groups)->map(fn ($items, $title) => compact('title', 'items'))->values(),
            'history' => Setting::with('author')->orderByDesc('created_at')->limit(30)->get()->map(fn (Setting $s) => [
                'label' => Settings::DEFINITIONS[$s->key]['label'] ?? $s->key, 'value' => $s->value,
                'effective_from' => $s->effective_from->format('d/m/Y'), 'author' => $s->author?->name, 'created_at' => $s->created_at->format('d/m/Y'),
            ]),
            'holidays' => Holiday::orderBy('date')->get()->map(fn ($h) => ['id' => $h->id, 'date' => $h->date->toDateString(), 'label' => $h->label, 'weekday' => ucfirst($h->date->isoFormat('dddd'))]),
            'users' => User::orderBy('role')->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'role_label' => User::ROLES[$u->role],
                'modules' => $u->modules, 'is_active' => $u->is_active,
            ]),
            'roles' => User::ROLES,
            'modules' => User::MODULES,
            'nextMonday' => CarbonImmutable::today()->next(CarbonImmutable::MONDAY)->toDateString(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'effective_from' => ['required', 'date', 'after_or_equal:today'],
            'values' => ['required', 'array'],
            'values.*' => ['required', 'numeric', 'min:0'],
        ], ['effective_from.after_or_equal' => 'La date d\'effet ne peut pas être passée : les semaines déjà saisies ne changent pas.']);

        $current = Settings::all($data['effective_from']);
        $changed = 0;
        DB::transaction(function () use ($data, $current, $request, &$changed) {
            foreach ($data['values'] as $key => $value) {
                if (! isset(Settings::DEFINITIONS[$key]) || (float) $current[$key] === (float) $value) {
                    continue;
                }
                Setting::create(['key' => $key, 'value' => (string) $value, 'effective_from' => $data['effective_from'], 'created_by' => $request->user()->id]);
                $changed++;
            }
        });
        Settings::flush();

        return $this->done($changed ? $changed.' paramètre(s) enregistré(s), effet au '.CarbonImmutable::parse($data['effective_from'])->format('d/m/Y').'.' : 'Aucune modification.');
    }

    public function storeHoliday(Request $request)
    {
        Holiday::create($request->validate([
            'date' => ['required', 'date', 'unique:holidays,date'],
            'label' => ['required', 'string', 'max:80'],
        ], ['date.unique' => 'Ce jour est déjà férié.']));

        return $this->done('Jour férié ajouté.');
    }

    public function destroyHoliday(Holiday $holiday)
    {
        $holiday->delete();

        return $this->done('Jour férié retiré.');
    }

    public function storeUser(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'modules' => ['nullable', 'array'],
            'modules.*' => [Rule::in(array_keys(User::MODULES))],
            'password' => ['required', Password::min(8)],
        ]);
        User::create($data);

        return $this->done('Compte créé pour '.$data['name'].'.');
    }

    public function updateUser(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['sometimes', Rule::in(array_keys(User::ROLES))],
            'modules' => ['sometimes', 'nullable', 'array'],
            'modules.*' => [Rule::in(array_keys(User::MODULES))],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['sometimes', Password::min(8)],
        ]);
        if ($user->is($request->user()) && (($data['is_active'] ?? true) === false || ($data['role'] ?? 'dg') !== 'dg')) {
            WeekService::fail('Vous ne pouvez pas désactiver votre propre compte ni retirer votre profil Directeur Général.');
        }
        $user->update($data);

        return $this->done('Compte de '.$user->name.' mis à jour.');
    }
}
