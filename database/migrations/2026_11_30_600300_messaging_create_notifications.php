<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Module Messaging, Phase 6 — notifications dans l'application (cahier §8.1, §14.5 ;
| docs/10-salle-livraison.md R124, R125). Une ligne par destinataire.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->foreignUuid('recipient_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            // Prévu par le §14.5 pour les notifications client ; non utilisé en Phase 6.
            $table->uuid('customer_session_id')->nullable();
            $table->string('type', 40);
            $table->jsonb('payload');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at');
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->index(['establishment_id', 'recipient_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
