<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Convention : un partenaire de l'organisation (ministère, entreprise, école…) dont les
        // membres sont reconnus à l'accueil par un badge, sans rien ajouter à leur nom.
        Schema::create('client_conventions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->json('name')->comment('Nom traduisible {"fr": "Ministère de la Justice"}');
            $table->string('badge', 12)->comment('Abréviation montrée au scan, en liste et sur la carte (ex. « MJ »)');
            $table->char('color', 7)->comment('Couleur du badge et du bandeau de carte, #rrggbb');
            $table->boolean('asks_reference')->default(false)->comment('Demande un matricule ou numéro d\'adhérent');
            $table->dateTime('archived_at')->nullable()->comment('Terminée : plus proposée, badge masqué au scan');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });

        // Étiquettes : liste fermée réglée par la direction, pour trier et cibler les messages.
        Schema::create('client_tags', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->json('name')->comment('Nom traduisible {"fr": "Étudiant"}');
            $table->dateTime('archived_at')->nullable()->comment('Retirée : plus proposée, gardée sur les fiches');
            $table->timestamps();
        });

        Schema::create('client_person_tag', function (Blueprint $table): void {
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('client_tags')->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->dateTime('created_at');
            $table->primary(['person_id', 'tag_id']);
            $table->index('tag_id', 'idx_client_person_tag_tag');
        });

        Schema::table('people', function (Blueprint $table): void {
            $table->foreignId('convention_id')->nullable()->after('source')
                ->constrained('client_conventions')->nullOnDelete()->comment('Convention dont le client est membre');
            $table->string('convention_ref', 40)->nullable()->after('convention_id')->comment('Matricule ou numéro d\'adhérent');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('convention_id');
            $table->dropColumn('convention_ref');
        });
        Schema::dropIfExists('client_person_tag');
        Schema::dropIfExists('client_tags');
        Schema::dropIfExists('client_conventions');
    }
};
