<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module FloorManagement, Phase 6 — demandes des clients : appeler un serveur,
| demander l'addition (décision D5 ; cahier §4.2, §15.2 ; docs/10 R119 à R123).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('table_id');
            $table->uuid('table_session_id')->nullable();
            $table->uuid('customer_session_id')->nullable();
            $table->string('type', 20);
            $table->string('note', 200)->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignUuid('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->foreign(['establishment_id', 'table_id'])
                ->references(['establishment_id', 'id'])->on('service_tables')->restrictOnDelete();
            $table->index(['establishment_id', 'status', 'created_at']);
            $table->index(['establishment_id', 'table_id', 'status']);
        });
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_type_valid CHECK (type IN ('call_waiter', 'bill'))");
        DB::statement("ALTER TABLE service_requests ADD CONSTRAINT service_requests_status_valid CHECK (status IN ('open', 'acknowledged', 'resolved', 'cancelled'))");
        DB::statement('ALTER TABLE service_requests ADD CONSTRAINT service_requests_table_session_fk FOREIGN KEY (establishment_id, table_session_id) REFERENCES table_sessions (establishment_id, id) ON DELETE SET NULL (table_session_id)');
        DB::statement('ALTER TABLE service_requests ADD CONSTRAINT service_requests_customer_session_fk FOREIGN KEY (establishment_id, customer_session_id) REFERENCES customer_sessions (establishment_id, id) ON DELETE SET NULL (customer_session_id)');
        // R120 : une seule demande en cours par type et par session client, même en cas d'appuis simultanés.
        DB::statement("CREATE UNIQUE INDEX service_requests_one_pending ON service_requests (customer_session_id, type) WHERE status IN ('open', 'acknowledged')");
    }

    public function down(): void
    {
        Schema::dropIfExists('service_requests');
    }
};
