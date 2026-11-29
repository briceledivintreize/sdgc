<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module IdentityAccess — rôles, permissions, attributions, invitations
| (cahier §11.2, §14.1 ; docs/05-roles-permissions.md).
*/
return new class extends Migration
{
    public function up(): void
    {
        // Catalogue synchronisé depuis l'enum Permission (sgdc:sync-permissions).
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->string('scope', 20);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE permissions ADD CONSTRAINT permissions_scope_valid CHECK (scope IN ('organization', 'establishment'))");

        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // NULL = rôle système ; sinon rôle personnalisé de cet établissement.
            $table->uuid('organization_id')->nullable();
            $table->uuid('establishment_id')->nullable();
            $table->string('key', 64);
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->string('scope', 20);
            $table->boolean('is_system')->default(false);
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->cascadeOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX roles_key_unique ON roles (establishment_id, key) NULLS NOT DISTINCT');
        DB::statement("ALTER TABLE roles ADD CONSTRAINT roles_scope_valid CHECK (scope IN ('organization', 'establishment'))");
        DB::statement('ALTER TABLE roles ADD CONSTRAINT roles_system_xor_custom CHECK ((is_system AND establishment_id IS NULL AND organization_id IS NULL) OR (NOT is_system AND establishment_id IS NOT NULL AND organization_id IS NOT NULL))');
        DB::statement("ALTER TABLE roles ADD CONSTRAINT roles_custom_scope CHECK (is_system OR scope = 'establishment')");

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignUuid('role_id')->constrained()->cascadeOnDelete();
            $table->string('permission_key', 64);
            $table->foreign('permission_key')->references('key')->on('permissions')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_key']);
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            // NULL = attribution de portée organisation.
            $table->uuid('establishment_id')->nullable();
            $table->foreignUuid('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->cascadeOnDelete();
            $table->index(['user_id', 'organization_id']);
            $table->index('establishment_id');
        });
        DB::statement('CREATE UNIQUE INDEX user_roles_unique ON user_roles (user_id, role_id, organization_id, establishment_id) NULLS NOT DISTINCT');

        Schema::create('invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->string('email')->nullable();
            $table->string('phone', 16)->nullable();
            $table->foreignUuid('role_id')->constrained()->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->foreignUuid('invited_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->foreignUuid('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->cascadeOnDelete();
            $table->index(['establishment_id', 'accepted_at', 'revoked_at']);
        });
        DB::statement('ALTER TABLE invitations ADD CONSTRAINT invitations_target_required CHECK (email IS NOT NULL OR phone IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
