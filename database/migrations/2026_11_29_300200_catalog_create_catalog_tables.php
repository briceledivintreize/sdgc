<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module Catalog — postes, catégories, produits, options, disponibilités, version
| (cahier §6, §14.3 ; docs/07-catalogue.md R44 à R65).
| Montants en entiers (unité mineure). Textes traduisibles en JSONB {"fr": "...", "en": "..."}.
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

        Schema::create('preparation_stations', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->string('name', 60);
            $table->string('station_type', 20);
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('active');
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->unique(['establishment_id', 'id']);
        });
        DB::statement("ALTER TABLE preparation_stations ADD CONSTRAINT preparation_stations_type_valid CHECK (station_type IN ('kitchen', 'bar', 'pastry', 'pickup', 'other'))");
        DB::statement("ALTER TABLE preparation_stations ADD CONSTRAINT preparation_stations_status_valid CHECK (status IN ('active', 'inactive'))");
        DB::statement("ALTER TABLE preparation_stations ADD CONSTRAINT preparation_stations_default_active CHECK (NOT is_default OR status = 'active')");
        DB::statement('CREATE UNIQUE INDEX preparation_stations_one_default ON preparation_stations (establishment_id) WHERE is_default');
        DB::statement('CREATE UNIQUE INDEX preparation_stations_name_unique ON preparation_stations (establishment_id, lower(name))');

        Schema::create('categories', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->uuid('parent_id')->nullable();
            $table->jsonb('name');
            $table->jsonb('description')->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_status', 20)->default('none');
            $table->integer('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['establishment_id', 'id']);
            $table->index(['establishment_id', 'parent_id', 'sort_order']);
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->foreign(['establishment_id', 'parent_id'])
                ->references(['establishment_id', 'id'])->on('categories')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_status_valid CHECK (status IN ('active', 'hidden'))");
        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_image_status_valid CHECK (image_status IN ('none', 'processing', 'ready', 'failed'))");

        Schema::create('products', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->uuid('category_id');
            $table->jsonb('name');
            $table->jsonb('description')->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_status', 20)->default('none');
            $table->string('sku', 64)->nullable();
            $table->bigInteger('base_price');
            $table->char('currency', 3);
            $table->string('availability_status', 20)->default('hidden');
            $table->smallInteger('preparation_time_minutes')->nullable();
            $table->uuid('preparation_station_id')->nullable();
            $table->uuid('tax_rule_id')->nullable();
            $table->integer('sort_order')->default(0);
            $table->smallInteger('max_quantity_per_order')->nullable();
            $table->jsonb('allergens')->default('[]');
            $table->jsonb('tags')->default('[]');
            $table->timestampsTz();
            $table->foreign(['establishment_id', 'category_id'])
                ->references(['establishment_id', 'id'])->on('categories')->restrictOnDelete();
            $table->foreign(['establishment_id', 'preparation_station_id'])
                ->references(['establishment_id', 'id'])->on('preparation_stations')->restrictOnDelete();
            $table->foreign(['establishment_id', 'tax_rule_id'])
                ->references(['establishment_id', 'id'])->on('tax_rules')->restrictOnDelete();
            $table->unique(['establishment_id', 'id']);
            $table->index(['establishment_id', 'category_id', 'sort_order']);
        });
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_availability_valid CHECK (availability_status IN ('available', 'sold_out', 'hidden'))");
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_image_status_valid CHECK (image_status IN ('none', 'processing', 'ready', 'failed'))");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_valid CHECK (base_price >= 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_prep_time_valid CHECK (preparation_time_minutes IS NULL OR preparation_time_minutes BETWEEN 0 AND 600)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_max_qty_valid CHECK (max_quantity_per_order IS NULL OR max_quantity_per_order BETWEEN 1 AND 999)');
        DB::statement('CREATE UNIQUE INDEX products_sku_unique ON products (establishment_id, sku) WHERE sku IS NOT NULL');

        Schema::create('product_availability_windows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('establishment_id');
            $table->uuid('product_id');
            $table->smallInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->foreign(['establishment_id', 'product_id'])
                ->references(['establishment_id', 'id'])->on('products')->cascadeOnDelete();
            $table->index('product_id');
        });
        DB::statement('ALTER TABLE product_availability_windows ADD CONSTRAINT product_windows_weekday_valid CHECK (weekday BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE product_availability_windows ADD CONSTRAINT product_windows_not_empty CHECK (starts_at <> ends_at)');

        Schema::create('product_area_restrictions', function (Blueprint $table) {
            $table->uuid('establishment_id');
            $table->uuid('product_id');
            $table->uuid('area_id');
            $table->primary(['product_id', 'area_id']);
            $table->foreign(['establishment_id', 'product_id'])
                ->references(['establishment_id', 'id'])->on('products')->cascadeOnDelete();
            $table->foreign(['establishment_id', 'area_id'])
                ->references(['establishment_id', 'id'])->on('areas')->cascadeOnDelete();
        });

        Schema::create('product_option_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('establishment_id');
            $table->uuid('product_id');
            $table->jsonb('name');
            $table->string('selection_type', 10);
            $table->boolean('is_required')->default(false);
            $table->smallInteger('min_selections')->default(0);
            $table->smallInteger('max_selections')->default(1);
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->foreign(['establishment_id', 'product_id'])
                ->references(['establishment_id', 'id'])->on('products')->cascadeOnDelete();
            $table->unique(['establishment_id', 'id']);
            $table->index(['product_id', 'sort_order']);
        });
        DB::statement("ALTER TABLE product_option_groups ADD CONSTRAINT option_groups_selection_valid CHECK (selection_type IN ('single', 'multiple'))");
        DB::statement('ALTER TABLE product_option_groups ADD CONSTRAINT option_groups_bounds_valid CHECK (min_selections >= 0 AND max_selections >= 1 AND min_selections <= max_selections)');
        DB::statement("ALTER TABLE product_option_groups ADD CONSTRAINT option_groups_single_max CHECK (selection_type <> 'single' OR max_selections = 1)");
        DB::statement('ALTER TABLE product_option_groups ADD CONSTRAINT option_groups_required_min CHECK (NOT is_required OR min_selections >= 1)');

        Schema::create('product_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('establishment_id');
            $table->uuid('option_group_id');
            $table->jsonb('name');
            $table->bigInteger('price_delta')->default(0);
            $table->string('availability_status', 20)->default('available');
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->foreign(['establishment_id', 'option_group_id'])
                ->references(['establishment_id', 'id'])->on('product_option_groups')->cascadeOnDelete();
            $table->index(['option_group_id', 'sort_order']);
        });
        DB::statement('ALTER TABLE product_options ADD CONSTRAINT product_options_delta_valid CHECK (price_delta >= 0)');
        DB::statement("ALTER TABLE product_options ADD CONSTRAINT product_options_availability_valid CHECK (availability_status IN ('available', 'sold_out'))");

        // R64 : version du catalogue, incrémentée à chaque modification du menu.
        Schema::create('catalog_versions', function (Blueprint $table) {
            $table->uuid('establishment_id')->primary();
            $table->uuid('organization_id');
            $table->bigInteger('version')->default(0);
            $table->timestampTz('updated_at');
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_versions');
        Schema::dropIfExists('product_options');
        Schema::dropIfExists('product_option_groups');
        Schema::dropIfExists('product_area_restrictions');
        Schema::dropIfExists('product_availability_windows');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('preparation_stations');
    }
};
