<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une entrée en salle, au scan de la carte ou avec « Entrée » sur la fiche, et le droit qui
        // l'a permise. Pour un carnet, l'entrée compte une séance : les séances restantes se
        // calculent (séances du carnet moins les entrées comptées non annulées), rien n'est stocké.
        Schema::create('entitlement_entries', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete()->comment('Succursale où le client est entré');
            $table->foreignId('entitlement_id')->constrained('entitlements')->restrictOnDelete();
            $table->boolean('counted')->default(false)->comment('Une séance de carnet décomptée');
            $table->string('source', 16)->comment('scan ou desk (bouton Entrée)');
            // useCurrent : sans défaut explicite, MariaDB 10.6 donne à la première colonne timestamp
            // un ON UPDATE CURRENT_TIMESTAMP, et l'annulation réécrirait l'heure d'entrée.
            $table->timestamp('entered_at')->useCurrent();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('undone_at')->nullable()->comment('Entrée annulée : la séance est rendue');
            $table->foreignId('undone_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('undo_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'entered_at'], 'idx_entitlement_entries_branch');
            $table->index(['person_id', 'entered_at'], 'idx_entitlement_entries_person');
            $table->index(['entitlement_id', 'counted'], 'idx_entitlement_entries_right');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_entries');
    }
};
