<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Modules Tenancy + Establishments (cahier §2.1, §14.1, §13.4).
| Hiérarchie : organisation → établissement. Les adhésions sont distinctes des rôles
| (docs/05-roles-permissions.md §1).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('slug', 80)->unique();
            $table->foreignUuid('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE organizations ADD CONSTRAINT organizations_status_valid CHECK (status IN ('active', 'suspended'))");

        Schema::create('organization_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['organization_id', 'user_id']);
            $table->index('user_id');
        });
        DB::statement("ALTER TABLE organization_members ADD CONSTRAINT organization_members_status_valid CHECK (status IN ('active', 'disabled'))");

        Schema::create('establishments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('slug', 80)->unique();
            $table->string('type', 30);
            $table->text('address')->nullable();
            $table->string('timezone', 64);
            $table->char('currency', 3);
            $table->string('locale', 5)->default('fr');
            $table->string('phone', 16)->nullable();
            $table->string('status', 20)->default('active');
            $table->string('order_acceptance_status', 20)->default('paused');
            $table->jsonb('settings')->default('{}');
            $table->timestampsTz();
            // Cible des clés étrangères composites : garantit qu'un enfant pointe vers un
            // établissement de la MÊME organisation (docs/01-architecture.md §4).
            $table->unique(['organization_id', 'id']);
        });
        DB::statement("ALTER TABLE establishments ADD CONSTRAINT establishments_type_valid CHECK (type IN ('restaurant', 'bar', 'lounge', 'nightclub', 'fast_food', 'hotel', 'cafe', 'event', 'other'))");
        DB::statement("ALTER TABLE establishments ADD CONSTRAINT establishments_status_valid CHECK (status IN ('active', 'suspended', 'archived'))");
        DB::statement("ALTER TABLE establishments ADD CONSTRAINT establishments_order_acceptance_valid CHECK (order_acceptance_status IN ('open', 'paused'))");
        DB::statement("ALTER TABLE establishments ADD CONSTRAINT establishments_currency_format CHECK (currency ~ '^[A-Z]{3}$')");

        Schema::create('establishment_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['establishment_id', 'user_id']);
            $table->index('user_id');
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE establishment_members ADD CONSTRAINT establishment_members_status_valid CHECK (status IN ('active', 'disabled'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('establishment_members');
        Schema::dropIfExists('establishments');
        Schema::dropIfExists('organization_members');
        Schema::dropIfExists('organizations');
    }
};
