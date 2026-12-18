<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 Accès, PR 4 : les invités inclus dans une formule, par mois (0 = aucun). Le membre
 * entre avec son invité ; l'invité devient un client à relancer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->unsignedTinyInteger('guests_per_month')->default(0)->after('visits_elsewhere')
                ->comment('Invités inclus par mois');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn('guests_per_month');
        });
    }
};
