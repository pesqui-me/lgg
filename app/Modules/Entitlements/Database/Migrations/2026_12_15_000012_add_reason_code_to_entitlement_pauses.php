<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le motif d'une pause en catégorie (voyage, santé, travail, autre) et l'exception médicale
 * accordée par le gérant : la règle « une pause par mois » ne s'applique pas à elle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entitlement_pauses', function (Blueprint $table): void {
            $table->string('reason_code', 16)->nullable()->after('reason');
            $table->boolean('medical')->default(false)->after('reason_code');
        });
    }

    public function down(): void
    {
        Schema::table('entitlement_pauses', function (Blueprint $table): void {
            $table->dropColumn(['reason_code', 'medical']);
        });
    }
};
