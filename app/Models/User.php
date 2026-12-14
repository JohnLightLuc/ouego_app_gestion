<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Auditable, HasFactory, Notifiable;

    public const ROLES = ['om' => 'Office Manager', 'dg' => 'Directeur Général'];

    /** Modules attribuables à un utilisateur autorisé. */
    public const MODULES = [
        'budget' => 'Budget',
        'annexes' => 'Annexes',
        'saisie' => 'Saisie quotidienne',
        'flotte' => 'Flotte et financement',
        'cloture' => 'Clôture',
        'bilans' => 'Bilans',
        'kpi' => 'Tableau de bord',
        'referentiels' => 'Référentiels',
    ];

    protected $fillable = ['name', 'email', 'password', 'role', 'modules', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'modules' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function isDg(): bool
    {
        return $this->role === 'dg';
    }

    public function isOm(): bool
    {
        return $this->role === 'om';
    }

    /** Un utilisateur sans liste de modules a accès à tous les modules de son profil. */
    public function hasModule(string $module): bool
    {
        return $this->modules === null || in_array($module, $this->modules, true);
    }

    public function auditLabel(): string
    {
        return 'Utilisateur '.$this->name;
    }
}
