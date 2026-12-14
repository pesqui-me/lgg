<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Photo prise avec le téléphone d'un collègue : un lien à usage unique, valable 10 minutes.
        // L'état (en attente, reçue, récupérée, expirée) se déduit des dates.
        Schema::create('photo_relays', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique()->comment('Identifiant vu par le poste d\'accueil');
            $table->char('token_hash', 64)->unique()->comment('SHA-256 du jeton du lien ; le jeton lui-même n\'est jamais gardé');
            $table->foreignId('requested_by')->constrained('staff')->cascadeOnDelete()->comment('Membre de l\'équipe qui attend la photo');
            $table->string('client_label', 80)->comment('Prénom et initiale montrés sur le téléphone');
            $table->string('staff_label', 80)->comment('Prénom et initiale du demandeur, montrés sur le téléphone');
            $table->dateTime('expires_at')->comment('Fin de validité du lien (10 minutes)');
            $table->dateTime('received_at')->nullable()->comment('Photo arrivée du téléphone');
            $table->string('photo_path', 190)->nullable()->comment('Fichier temporaire sur le disque privé, effacé à la récupération');
            $table->dateTime('collected_at')->nullable()->comment('Photo récupérée par le poste');
            $table->timestamps();
            $table->index(['requested_by', 'expires_at'], 'idx_photo_relays_staff_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_relays');
    }
};
