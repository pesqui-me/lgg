<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La pause se règle désormais offre par offre : le droit garde la règle en vigueur le jour de la vente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entitlements', function (Blueprint $table): void {
            $table->boolean('pausable')->nullable()->after('all_branches')
                ->comment('Pause permise par l\'offre vendue ; null = droit d\'avant la règle (abonnements seulement)');
        });
    }

    public function down(): void
    {
        Schema::table('entitlements', function (Blueprint $table): void {
            $table->dropColumn('pausable');
        });
    }
};
