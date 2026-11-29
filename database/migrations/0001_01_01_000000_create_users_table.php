<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module IdentityAccess — comptes du personnel (cahier §14.1).
| Identifiant UUIDv7 (docs/01-architecture.md §4). Connexion par e-mail OU
| téléphone (règles R1, R2 de docs/05-roles-permissions.md).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('email')->nullable()->unique();
            $table->string('phone', 16)->nullable()->unique();
            $table->timestampTz('email_verified_at')->nullable();
            $table->string('password');
            $table->string('status', 20)->default('active');
            $table->string('locale', 5)->default('fr');
            $table->timestampTz('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_identifier_required CHECK (email IS NOT NULL OR phone IS NOT NULL)');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_valid CHECK (status IN ('active', 'disabled'))");
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_lowercase CHECK (email = lower(email))');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_phone_e164 CHECK (phone ~ '^\\+[0-9]{8,15}$')");

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
