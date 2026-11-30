<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module Ordering, Phase 5 — tickets de préparation, fil de la commande, retards
| (cahier §7.2 à §7.4, §7.6, §14.4 ; docs/09-operations-temps-reel.md R86 à R108).
*/
return new class extends Migration
{
    public function up(): void
    {
        // Un ticket par poste et par commande, créé à l'acceptation (R86, scénario 3).
        Schema::create('preparation_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('order_id');
            $table->uuid('preparation_station_id')->nullable();
            // Copie du nom : le ticket reste lisible si le poste est supprimé plus tard.
            $table->string('station_name_snapshot', 80);
            $table->string('status', 20)->default('pending');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->foreign(['establishment_id', 'order_id'])
                ->references(['establishment_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->unique(['establishment_id', 'id']);
            $table->index(['establishment_id', 'preparation_station_id', 'status']);
            $table->index(['order_id']);
        });
        DB::statement("ALTER TABLE preparation_tickets ADD CONSTRAINT preparation_tickets_status_valid CHECK (status IN ('pending', 'in_preparation', 'ready', 'cancelled'))");
        DB::statement('ALTER TABLE preparation_tickets ADD CONSTRAINT preparation_tickets_station_fk FOREIGN KEY (establishment_id, preparation_station_id) REFERENCES preparation_stations (establishment_id, id) ON DELETE SET NULL (preparation_station_id)');
        // Deux acceptations simultanées ne créent jamais deux tickets pour le même poste (R92).
        DB::statement('CREATE UNIQUE INDEX preparation_tickets_order_station_unique ON preparation_tickets (order_id, preparation_station_id) WHERE preparation_station_id IS NOT NULL');

        Schema::table('order_items', function (Blueprint $table) {
            $table->uuid('preparation_ticket_id')->nullable()->after('preparation_station_id');
            $table->timestampTz('started_at')->nullable()->after('status');
            $table->timestampTz('ready_at')->nullable()->after('started_at');
            $table->index('preparation_ticket_id');
        });
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_ticket_fk FOREIGN KEY (establishment_id, preparation_ticket_id) REFERENCES preparation_tickets (establishment_id, id) ON DELETE SET NULL (preparation_ticket_id)');

        Schema::table('orders', function (Blueprint $table) {
            // R105 : chaque seuil de retard n'est signalé qu'une fois.
            $table->timestampTz('late_warned_at')->nullable()->after('cancelled_at');
            $table->timestampTz('late_alerted_at')->nullable()->after('late_warned_at');
        });
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_priority_valid CHECK (priority IN (0, 1))');
        // Tâche des retards : commandes non prêtes, par date de réception.
        DB::statement("CREATE INDEX orders_late_candidates ON orders (submitted_at) WHERE status IN ('submitted', 'accepted', 'on_hold', 'in_preparation', 'partially_ready') AND late_alerted_at IS NULL");

        // R108 : l'historique des statuts devient le fil de la commande.
        Schema::table('order_status_history', function (Blueprint $table) {
            $table->string('kind', 30)->default('status_changed')->after('order_id');
            $table->jsonb('details')->nullable()->after('reason');
        });
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT order_history_kind_valid CHECK (kind IN ('status_changed', 'priority_changed', 'late_warning', 'late_alert'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE order_status_history DROP CONSTRAINT IF EXISTS order_history_kind_valid');
        Schema::table('order_status_history', function (Blueprint $table) {
            $table->dropColumn(['kind', 'details']);
        });
        DB::statement('DROP INDEX IF EXISTS orders_late_candidates');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_priority_valid');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['late_warned_at', 'late_alerted_at']);
        });
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT IF EXISTS order_items_ticket_fk');
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex(['preparation_ticket_id']);
            $table->dropColumn(['preparation_ticket_id', 'started_at', 'ready_at']);
        });
        Schema::dropIfExists('preparation_tickets');
    }
};
