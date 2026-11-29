<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module FloorManagement — zones, tables, sessions de table
| (cahier §5, §14.2 ; docs/06-salle-tables-qr.md, règles R20 à R31).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->unique(['establishment_id', 'id']);
            $table->index(['establishment_id', 'sort_order']);
        });
        DB::statement('CREATE UNIQUE INDEX areas_name_unique ON areas (establishment_id, lower(name))');
        DB::statement("ALTER TABLE areas ADD CONSTRAINT areas_status_valid CHECK (status IN ('active', 'inactive'))");

        Schema::create('service_tables', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('area_id');
            $table->string('display_name', 40);
            $table->string('table_type', 20)->default('table');
            $table->smallInteger('capacity')->default(4);
            $table->string('status', 20)->default('available');
            $table->text('notes')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            // Une table ne peut appartenir qu'à une zone du MÊME établissement.
            $table->foreign(['establishment_id', 'area_id'])
                ->references(['establishment_id', 'id'])->on('areas')->restrictOnDelete();
            $table->unique(['establishment_id', 'id']);
            $table->index(['establishment_id', 'area_id', 'sort_order']);
        });
        DB::statement('CREATE UNIQUE INDEX service_tables_name_unique ON service_tables (establishment_id, lower(display_name))');
        DB::statement("ALTER TABLE service_tables ADD CONSTRAINT service_tables_type_valid CHECK (table_type IN ('table', 'counter', 'booth', 'seat', 'cabin', 'private_room'))");
        DB::statement("ALTER TABLE service_tables ADD CONSTRAINT service_tables_status_valid CHECK (status IN ('available', 'occupied', 'reserved', 'cleaning', 'out_of_service'))");
        DB::statement('ALTER TABLE service_tables ADD CONSTRAINT service_tables_capacity_valid CHECK (capacity BETWEEN 1 AND 100)');

        Schema::create('table_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('table_id');
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->smallInteger('guest_count')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestampTz('opened_at');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->foreign(['establishment_id', 'table_id'])
                ->references(['establishment_id', 'id'])->on('service_tables')->restrictOnDelete();
            $table->unique(['establishment_id', 'id']);
            $table->index(['table_id', 'status']);
            $table->index(['establishment_id', 'opened_at']);
        });
        DB::statement("ALTER TABLE table_sessions ADD CONSTRAINT table_sessions_status_valid CHECK (status IN ('open', 'closed'))");
        DB::statement("ALTER TABLE table_sessions ADD CONSTRAINT table_sessions_closed_consistent CHECK ((status = 'open' AND closed_at IS NULL) OR (status = 'closed' AND closed_at IS NOT NULL))");
        DB::statement('ALTER TABLE table_sessions ADD CONSTRAINT table_sessions_guests_valid CHECK (guest_count IS NULL OR guest_count BETWEEN 1 AND 500)');
    }

    public function down(): void
    {
        Schema::dropIfExists('table_sessions');
        Schema::dropIfExists('service_tables');
        Schema::dropIfExists('areas');
    }
};
