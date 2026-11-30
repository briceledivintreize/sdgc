<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module Messaging, Phase 9 — chat lié à une commande (cahier §8.3, §14.5 ;
| docs/13-chat-stocks-analytics.md R157 à R163).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->uuid('order_id');
            $table->uuid('customer_session_id')->nullable();
            $table->uuid('table_id');
            $table->string('status', 20)->default('open');
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampTz('last_message_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->foreign(['establishment_id', 'order_id'])
                ->references(['establishment_id', 'id'])->on('orders')->cascadeOnDelete();
            $table->unique(['establishment_id', 'id']);
            // R157 : une conversation par commande.
            $table->unique('order_id');
            $table->index(['establishment_id', 'status', 'last_message_at']);
        });
        DB::statement("ALTER TABLE conversations ADD CONSTRAINT conversations_status_valid CHECK (status IN ('open', 'closed'))");

        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('establishment_id');
            $table->uuid('conversation_id');
            $table->string('sender_type', 20);
            $table->foreignUuid('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('body', 500);
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at');
            $table->foreign(['establishment_id', 'conversation_id'])
                ->references(['establishment_id', 'id'])->on('conversations')->cascadeOnDelete();
            $table->index(['conversation_id', 'created_at']);
        });
        DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_sender_valid CHECK (sender_type IN ('customer', 'staff'))");
        DB::statement('ALTER TABLE messages ADD CONSTRAINT messages_body_valid CHECK (char_length(body) BETWEEN 1 AND 500)');
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
