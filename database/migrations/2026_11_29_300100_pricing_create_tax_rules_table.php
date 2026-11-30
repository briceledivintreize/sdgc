<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module PricingTaxes — règles de taxe (cahier §9.1 ; docs/07-catalogue.md R58 à R61).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->string('name', 80);
            // Points de base : 19,25 % = 1925.
            $table->integer('rate_basis_points');
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->unique(['establishment_id', 'id']);
        });
        DB::statement('ALTER TABLE tax_rules ADD CONSTRAINT tax_rules_rate_valid CHECK (rate_basis_points BETWEEN 0 AND 10000)');
        DB::statement("ALTER TABLE tax_rules ADD CONSTRAINT tax_rules_status_valid CHECK (status IN ('active', 'inactive'))");
        DB::statement('ALTER TABLE tax_rules ADD CONSTRAINT tax_rules_default_active CHECK (NOT is_default OR status = \'active\')');
        DB::statement('CREATE UNIQUE INDEX tax_rules_one_default ON tax_rules (establishment_id) WHERE is_default');
        DB::statement('CREATE UNIQUE INDEX tax_rules_name_unique ON tax_rules (establishment_id, lower(name))');
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rules');
    }
};
