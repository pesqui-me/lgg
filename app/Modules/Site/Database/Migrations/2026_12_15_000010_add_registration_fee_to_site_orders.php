<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 2 Offres, PR 9 : les frais d'inscription d'un nouveau client, payés en ligne avec sa
 * première offre. amount reste le prix de l'offre ; le paiement couvre amount + frais.
 * Frais offerts par une promotion : fee = 0, fee_list = le montant de la succursale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('registration_fee_minor')->nullable()->after('price_label')->comment('Frais d\'inscription payés ; null = aucun');
            $table->unsignedBigInteger('registration_fee_list_minor')->nullable()->after('registration_fee_minor')->comment('Montant de la succursale, avant une promotion qui les offre');
            $table->string('registration_fee_label', 190)->nullable()->after('registration_fee_list_minor')->comment('« Offerts · Promo de Noël »');
        });
    }

    public function down(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->dropColumn(['registration_fee_minor', 'registration_fee_list_minor', 'registration_fee_label']);
        });
    }
};
