<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\ClosingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DayController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\ReferenceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RevenueController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SupplyPlanController;
use App\Http\Controllers\ValidationController;
use App\Http\Controllers\WeekController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/connexion', [AuthController::class, 'create'])->name('login');
    Route::post('/connexion', [AuthController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/deconnexion', [AuthController::class, 'destroy'])->name('logout');

    Route::get('/', DashboardController::class)->middleware('module:kpi')->name('dashboard');
    Route::post('/semaines', [WeekController::class, 'store'])->middleware('role:om');

    // Budget de la semaine
    Route::middleware('module:budget')->group(function () {
        Route::get('/budget', [BudgetController::class, 'show'])->name('budget');
        Route::post('/budget/{week}/rubriques', [BudgetController::class, 'propose'])->middleware('role:om');
        Route::patch('/rubriques/{line}', [BudgetController::class, 'updateLine'])->middleware('role:om');
        Route::delete('/rubriques/{line}', [BudgetController::class, 'destroyLine'])->middleware('role:om');
        Route::post('/budget/{week}/soumettre', [BudgetController::class, 'submit'])->middleware('role:om');
        Route::post('/decaissements/{disbursement}/confirmer', [BudgetController::class, 'confirm'])->middleware('role:om');
    });

    Route::middleware('module:annexes')->group(function () {
        Route::get('/annexe-approvisionnement', [SupplyPlanController::class, 'show'])->name('supply');
        Route::post('/annexe-approvisionnement/{week}/courses', [SupplyPlanController::class, 'store']);
        Route::post('/annexe-approvisionnement/{week}/dupliquer', [SupplyPlanController::class, 'duplicate']);
        Route::patch('/annexe-approvisionnement/{week}/divers', [SupplyPlanController::class, 'misc']);
        Route::patch('/courses/{trip}/planification', [SupplyPlanController::class, 'update']);
        Route::delete('/courses/{trip}', [SupplyPlanController::class, 'destroy']);

        Route::get('/annexe-bureau', [OfficeController::class, 'show'])->name('office');
        Route::post('/annexe-bureau/{week}/besoins', [OfficeController::class, 'store']);
        Route::post('/annexe-bureau/{week}/dupliquer', [OfficeController::class, 'duplicate']);
        Route::patch('/besoins/{need}', [OfficeController::class, 'update']);
        Route::delete('/besoins/{need}', [OfficeController::class, 'destroy']);
    });

    Route::middleware('role:dg')->group(function () {
        Route::get('/validation', [ValidationController::class, 'show'])->name('validation');
        Route::post('/rubriques/{line}/decision', [ValidationController::class, 'decide']);
        Route::post('/validation/{week}/envoyer', [ValidationController::class, 'finalize']);
        Route::post('/validation/{week}/decaissements', [ValidationController::class, 'disburse']);
    });

    // Saisie quotidienne
    Route::middleware('module:saisie')->group(function () {
        Route::get('/journee', [DayController::class, 'show'])->name('day');
        Route::post('/courses/{trip}/realiser', [DayController::class, 'realize']);
        Route::post('/courses/{trip}/reporter', [DayController::class, 'postpone']);
        Route::post('/courses/{trip}/reaffecter', [DayController::class, 'reassign']);
        Route::post('/journee/{week}/hors-planning', [DayController::class, 'offPlan']);
        Route::post('/journee/{week}/forfaits', [DayController::class, 'allowance']);
        Route::delete('/forfaits/{allowance}', [DayController::class, 'destroyAllowance']);
        Route::post('/journee/{week}/depenses', [DayController::class, 'expense']);
        Route::post('/depenses/{expense}/justificatif', [DayController::class, 'receipt']);
        Route::delete('/depenses/{expense}', [DayController::class, 'destroyExpense']);

        Route::get('/recettes', [RevenueController::class, 'show'])->name('revenue');
        Route::post('/recettes/{week}/jours', [RevenueController::class, 'saveDay']);
        Route::delete('/recettes/{week}/jours', [RevenueController::class, 'clearDay']);
        Route::patch('/objectifs/{target}', [RevenueController::class, 'target']);

        Route::get('/chauffeurs', [DriverController::class, 'index'])->name('drivers');
        Route::post('/chauffeurs/{driver}/versements', [DriverController::class, 'payment']);
    });

    // Flotte
    Route::middleware('module:flotte')->group(function () {
        Route::get('/maintenance', [MaintenanceController::class, 'show'])->name('maintenance');
        Route::post('/pannes', [MaintenanceController::class, 'storeBreakdown']);
        Route::post('/pannes/{breakdown}/fin', [MaintenanceController::class, 'endBreakdown']);
        Route::post('/maintenance/{week}/interventions', [MaintenanceController::class, 'storeIntervention']);
        Route::delete('/interventions/{intervention}', [MaintenanceController::class, 'destroyIntervention']);

        Route::middleware('role:dg')->group(function () {
            Route::get('/financement', [LoanController::class, 'index'])->name('loans');
            Route::post('/financement', [LoanController::class, 'store']);
            Route::post('/financement/{loan}/versements', [LoanController::class, 'pay']);
        });
    });

    // Clôture et bilans
    Route::middleware('module:cloture')->group(function () {
        Route::get('/cloture', [ClosingController::class, 'show'])->name('closing');
        Route::post('/cloture/{week}/preparer', [ClosingController::class, 'prepare'])->middleware('role:om');
        Route::post('/cloture/{week}/renvoyer', [ClosingController::class, 'sendBack'])->middleware('role:dg');
        Route::post('/cloture/{week}/valider', [ClosingController::class, 'close'])->middleware('role:dg');
        Route::post('/cloture/{week}/rouvrir', [ClosingController::class, 'reopen'])->middleware('role:dg');
    });

    Route::middleware('module:bilans')->group(function () {
        Route::get('/bilans', [ReportController::class, 'show'])->name('reports');
        Route::get('/bilans/{week}/export/{type}', [ReportController::class, 'export']);
    });

    // Administration
    Route::middleware('module:referentiels')->group(function () {
        Route::get('/referentiels', [ReferenceController::class, 'index'])->name('references');
        Route::post('/referentiels/{type}', [ReferenceController::class, 'store']);
        Route::patch('/referentiels/{type}/{id}', [ReferenceController::class, 'update'])->whereNumber('id');
        Route::post('/referentiels/{type}/{id}/archiver', [ReferenceController::class, 'toggleArchive'])->whereNumber('id');
    });

    Route::middleware('role:dg')->group(function () {
        Route::get('/parametres', [SettingsController::class, 'index'])->name('settings');
        Route::post('/parametres', [SettingsController::class, 'update']);
        Route::post('/jours-feries', [SettingsController::class, 'storeHoliday']);
        Route::delete('/jours-feries/{holiday}', [SettingsController::class, 'destroyHoliday']);
        Route::post('/utilisateurs', [SettingsController::class, 'storeUser']);
        Route::patch('/utilisateurs/{user}', [SettingsController::class, 'updateUser']);
        Route::get('/audit', [AuditController::class, 'index'])->name('audit');
    });
});
