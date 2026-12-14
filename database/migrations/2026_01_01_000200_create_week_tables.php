<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weeks', function (Blueprint $table) {
            $table->id();
            $table->date('starts_on')->unique();
            $table->date('ends_on');
            // brouillon | soumise | rejetee | validee | decaissee | en_cours | en_cloture | cloturee
            $table->string('status', 20)->default('brouillon');
            $table->unsignedBigInteger('supply_misc_amount')->default(0);
            // Reliquat global reporté de la semaine précédente (peut être négatif)
            $table->bigInteger('carryover_total')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('closing_prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closing_prepared_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->text('closing_comment')->nullable();
            $table->timestamps();
        });

        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            // appro | maintenance | bureau | ouedam | autre | custom
            $table->string('category', 20);
            $table->string('label');
            $table->unsignedBigInteger('planned_amount')->default(0);
            $table->bigInteger('carryover_amount')->default(0);
            $table->unsignedBigInteger('validated_amount')->nullable();
            // pending | validated | adjusted | rejected
            $table->string('decision', 20)->default('pending');
            $table->text('decision_reason')->nullable();
            $table->boolean('requires_detail')->default(false);
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('disbursements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('paid_on');
            $table->string('mode', 30);
            $table->string('reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('office_needs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('category', 30);
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_price');
            $table->string('priority', 10)->default('normale');
            // planned | deferred
            $table->string('status', 10)->default('planned');
            $table->timestamps();
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('time', 5)->nullable();
            $table->foreignId('vehicle_id')->constrained();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quarry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('goods_id')->constrained('goods');
            $table->decimal('quantity', 10, 2)->default(0);
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            // false = course hors planning
            $table->boolean('planned')->default(true);
            // planned | done | postponed | cancelled
            $table->string('status', 20)->default('planned');
            $table->unsignedBigInteger('est_fees')->default(0);
            $table->unsignedBigInteger('est_fuel')->default(0);
            $table->json('fees')->nullable();
            $table->unsignedBigInteger('fuel')->nullable();
            $table->string('fuel_reason')->nullable();
            $table->decimal('quantity_delivered', 10, 2)->nullable();
            $table->string('delivery_note')->nullable();
            $table->string('status_reason')->nullable();
            $table->string('receipt_path')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['week_id', 'date']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('budget_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_need_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label');
            $table->unsignedBigInteger('amount');
            $table->string('receipt_path')->nullable();
            $table->boolean('receipt_waived')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('supply_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('driver_id')->constrained();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('trips_count');
            // full | half
            $table->string('kind', 10);
            $table->unsignedBigInteger('amount');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['driver_id', 'date']);
        });

        Schema::create('truck_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('expected_amount');
            $table->timestamps();
            $table->unique(['week_id', 'vehicle_id']);
        });

        Schema::create('truck_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            // T journée | D demi-journée | P panne | A affecté | F férié
            $table->string('status', 1);
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('payment_mode', 20)->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['vehicle_id', 'date']);
        });

        // Versements de rattrapage d'un chauffeur « recette » en dehors des saisies journalières.
        Schema::create('driver_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('amount');
            $table->string('mode', 20);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['driver_payments', 'truck_days', 'truck_targets', 'supply_allowances', 'expenses', 'trips', 'office_needs', 'disbursements', 'budget_lines', 'weeks'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
