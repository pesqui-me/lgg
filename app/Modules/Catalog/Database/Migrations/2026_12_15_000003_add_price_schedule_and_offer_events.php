<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 2 Offres, PR 2 : un nouveau prix peut être programmé à une date, et chaque offre garde son
 * historique (création, prix, archivage…).
 *
 * Le prix en vigueur se calcule : à partir de next_from, c'est next_amount_minor. Aucune tâche
 * planifiée ne « bascule » le prix ; l'Action qui touche ensuite au prix le range à sa place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offer_prices', function (Blueprint $table): void {
            $table->unsignedBigInteger('next_amount_minor')->nullable()->after('currency')->comment('Prix programmé, même devise');
            $table->date('next_from')->nullable()->after('next_amount_minor')->comment('Jour (de la succursale) où le prix programmé s\'applique');
        });

        Schema::create('offer_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained('offers')->restrictOnDelete();
            $table->string('kind', 30)->comment('created, published, updated, price_changed, price_scheduled, schedule_cancelled, archived, restored, code_locked');
            $table->json('data')->nullable()->comment('Détail figé au moment de l\'événement (codes, montants en unités mineures)');
            $table->unsignedBigInteger('staff_id')->nullable()->comment('Membre du personnel (module Identity)');
            $table->dateTime('created_at');

            $table->index(['offer_id', 'created_at'], 'idx_offer_events_offer');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_events');
        Schema::table('offer_prices', function (Blueprint $table): void {
            $table->dropColumn(['next_amount_minor', 'next_from']);
        });
    }
};
