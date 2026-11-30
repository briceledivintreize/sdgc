<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Module CashRegister, Phase 7 — sessions de caisse et mouvements (cahier §9.4, §14.6 ;
| docs/11-finance.md R139 à R142 ; scénario 15).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('establishment_id');
            $table->char('currency', 3);
            $table->bigInteger('opening_amount');
            $table->string('status', 20)->default('open');
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('opened_at');
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->bigInteger('expected_amount')->nullable();
            $table->bigInteger('closing_amount')->nullable();
            $table->bigInteger('discrepancy')->nullable();
            $table->string('closing_note', 255)->nullable();
            $table->timestampsTz();
            $table->foreign(['organization_id', 'establishment_id'])
                ->references(['organization_id', 'id'])->on('establishments')->restrictOnDelete();
            $table->unique(['establishment_id', 'id']);
            $table->index(['establishment_id', 'opened_at']);
        });
        DB::statement("ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_status_valid CHECK (status IN ('open', 'closed'))");
        DB::statement('ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_opening_valid CHECK (opening_amount >= 0 AND (closing_amount IS NULL OR closing_amount >= 0))');
        DB::statement("ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_closed_complete CHECK (status <> 'closed' OR (closed_at IS NOT NULL AND expected_amount IS NOT NULL AND closing_amount IS NOT NULL AND discrepancy IS NOT NULL))");
        // R139 : une seule session ouverte par établissement, même en cas d'ouvertures simultanées.
        DB::statement("CREATE UNIQUE INDEX cash_sessions_one_open ON cash_sessions (establishment_id) WHERE status = 'open'");

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('establishment_id');
            $table->uuid('cash_session_id');
            $table->string('type', 30);
            $table->string('direction', 3);
            $table->bigInteger('amount');
            $table->string('reason', 255)->nullable();
            $table->string('reference_type', 30)->nullable();
            $table->uuid('reference_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->foreign(['establishment_id', 'cash_session_id'])
                ->references(['establishment_id', 'id'])->on('cash_sessions')->restrictOnDelete();
            $table->index(['cash_session_id', 'created_at']);
        });
        DB::statement("ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_type_valid CHECK (type IN ('payment_in', 'payment_void', 'refund_out', 'deposit', 'expense', 'withdrawal'))");
        DB::statement("ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_direction_valid CHECK (direction IN ('in', 'out'))");
        DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_valid CHECK (amount > 0)');

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_cash_session_fk FOREIGN KEY (establishment_id, cash_session_id) REFERENCES cash_sessions (establishment_id, id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_cash_session_fk FOREIGN KEY (establishment_id, cash_session_id) REFERENCES cash_sessions (establishment_id, id) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE refunds DROP CONSTRAINT IF EXISTS refunds_cash_session_fk');
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_cash_session_fk');
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
    }
};
