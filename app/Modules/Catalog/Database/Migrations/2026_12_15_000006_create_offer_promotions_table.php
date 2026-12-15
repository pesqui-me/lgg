<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 2 Offres, PR 4 : promotions datées.
 *
 * Une promotion baisse le prix de plusieurs durées, en % ou d'un montant, du premier jour 0 h au
 * dernier jour 23 h 59 dans le fuseau de chaque succursale. Son état (programmée, en cours, finie)
 * se calcule à partir des dates : rien ne le fait passer. Elle ne s'efface jamais : finie ou
 * arrêtée, elle reste dans l'historique. Chaque vente qui l'utilise prend une place, pour tenir la
 * limite (« les 50 premiers ») même quand deux caisses vendent en même temps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_promotions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->json('name')->comment('Nom traduisible montré au client {"fr": "Promo de Noël"}');
            $table->string('discount_kind', 10)->comment('percent ou amount');
            $table->unsignedTinyInteger('percent')->nullable()->comment('Remise en % (1 à 99)');
            $table->unsignedBigInteger('amount_minor')->nullable()->comment('Remise en unités mineures');
            $table->char('currency', 3)->nullable();
            $table->date('starts_on')->comment('Premier jour, 0 h à l\'heure de la succursale');
            $table->date('ends_on')->comment('Dernier jour, 23 h 59 à l\'heure de la succursale');
            $table->string('audience', 10)->default('all')->comment('all ou new (jamais eu d\'abonnement ni de carnet)');
            $table->boolean('at_desk')->default(true);
            $table->boolean('on_site')->default(true);
            $table->string('code', 30)->nullable()->comment('Code promo à donner ; vide = automatique');
            $table->unsignedInteger('max_uses')->nullable()->comment('Ventes au plus, puis elle s\'arrête');
            $table->dateTime('stopped_at')->nullable();
            $table->unsignedBigInteger('stopped_by')->nullable()->comment('Membre du personnel (module Identity)');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['starts_on', 'ends_on'], 'idx_offer_promotions_dates');
            $table->index('code', 'idx_offer_promotions_code');
        });

        Schema::create('offer_promotion_durations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_promotion_id')->constrained('offer_promotions')->cascadeOnDelete();
            $table->foreignId('offer_duration_id')->constrained('offer_durations')->restrictOnDelete();

            $table->unique(['offer_promotion_id', 'offer_duration_id'], 'idx_offer_promotion_durations');
        });

        Schema::create('offer_promotion_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_promotion_id')->constrained('offer_promotions')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();

            $table->unique(['offer_promotion_id', 'branch_id'], 'idx_offer_promotion_branches');
        });

        Schema::create('offer_promotion_uses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_promotion_id')->constrained('offer_promotions')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('person_id')->nullable()->comment('Client (module Clients) ; vide pour une commande en ligne');
            $table->string('source', 10)->comment('sale (comptoir) ou order (site)');
            $table->string('reference', 40)->comment('Identifiant public de la vente ou de la commande');
            $table->dateTime('released_at')->nullable()->comment('Vente remboursée : la place est rendue');
            $table->timestamps();

            $table->index(['offer_promotion_id', 'released_at'], 'idx_offer_promotion_uses_live');
            $table->index('reference', 'idx_offer_promotion_uses_reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_promotion_uses');
        Schema::dropIfExists('offer_promotion_branches');
        Schema::dropIfExists('offer_promotion_durations');
        Schema::dropIfExists('offer_promotions');
    }
};
