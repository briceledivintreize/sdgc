<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module Ordering — commandes, lignes, historique, numérotation, journal d'événements
| (cahier §7, §12.4, §14.4, §14.8 ; docs/08-commandes.md R71 à R84).
| Montants en entiers (unité mineure).
*/
return new class extends Migration
{
    public function up(): void
    {
        // Cible des clés étrangères composites vers les sessions client.
        DB::statement('ALTER TABLE customer_sessions ADD CONSTRAINT customer_sessions_tenant_unique UNIQUE (establishment_id, id)');

        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('table_session_id');
            $table->uuid('table_id');
            $table->uuid('customer_session_id')->nullable();
            $table->integer('order_number');
            $table->date('business_date');
            $table->char('public_tracking_token_hash', 64)->unique();
            // Chiffré (APP_KEY) : un renvoi idempotent redonne le lien de suivi au client (R75, R83).
            $table->text('tracking_token_encrypted');
            $table->uuid('idempotency_key');
            $table->char('request_fingerprint', 64);
            $table->string('source', 20)->default('qr');
            $table->string('status', 30)->default('submitted');
            $table->smallInteger('priority')->default(0);
            $table->bigInteger('subtotal');
            $table->bigInteger('discount_total')->default(0);
            $table->bigInteger('tax_total');
            $table->bigInteger('fees_total')->default(0);
            $table->bigInteger('total');
            $table->char('currency', 3);
            $table->boolean('prices_include_tax');
            $table->string('customer_name', 80)->nullable();
            $table->string('customer_phone', 16)->nullable();
            $table->string('customer_note', 300)->nullable();
            $table->bigInteger('catalog_version');
            $table->integer('version')->default(1);
            $table->boolean('is_test')->default(false);
            $table->timestampTz('submitted_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->foreign(['establishment_id', 'table_session_id'])
                ->references(['establishment_id', 'id'])->on('table_sessions')->restrictOnDelete();
            $table->foreign(['establishment_id', 'table_id'])
                ->references(['establishment_id', 'id'])->on('service_tables')->restrictOnDelete();
            $table->unique(['establishment_id', 'id']);
            // R75 : une clé d'idempotence ne crée qu'une commande.
            $table->unique(['establishment_id', 'idempotency_key']);
            // R76 : numéro unique par établissement et journée d'exploitation.
            $table->unique(['establishment_id', 'business_date', 'order_number']);
            $table->index(['establishment_id', 'status', 'submitted_at']);
            $table->index(['establishment_id', 'submitted_at']);
            $table->index('customer_session_id');
            $table->index('table_session_id');
        });
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_valid CHECK (status IN ('submitted', 'accepted', 'rejected', 'cancelled', 'on_hold', 'in_preparation', 'partially_ready', 'ready', 'out_for_delivery', 'partially_delivered', 'delivered', 'closed'))");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_valid CHECK (subtotal >= 0 AND tax_total >= 0 AND discount_total >= 0 AND fees_total >= 0 AND total >= 0)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_number_valid CHECK (order_number >= 1)');
        // Session client : rattachement sans suppression en cascade (historique conservé).
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_customer_session_fk FOREIGN KEY (establishment_id, customer_session_id) REFERENCES customer_sessions (establishment_id, id) ON DELETE SET NULL (customer_session_id)');

        Schema::create('order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('establishment_id');
            $table->uuid('order_id');
            $table->uuid('product_id')->nullable();
            $table->jsonb('product_name_snapshot');
            $table->integer('quantity');
            $table->bigInteger('unit_price_snapshot');
            $table->jsonb('options_snapshot')->default('[]');
            $table->string('note', 200)->nullable();
            $table->bigInteger('line_total');
            $table->integer('tax_rate_basis_points');
            $table->bigInteger('line_tax');
            $table->uuid('preparation_station_id')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestampTz('delivered_at')->nullable();
            $table->string('cancelled_reason', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->foreign(['establishment_id', 'order_id'])
                ->references(['establishment_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->unique(['establishment_id', 'id']);
            $table->index(['order_id', 'sort_order']);
            $table->index(['establishment_id', 'preparation_station_id', 'status']);
        });
        DB::statement("ALTER TABLE order_items ADD CONSTRAINT order_items_status_valid CHECK (status IN ('pending', 'in_preparation', 'ready', 'delivered', 'cancelled'))");
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_valid CHECK (quantity BETWEEN 1 AND 999)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_amounts_valid CHECK (unit_price_snapshot >= 0 AND line_total >= 0 AND line_tax >= 0)');
        // Copie figée (R74) : supprimer le produit ou le poste ne touche pas aux commandes.
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_product_fk FOREIGN KEY (establishment_id, product_id) REFERENCES products (establishment_id, id) ON DELETE SET NULL (product_id)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_station_fk FOREIGN KEY (establishment_id, preparation_station_id) REFERENCES preparation_stations (establishment_id, id) ON DELETE SET NULL (preparation_station_id)');

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('establishment_id');
            $table->uuid('order_id');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('actor_type', 20);
            $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestampTz('created_at');
            $table->foreign(['establishment_id', 'order_id'])
                ->references(['establishment_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->index(['order_id', 'created_at']);
        });
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT order_history_actor_valid CHECK (actor_type IN ('customer', 'staff', 'system'))");

        Schema::create('order_number_counters', function (Blueprint $table) {
            $table->uuid('establishment_id');
            $table->date('business_date');
            $table->integer('last_value');
            $table->primary(['establishment_id', 'business_date']);
            $table->foreign('establishment_id')->references('id')->on('establishments')->cascadeOnDelete();
        });

        // Journal d'événements métier (cahier §14.8) : historique fiable, puis file de synchronisation Edge.
        Schema::create('sync_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('origin_node_id');
            $table->string('aggregate_type', 40);
            $table->uuid('aggregate_id');
            $table->string('event_type', 60);
            $table->jsonb('payload');
            $table->timestampTz('occurred_at');
            $table->timestampTz('received_at')->nullable();
            $table->string('sync_status', 20)->default('local_only');
            $table->string('idempotency_key', 120)->unique();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->index(['establishment_id', 'occurred_at']);
            $table->index(['aggregate_type', 'aggregate_id']);
        });
        DB::statement("ALTER TABLE sync_events ADD CONSTRAINT sync_events_status_valid CHECK (sync_status IN ('local_only', 'pending', 'synced', 'conflict'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_events');
        Schema::dropIfExists('order_number_counters');
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        DB::statement('ALTER TABLE customer_sessions DROP CONSTRAINT IF EXISTS customer_sessions_tenant_unique');
    }
};
