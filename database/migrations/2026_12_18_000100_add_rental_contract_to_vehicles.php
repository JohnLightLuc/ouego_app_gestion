<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mode d'exploitation « location » : le véhicule est loué à un client, au tarif journalier de son contrat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->foreignId('rental_client_id')->nullable()->after('weekly_target')->constrained('clients')->nullOnDelete();
            $table->unsignedBigInteger('rental_daily_rate')->nullable()->after('rental_client_id');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rental_client_id');
            $table->dropColumn('rental_daily_rate');
        });
    }
};
