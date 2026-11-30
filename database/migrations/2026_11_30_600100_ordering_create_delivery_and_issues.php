<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module Ordering, Phase 6 — affectations de livraison et signalements
| (cahier §7.5, §14.4 ; docs/10-salle-livraison.md R111 à R118).
*/
return new class extends Migration
{
    public function up(): void
    {
        $tenant = function (Blueprint $table): void {
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
        };

        Schema::create('delivery_assignments', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->uuid('order_id');
            $table->foreignUuid('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('assigned');
            $table->timestampTz('assigned_at');
            $table->timestampTz('picked_up_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['establishment_id', 'order_id'])
                ->references(['establishment_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->index(['establishment_id', 'assigned_user_id', 'status']);
            $table->index('order_id');
        });
        DB::statement("ALTER TABLE delivery_assignments ADD CONSTRAINT delivery_assignments_status_valid CHECK (status IN ('assigned', 'picked_up', 'delivered', 'released'))");
        // R111 : au plus une affectation active par commande.
        DB::statement("CREATE UNIQUE INDEX delivery_assignments_one_active ON delivery_assignments (order_id) WHERE status IN ('assigned', 'picked_up')");

        Schema::create('order_issues', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->uuid('order_id');
            $table->uuid('order_item_id')->nullable();
            $table->string('kind', 20);
            $table->string('note', 200)->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignUuid('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution_note', 200)->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['establishment_id', 'order_id'])
                ->references(['establishment_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->foreign(['establishment_id', 'order_item_id'])
                ->references(['establishment_id', 'id'])->on('order_items')->cascadeOnDelete();
            $table->index(['establishment_id', 'status']);
            $table->index('order_id');
        });
        DB::statement("ALTER TABLE order_issues ADD CONSTRAINT order_issues_kind_valid CHECK (kind IN ('missing', 'wrong', 'other'))");
        DB::statement("ALTER TABLE order_issues ADD CONSTRAINT order_issues_status_valid CHECK (status IN ('open', 'resolved'))");

        // Fil de la commande (R108) : livraison et signalements.
        DB::statement('ALTER TABLE order_status_history DROP CONSTRAINT order_history_kind_valid');
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT order_history_kind_valid CHECK (kind IN ('status_changed', 'priority_changed', 'late_warning', 'late_alert', 'delivery_assigned', 'picked_up', 'items_delivered', 'issue_reported', 'issue_resolved'))");

        // Écran Service : lignes prêtes à servir.
        DB::statement("CREATE INDEX order_items_ready_to_serve ON order_items (establishment_id, order_id) WHERE status = 'ready'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS order_items_ready_to_serve');
        DB::statement('ALTER TABLE order_status_history DROP CONSTRAINT order_history_kind_valid');
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT order_history_kind_valid CHECK (kind IN ('status_changed', 'priority_changed', 'late_warning', 'late_alert'))");
        Schema::dropIfExists('order_issues');
        Schema::dropIfExists('delivery_assignments');
    }
};
