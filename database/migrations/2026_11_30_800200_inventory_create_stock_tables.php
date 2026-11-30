<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module Inventory, Phase 9 — stocks et alertes de seuil (cahier §10, §14.7, §3.2 V1.1 ;
| docs/13-chat-stocks-analytics.md R164 à R168). Quantités en millièmes d'unité (entiers).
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

        Schema::create('stock_items', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->string('name', 80);
            $table->string('unit', 10);
            $table->bigInteger('quantity_milli')->default(0);
            $table->bigInteger('threshold_milli')->nullable();
            $table->uuid('product_id')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampTz('alerted_at')->nullable();
            $table->timestampsTz();
            $table->unique(['establishment_id', 'id']);
            $table->index(['establishment_id', 'status']);
        });
        DB::statement("ALTER TABLE stock_items ADD CONSTRAINT stock_items_unit_valid CHECK (unit IN ('piece', 'g', 'kg', 'ml', 'l'))");
        DB::statement("ALTER TABLE stock_items ADD CONSTRAINT stock_items_status_valid CHECK (status IN ('active', 'archived'))");
        DB::statement('ALTER TABLE stock_items ADD CONSTRAINT stock_items_quantities_valid CHECK (quantity_milli >= 0 AND (threshold_milli IS NULL OR threshold_milli >= 0))');
        DB::statement('CREATE UNIQUE INDEX stock_items_name_unique ON stock_items (establishment_id, lower(name))');
        DB::statement('ALTER TABLE stock_items ADD CONSTRAINT stock_items_product_fk FOREIGN KEY (establishment_id, product_id) REFERENCES products (establishment_id, id) ON DELETE SET NULL (product_id)');

        Schema::create('stock_counts', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->string('note', 255)->nullable();
            $table->foreignUuid('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['establishment_id', 'id']);
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->uuid('establishment_id');
            $table->uuid('stock_count_id');
            $table->uuid('stock_item_id');
            $table->bigInteger('expected_milli');
            $table->bigInteger('counted_milli');
            $table->primary(['stock_count_id', 'stock_item_id']);
            $table->foreign(['establishment_id', 'stock_count_id'])
                ->references(['establishment_id', 'id'])->on('stock_counts')->cascadeOnDelete();
            $table->foreign(['establishment_id', 'stock_item_id'])
                ->references(['establishment_id', 'id'])->on('stock_items')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE stock_count_lines ADD CONSTRAINT stock_count_lines_valid CHECK (expected_milli >= 0 AND counted_milli >= 0)');

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('establishment_id');
            $table->uuid('stock_item_id');
            $table->uuid('stock_count_id')->nullable();
            $table->string('type', 20);
            $table->bigInteger('delta_milli');
            $table->bigInteger('quantity_after_milli');
            $table->string('reason', 255)->nullable();
            $table->string('reference', 120)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->foreign(['establishment_id', 'stock_item_id'])
                ->references(['establishment_id', 'id'])->on('stock_items')->restrictOnDelete();
            $table->foreign(['establishment_id', 'stock_count_id'])
                ->references(['establishment_id', 'id'])->on('stock_counts')->restrictOnDelete();
            $table->index(['stock_item_id', 'created_at']);
            $table->index(['establishment_id', 'created_at']);
        });
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_valid CHECK (type IN ('receipt', 'usage', 'loss', 'adjustment'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_valid CHECK (quantity_after_milli >= 0 AND delta_milli <> 0)');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_loss_reason CHECK (type <> 'loss' OR reason IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('stock_items');
    }
};
