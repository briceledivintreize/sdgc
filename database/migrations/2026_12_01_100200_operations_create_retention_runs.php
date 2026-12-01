<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Journal de la conservation des données (docs/15 R189) : statut et nombre
 * d'enregistrements traités par catégorie, jamais les valeurs effacées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('status', 12);
            $table->boolean('dry_run')->default(false);
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->jsonb('counts')->nullable();
            $table->text('error')->nullable();

            $table->index(['status', 'dry_run', 'started_at']);
        });

        DB::statement("ALTER TABLE retention_runs ADD CONSTRAINT retention_runs_status_check CHECK (status IN ('running', 'succeeded', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_runs');
    }
};
