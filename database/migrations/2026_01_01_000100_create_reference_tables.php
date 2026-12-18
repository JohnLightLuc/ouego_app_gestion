<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('license_no')->nullable();
            $table->date('license_expires_on')->nullable();
            // recette = verse une recette journalière ; appro = salarié au mois
            $table->string('pay_mode', 10)->default('recette');
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate')->unique();
            $table->string('type');
            $table->string('capacity')->nullable();
            // recette | appro | location (voir 2026_12_18_000100)
            $table->string('mode', 10)->default('recette');
            $table->unsignedBigInteger('weekly_target')->nullable();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            // available | broken | out_of_service
            $table->string('status', 20)->default('available');
            $table->date('inspection_due_on')->nullable();
            $table->date('insurance_due_on')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('quarries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('location')->nullable();
            $table->string('contact')->nullable();
            $table->string('goods')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('goods', function (Blueprint $table) {
            $table->id();
            $table->string('label');
            $table->string('unit', 20);
            // sable | gravier | ciment_fer : détermine le forfait carburant
            $table->string('fuel_category', 20);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 20)->default('entreprise');
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('location')->nullable();
            $table->string('contact')->nullable();
            $table->string('status', 10)->default('open');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('fee_types', function (Blueprint $table) {
            $table->id();
            $table->string('label');
            $table->unsignedBigInteger('default_amount')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        // Modèle de trajet : frais de route habituels d'un couple carrière → chantier.
        Schema::create('route_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quarry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->json('fees');
            $table->timestamps();
            $table->unique(['quarry_id', 'site_id']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50);
            $table->string('value');
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['key', 'effective_from']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('label');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['holidays', 'settings', 'route_templates', 'fee_types', 'sites', 'clients', 'goods', 'quarries', 'vehicles', 'drivers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
