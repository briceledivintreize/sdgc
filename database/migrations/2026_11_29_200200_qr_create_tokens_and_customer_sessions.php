<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module QrAccess — jetons QR et sessions client
| (cahier §4.1, §4.5, §14.2, §14.5 ; docs/06-salle-tables-qr.md, règles R32 à R43).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('table_qr_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('table_id');
            $table->string('kind', 20);
            $table->char('public_token_hash', 64)->unique();
            // Chiffré avec APP_KEY : permet de retélécharger le QR sans stocker le secret en clair (R32).
            $table->text('token_encrypted');
            $table->integer('token_version');
            $table->string('status', 20)->default('active');
            $table->foreignUuid('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('generated_at');
            $table->timestampTz('printed_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->foreign(['establishment_id', 'table_id'])
                ->references(['establishment_id', 'id'])->on('service_tables')->restrictOnDelete();
            $table->unique(['establishment_id', 'id']);
            $table->unique(['table_id', 'kind', 'token_version']);
            $table->index(['establishment_id', 'table_id']);
        });
        DB::statement("ALTER TABLE table_qr_tokens ADD CONSTRAINT table_qr_tokens_kind_valid CHECK (kind IN ('production', 'test'))");
        DB::statement("ALTER TABLE table_qr_tokens ADD CONSTRAINT table_qr_tokens_status_valid CHECK (status IN ('active', 'revoked'))");
        // R33 : au plus un jeton actif de chaque type par table, garanti par la base.
        DB::statement("CREATE UNIQUE INDEX table_qr_tokens_one_active ON table_qr_tokens (table_id, kind) WHERE status = 'active'");

        Schema::create('customer_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('table_id');
            $table->uuid('qr_token_id');
            $table->uuid('table_session_id')->nullable();
            $table->char('public_session_token_hash', 64)->unique();
            $table->boolean('is_test')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestampTz('expires_at');
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('end_reason', 30)->nullable();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->foreign(['establishment_id', 'table_id'])
                ->references(['establishment_id', 'id'])->on('service_tables')->restrictOnDelete();
            $table->foreign(['establishment_id', 'qr_token_id'])
                ->references(['establishment_id', 'id'])->on('table_qr_tokens')->restrictOnDelete();
            $table->foreign(['establishment_id', 'table_session_id'])
                ->references(['establishment_id', 'id'])->on('table_sessions')->restrictOnDelete();
            $table->index(['table_id', 'status']);
            $table->index(['qr_token_id', 'status']);
        });
        DB::statement("ALTER TABLE customer_sessions ADD CONSTRAINT customer_sessions_status_valid CHECK (status IN ('active', 'ended'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_sessions');
        Schema::dropIfExists('table_qr_tokens');
    }
};
