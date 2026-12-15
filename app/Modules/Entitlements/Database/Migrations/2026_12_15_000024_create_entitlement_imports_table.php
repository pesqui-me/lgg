<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reprise des abonnements d'un autre logiciel (exports nogymv2, ou le modèle NOGYM) : un
        // fichier par salle. On garde les lignes le temps de vérifier puis d'importer, et 30 jours
        // pour le rapport ; le fichier lui-même est effacé dès sa lecture.
        Schema::create('entitlement_imports', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->comment('Salle des abonnements du fichier');
            $table->string('file_name', 190);
            $table->json('headers')->comment('En-têtes des colonnes du fichier');
            $table->unsignedSmallInteger('header_line')->comment('Ligne des en-têtes dans le fichier');
            $table->json('mapping')->comment('Champ → numéro de colonne');
            $table->json('offers')->comment('Formule du fichier (simplifiée) → durée vendue (public_id), ou « skip »');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at', 'idx_entitlement_imports_created');
        });

        Schema::create('entitlement_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_id')->constrained('entitlement_imports')->cascadeOnDelete();
            $table->unsignedInteger('line')->comment('Numéro de ligne dans le fichier');
            $table->json('cells');
            $table->string('outcome', 16)->comment('ready, choose, error, ignored, imported');
            $table->string('action', 8)->nullable()->comment('create : nouvel abonnement ; pause : pause ajoutée à un abonnement déjà repris');
            $table->string('problem', 40)->nullable()->comment('Raison d\'une erreur ou d\'une ligne laissée de côté');
            $table->string('detail', 190)->nullable();
            $table->json('warnings')->nullable()->comment('Points à vérifier sans bloquer la ligne');
            $table->json('candidates')->nullable()->comment('Fiches possibles quand plusieurs portent ce nom');
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete()->comment('Fiche retrouvée, ou choisie par l\'équipe');
            $table->boolean('chosen')->default(false)->comment('Fiche choisie à la main parmi les homonymes');
            $table->foreignId('entitlement_id')->nullable()->constrained('entitlements')->nullOnDelete()->comment('Abonnement créé, ou celui qui reçoit la pause');

            $table->index(['import_id', 'outcome', 'id'], 'idx_entitlement_import_rows_outcome');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_import_rows');
        Schema::dropIfExists('entitlement_imports');
    }
};
