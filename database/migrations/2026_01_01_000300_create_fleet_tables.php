<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('breakdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            // blocking = immobilisant | minor
            $table->string('severity', 10);
            $table->string('description');
            $table->string('garage')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('interventions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('breakdown_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            // repair | service
            $table->string('type', 10);
            $table->string('parts_label');
            $table->unsignedBigInteger('parts_amount')->default(0);
            $table->unsignedBigInteger('labor_amount')->default(0);
            $table->string('provider')->nullable();
            $table->string('receipt_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('bank');
            $table->string('contract_no')->unique();
            $table->unsignedBigInteger('financed_amount');
            $table->unsignedBigInteger('monthly_amount');
            $table->unsignedSmallInteger('months');
            // AAAA-MM de la première mensualité
            $table->string('first_period', 7);
            $table->unsignedTinyInteger('due_day');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7);
            $table->date('paid_on');
            $table->unsignedBigInteger('amount');
            $table->string('mode', 30);
            $table->string('reference');
            $table->string('receipt_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['loan_id', 'period']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('label');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'loan_payments', 'loans', 'interventions', 'breakdowns'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
