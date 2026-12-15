<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 2 Offres, PR 9 : les frais d'inscription. Leur montant est un réglage de chaque succursale
 * (catalog.registration_fee) ; une promotion peut les offrir au nouveau client qui en profite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offer_promotions', function (Blueprint $table): void {
            $table->boolean('waives_fee')->default(false)->after('max_uses')->comment('La promotion offre les frais d\'inscription');
        });
    }

    public function down(): void
    {
        Schema::table('offer_promotions', function (Blueprint $table): void {
            $table->dropColumn('waives_fee');
        });
    }
};
