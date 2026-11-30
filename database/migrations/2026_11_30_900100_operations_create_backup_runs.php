<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Journal des sauvegardes et des restaurations de contrôle (docs/14 R176).
 * Table de plateforme : aucune donnée d'établissement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 10);
            $table->string('status', 12);
            $table->string('backup_id', 40)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->jsonb('details')->nullable();
            $table->text('error')->nullable();

            $table->index(['kind', 'status', 'started_at']);
            $table->index('backup_id');
        });

        DB::statement("ALTER TABLE backup_runs ADD CONSTRAINT backup_runs_kind_check CHECK (kind IN ('backup', 'verify'))");
        DB::statement("ALTER TABLE backup_runs ADD CONSTRAINT backup_runs_status_check CHECK (status IN ('running', 'succeeded', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_runs');
    }
};
