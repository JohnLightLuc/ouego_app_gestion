<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Eloquent
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'created' => 'Création',
        'updated' => 'Modification',
        'deleted' => 'Suppression',
        'submitted' => 'Soumission',
        'validated' => 'Validation',
        'rejected' => 'Rejet',
        'disbursed' => 'Décaissement',
        'confirmed' => 'Confirmation',
        'closed' => 'Clôture',
        'reopened' => 'Réouverture',
        'login' => 'Connexion',
    ];

    public const SUBJECTS = [
        'Week' => 'Semaine',
        'BudgetLine' => 'Rubrique',
        'Disbursement' => 'Décaissement',
        'OfficeNeed' => 'Besoin du bureau',
        'Trip' => 'Course',
        'Expense' => 'Dépense',
        'SupplyAllowance' => 'Forfait approvisionnement',
        'TruckTarget' => 'Objectif camion',
        'TruckDay' => 'Statut journalier',
        'DriverPayment' => 'Versement chauffeur',
        'Breakdown' => 'Panne',
        'Intervention' => 'Intervention',
        'Loan' => 'Financement',
        'LoanPayment' => 'Versement bancaire',
        'Vehicle' => 'Véhicule',
        'Driver' => 'Chauffeur',
        'Quarry' => 'Carrière',
        'Goods' => 'Marchandise',
        'Client' => 'Client',
        'Site' => 'Chantier',
        'FeeType' => 'Type de frais',
        'RouteTemplate' => 'Modèle de trajet',
        'Setting' => 'Paramètre',
        'Holiday' => 'Jour férié',
        'User' => 'Utilisateur',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
