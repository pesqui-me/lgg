<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 2 Offres, PR 3 : tarifs réservés et offres réservées à une convention.
 *
 * Un tarif réservé vaut pour les membres d'une convention ou sur pièce justificative à jour
 * (carte étudiant). Le client paie toujours le plus bas des prix auxquels il a droit ; rien ne se
 * cumule. Les conventions et les pièces appartiennent au module Clients : on ne garde que leur clé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_rates', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('offer_id')->constrained('offers')->restrictOnDelete();
            $table->string('audience', 20)->comment('convention ou proof (pièce justificative)');
            $table->unsignedBigInteger('convention_id')->nullable()->comment('Convention du module Clients (audience convention)');
            $table->string('proof_kind', 30)->nullable()->comment('Genre de pièce du module Clients, ex. student_card (audience proof)');
            $table->json('name')->nullable()->comment('Nom traduisible d\'un tarif sur pièce {"fr": "Étudiants"} ; une convention garde son nom');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['offer_id', 'deleted_at'], 'idx_offer_rates_offer');
        });

        Schema::create('offer_rate_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_rate_id')->constrained('offer_rates')->cascadeOnDelete();
            $table->foreignId('offer_duration_id')->constrained('offer_durations')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamps();

            $table->unique(['offer_rate_id', 'offer_duration_id'], 'idx_offer_rate_prices_duration');
        });

        Schema::table('offers', function (Blueprint $table): void {
            $table->unsignedBigInteger('convention_id')->nullable()->after('is_public')->comment('Réservée aux membres de cette convention (module Clients) : jamais sur le site');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn('convention_id');
        });
        Schema::dropIfExists('offer_rate_prices');
        Schema::dropIfExists('offer_rates');
    }
};
