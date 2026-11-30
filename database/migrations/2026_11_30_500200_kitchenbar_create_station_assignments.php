<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Module KitchenBar — attribution du personnel aux postes de préparation
| (cahier §15.3 : « un employé ne doit écouter que les postes autorisés » ;
| docs/09-operations-temps-reel.md R97, R98).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('station_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('preparation_station_id');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            // Supprimer un poste retire ses attributions.
            $table->foreign(['establishment_id', 'preparation_station_id'])
                ->references(['establishment_id', 'id'])->on('preparation_stations')->cascadeOnDelete();
            $table->unique(['preparation_station_id', 'user_id']);
            $table->index(['establishment_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('station_assignments');
    }
};
