<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ancien code d'un client repris d'un autre logiciel (nogymv2 : 13 chiffres) : les cartes
        // déjà imprimées restent lues au scan.
        Schema::table('people', function (Blueprint $table): void {
            $table->string('legacy_code', 32)->nullable()->unique()->after('card_token')->comment('Code d\'un ancien logiciel, reconnu au scan');
        });

        // Import d'un fichier de clients : on garde les lignes le temps de vérifier puis d'importer,
        // et 30 jours pour le rapport. Le fichier lui-même est effacé dès sa lecture.
        Schema::create('client_imports', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete()->comment('Succursale d\'inscription par défaut');
            $table->string('file_name', 190);
            $table->json('headers')->comment('En-têtes des colonnes du fichier');
            $table->unsignedSmallInteger('header_line')->comment('Ligne des en-têtes dans le fichier');
            $table->json('mapping')->comment('Champ NOGYM → numéro de colonne');
            $table->string('duplicates', 16)->default('skip')->comment('skip : ne pas toucher ; complete : compléter les champs vides');
            $table->boolean('replace_photos')->default(false);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at', 'idx_client_imports_created');
        });

        Schema::create('client_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_id')->constrained('client_imports')->cascadeOnDelete();
            $table->unsignedInteger('line')->comment('Numéro de ligne dans le fichier');
            $table->json('cells');
            $table->string('outcome', 16)->comment('ready, duplicate, error, created, completed, skipped');
            $table->string('problem', 40)->nullable()->comment('Raison d\'un refus ou d\'un doublon');
            $table->string('detail', 190)->nullable();
            $table->json('warnings')->nullable()->comment('Valeurs écartées sans bloquer la ligne');
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete()->comment('Fiche créée, complétée ou déjà existante');

            $table->index(['import_id', 'outcome', 'id'], 'idx_client_import_rows_outcome');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_import_rows');
        Schema::dropIfExists('client_imports');
        Schema::table('people', function (Blueprint $table): void {
            $table->dropUnique(['legacy_code']);
            $table->dropColumn('legacy_code');
        });
    }
};
