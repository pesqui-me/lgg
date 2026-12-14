<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pièces jointes d'un client (carte étudiant, pièce d'identité, certificat médical, contrat…),
        // photographiées ou importées, avec leur date d'expiration. Le fichier est sur le disque
        // privé ; une pièce retirée garde sa ligne (pour le journal) mais perd son fichier.
        Schema::create('client_documents', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('kind', 24)->comment('student_card, id_document, work_card, medical_certificate, contract, other');
            $table->string('label', 80)->nullable()->comment('Précision : « CNI », « Université d\'Abomey-Calavi »…');
            $table->date('expires_on')->nullable();
            $table->string('path')->nullable()->comment('Disque privé ; vidé quand la pièce est retirée');
            $table->string('mime', 40);
            $table->unsignedInteger('size');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->softDeletes();

            $table->index(['person_id', 'kind'], 'idx_client_documents_person');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_documents');
    }
};
