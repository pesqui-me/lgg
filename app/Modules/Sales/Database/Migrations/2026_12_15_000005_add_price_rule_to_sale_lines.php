<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 2 Offres, PR 3 : chaque ligne de vente garde le prix public du jour et la règle qui a
 * donné le prix payé (prix public ou tarif réservé), figés au moment de la vente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('list_price_minor')->nullable()->after('unit_price_minor')->comment('Prix public du jour, figé à la vente');
            $table->string('price_rule', 40)->nullable()->after('list_price_minor')->comment('public ou rate:<identifiant public du tarif réservé>');
            $table->string('price_label', 190)->nullable()->after('price_rule')->comment('« Tarif réservé · Ministère de la Justice », figé à la vente');
        });
    }

    public function down(): void
    {
        Schema::table('sale_lines', function (Blueprint $table): void {
            $table->dropColumn(['list_price_minor', 'price_rule', 'price_label']);
        });
    }
};
