<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 2 Offres, PR 7 : la vitrine. Les points forts d'une offre, dans l'ordre choisi et dans
 * chaque langue du site ({"fr": ["Toutes les machines", "Cours collectifs"], "en": […]}).
 * L'accroche reste la colonne description ; l'ordre des offres reste sort_order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->json('highlights')->nullable()->after('description')->comment('Points forts par langue, dans l\'ordre {"fr": ["…"]}');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn('highlights');
        });
    }
};
