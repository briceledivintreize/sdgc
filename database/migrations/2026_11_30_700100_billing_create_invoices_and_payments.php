<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module Billing, Phase 7 — additions, paiements, remboursements (cahier §9, §14.6 ;
| docs/11-finance.md R128 à R138, R143). Montants en entiers (unité mineure).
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

        Schema::create('invoice_number_counters', function (Blueprint $table) {
            $table->uuid('establishment_id');
            $table->smallInteger('year');
            $table->integer('last_value');
            $table->primary(['establishment_id', 'year']);
            $table->foreign('establishment_id')->references('id')->on('establishments')->cascadeOnDelete();
        });

        Schema::create('invoices', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->uuid('table_session_id')->nullable();
            $table->string('mode', 20);
            $table->string('invoice_number', 30);
            $table->string('status', 20)->default('open');
            $table->char('currency', 3);
            // Figés quand l'addition est payée ou annulée (R132) ; recalculés tant qu'elle est ouverte.
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('tax_total')->default(0);
            $table->bigInteger('discount_total')->default(0);
            $table->bigInteger('total')->default(0);
            $table->foreignUuid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('issued_at');
            $table->timestampTz('closed_at')->nullable();
            $table->string('balance_left_reason', 255)->nullable();
            $table->integer('version')->default(1);
            $table->timestampsTz();
            $table->unique(['establishment_id', 'id']);
            $table->unique(['establishment_id', 'invoice_number']);
            $table->index(['establishment_id', 'status']);
            $table->index('table_session_id');
        });
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_mode_valid CHECK (mode IN ('per_order', 'per_table', 'shared'))");
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_status_valid CHECK (status IN ('open', 'paid', 'void'))");
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_amounts_valid CHECK (subtotal >= 0 AND tax_total >= 0 AND discount_total >= 0 AND total >= 0)');
        DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_table_session_fk FOREIGN KEY (establishment_id, table_session_id) REFERENCES table_sessions (establishment_id, id) ON DELETE SET NULL (table_session_id)');
        // R129 : une seule addition ouverte par session de table (modes regroupé et partagé).
        DB::statement("CREATE UNIQUE INDEX invoices_one_open_per_session ON invoices (table_session_id) WHERE status = 'open' AND mode IN ('per_table', 'shared')");

        // E6 : addition regroupée par table. Une commande n'appartient qu'à une addition (R130).
        Schema::create('invoice_orders', function (Blueprint $table) {
            $table->uuid('establishment_id');
            $table->uuid('invoice_id');
            $table->uuid('order_id');
            $table->timestampTz('attached_at');
            $table->primary(['invoice_id', 'order_id']);
            $table->unique('order_id');
            $table->foreign(['establishment_id', 'invoice_id'])
                ->references(['establishment_id', 'id'])->on('invoices')->cascadeOnDelete();
            $table->foreign(['establishment_id', 'order_id'])
                ->references(['establishment_id', 'id'])->on('orders')->restrictOnDelete();
        });

        Schema::create('payments', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->uuid('invoice_id');
            $table->uuid('cash_session_id')->nullable();
            $table->bigInteger('amount');
            $table->bigInteger('tip_amount')->default(0);
            $table->char('currency', 3);
            $table->string('method', 20);
            $table->string('status', 20)->default('confirmed');
            $table->string('reference', 80)->nullable();
            $table->string('payer_label', 60)->nullable();
            // §14.6 : prévus pour les prestataires en ligne, non utilisés (aucun fournisseur, §9.2).
            $table->string('provider', 40)->nullable();
            $table->string('provider_reference', 120)->nullable();
            $table->foreignUuid('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('paid_at');
            $table->uuid('idempotency_key');
            $table->char('request_fingerprint', 64);
            $table->foreignUuid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestampsTz();
            $table->foreign(['establishment_id', 'invoice_id'])
                ->references(['establishment_id', 'id'])->on('invoices')->restrictOnDelete();
            $table->unique(['establishment_id', 'id']);
            // R135 / scénario 14 : une clé d'idempotence ne crée qu'un paiement.
            $table->unique(['establishment_id', 'idempotency_key']);
            $table->index(['establishment_id', 'paid_at']);
            $table->index('invoice_id');
            $table->index('cash_session_id');
        });
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_valid CHECK (method IN ('cash', 'card', 'mobile_money', 'other'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_valid CHECK (status IN ('confirmed', 'voided'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amounts_valid CHECK (amount > 0 AND tip_amount >= 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_void_complete CHECK (status <> 'voided' OR (voided_at IS NOT NULL AND void_reason IS NOT NULL))");

        Schema::create('refunds', function (Blueprint $table) use ($tenant) {
            $table->uuid('id')->primary();
            $tenant($table);
            $table->uuid('payment_id');
            $table->uuid('invoice_id');
            $table->uuid('cash_session_id')->nullable();
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->string('method', 20);
            $table->string('reason', 255);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->foreign(['establishment_id', 'payment_id'])
                ->references(['establishment_id', 'id'])->on('payments')->restrictOnDelete();
            $table->foreign(['establishment_id', 'invoice_id'])
                ->references(['establishment_id', 'id'])->on('invoices')->restrictOnDelete();
            $table->index(['establishment_id', 'created_at']);
            $table->index('payment_id');
        });
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_valid CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_orders');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_number_counters');
    }
};
