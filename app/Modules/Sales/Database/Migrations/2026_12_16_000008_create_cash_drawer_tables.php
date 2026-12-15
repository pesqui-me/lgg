<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La journée de caisse : un tiroir ouvert avec un fond, par poste d'accueil (ou par personne
        // hors poste), le temps d'un service. Ouverte tant qu'elle n'a pas de fermeture : l'état se
        // calcule, rien n'est stocké.
        Schema::create('cash_sessions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            // Le poste d'accueil (module Identité) : pas de clé étrangère entre modules.
            $table->unsignedBigInteger('station_id')->nullable();
            // La personne qui a ouvert : la caisse est la sienne hors poste.
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->unsignedBigInteger('float_minor');
            // Le fond laissé à la fermeture précédente, s'il y en a une : un fond différent est signalé.
            $table->unsignedBigInteger('proposed_minor')->nullable();
            $table->char('currency', 3);
            // Le gérant a été prévenu que la caisse était encore ouverte le soir.
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['branch_id', 'station_id', 'id'], 'idx_cash_sessions_station');
            $table->index(['branch_id', 'staff_id', 'id'], 'idx_cash_sessions_staff');
            $table->index(['branch_id', 'created_at'], 'idx_cash_sessions_branch_created');
        });

        // Une sortie d'argent du tiroir, en ajout seul : catégorie, motif, justificatif photographié,
        // et le gérant qui l'a accordée au-delà du seuil.
        Schema::create('cash_outs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('cash_session_id')->constrained('cash_sessions')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('category', 30);
            $table->string('reason', 200);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('photo_path', 200)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['cash_session_id', 'id'], 'idx_cash_outs_session');
            $table->index(['branch_id', 'created_at'], 'idx_cash_outs_branch_created');
        });

        // La fermeture, en ajout seul et une seule par caisse : compté à l'aveugle (par coupures ou
        // en total), attendu à ce moment-là, explication d'un écart, fond laissé, argent remis.
        Schema::create('cash_closings', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('cash_session_id')->unique()->constrained('cash_sessions')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedBigInteger('counted_minor');
            // Le premier comptage, quand la personne a recompté après avoir vu l'attendu.
            $table->unsignedBigInteger('first_counted_minor')->nullable();
            // Le détail du comptage : coupure (unités mineures) => nombre ; null quand le total a été tapé.
            $table->json('coins')->nullable();
            $table->bigInteger('expected_minor');
            $table->char('currency', 3);
            $table->string('gap_reason', 20)->nullable();
            $table->string('gap_note', 300)->nullable();
            // Le fond laissé dans le tiroir pour la suite, et ce qui est remis au gérant.
            $table->unsignedBigInteger('left_minor');
            $table->unsignedBigInteger('handed_minor');
            $table->foreignId('handed_to')->nullable()->constrained('staff')->nullOnDelete();
            // Vrai : quelqu'un prend la suite (passation) ; faux : fin de journée.
            $table->boolean('handover')->default(false);
            // Les moyens hors espèces pointés (comparés avec le téléphone de la salle, le terminal).
            $table->json('checked')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['branch_id', 'created_at'], 'idx_cash_closings_branch_created');
        });

        // Chaque encaissement dit dans quelle caisse il est entré (ou sorti, pour un remboursement).
        Schema::table('sale_payments', function (Blueprint $table): void {
            $table->foreignId('cash_session_id')->nullable()->after('tab_payment_id')->constrained('cash_sessions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cash_session_id');
        });
        Schema::dropIfExists('cash_closings');
        Schema::dropIfExists('cash_outs');
        Schema::dropIfExists('cash_sessions');
    }
};
