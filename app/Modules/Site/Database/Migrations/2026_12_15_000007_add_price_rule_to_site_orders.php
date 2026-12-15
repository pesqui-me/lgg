<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 2 Offres, PR 4 : une commande en ligne garde le prix public du jour et la promotion qui a
 * donné le prix payé, figés au moment de la commande, comme une vente au comptoir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('list_price_minor')->nullable()->after('currency')->comment('Prix public du jour, figé à la commande');
            $table->string('price_rule', 40)->nullable()->after('list_price_minor')->comment('public ou promo:<identifiant public de la promotion>');
            $table->string('price_label', 190)->nullable()->after('price_rule')->comment('« Promo de Noël −20 % », figé à la commande');
        });
    }

    public function down(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->dropColumn(['list_price_minor', 'price_rule', 'price_label']);
        });
    }
};
