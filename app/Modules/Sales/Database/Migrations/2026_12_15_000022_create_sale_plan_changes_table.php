<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 3 Abonnements, PR 7 : changement de formule. La vente de la nouvelle formule garde
 * l'abonnement qu'elle remplace, ce qu'il avait coûté, les jours rendus en avoir et qui a confirmé.
 * Le total de la vente est déjà diminué de l'avoir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_plan_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->unique()->constrained('sales')->restrictOnDelete();
            $table->foreignId('entitlement_id')->nullable()->constrained('entitlements')->nullOnDelete()->comment('L\'abonnement remplacé');
            $table->string('offer_name', 190)->comment('Formule remplacée, figée à la vente');
            $table->unsignedBigInteger('paid_minor')->comment('Prix payé pour la formule remplacée, remise déduite');
            $table->unsignedSmallInteger('paid_days')->comment('Jours achetés de la formule remplacée');
            $table->unsignedSmallInteger('credit_days')->comment('Jours restants rendus en avoir, aujourd\'hui compris');
            $table->unsignedBigInteger('credit_minor')->comment('Avoir : prix payé ÷ jours achetés × jours rendus, arrondi vers le bas');
            $table->foreignId('approved_by')->nullable()->constrained('staff')->nullOnDelete()->comment('Gérant ou direction qui a confirmé');
            $table->timestamps();

            $table->index('entitlement_id', 'idx_sale_plan_changes_entitlement');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_plan_changes');
    }
};
