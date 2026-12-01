<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Décision D2 (docs/02) : pays de référence de l'établissement, code ISO 3166-1 alpha-2.
 * Facultatif : les établissements existants n'en ont pas ; la liste des pays acceptés
 * est tenue par le code (App\Support\Geo\Country).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table): void {
            $table->char('country', 2)->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $table): void {
            $table->dropColumn('country');
        });
    }
};
