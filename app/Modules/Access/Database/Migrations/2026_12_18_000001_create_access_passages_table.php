<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Le journal des passages : chaque entrée, sortie, refus ou carte inconnue, dans chaque salle.
        // « En salle » se calcule à partir d'ici (entrée sans sortie, depuis moins de N minutes) :
        // aucun statut stocké, aucune tâche planifiée (règle 7).
        Schema::create('access_passages', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete()->comment('Vide pour une carte inconnue');
            $table->string('kind', 12)->comment('in, out, refused, unknown');
            $table->string('code', 64)->nullable()->comment('Code lu (refus, carte inconnue)');
            $table->string('reason', 40)->nullable()->comment('Refus : expired, blocked, paused…');
            $table->string('entry_id', 26)->nullable()->unique()->comment('Entrée : identifiant public de l\'entrée des droits');
            $table->foreignId('in_id')->nullable()->constrained('access_passages')->restrictOnDelete()->comment('Sortie : l\'entrée qu\'elle termine');
            $table->string('source', 12)->comment('scan, desk');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            // useCurrent : sans défaut explicite, MariaDB 10.6 réécrirait la date à chaque mise à jour.
            $table->timestamp('happened_at')->useCurrent();
            $table->timestamp('cancelled_at')->nullable()->comment('Entrée annulée ou sortie notée par erreur');
            $table->foreignId('cancelled_by')->nullable()->constrained('staff')->nullOnDelete();

            $table->index(['branch_id', 'happened_at'], 'idx_access_passages_branch_time');
            $table->index(['branch_id', 'person_id', 'kind', 'happened_at'], 'idx_access_passages_person');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_passages');
    }
};
