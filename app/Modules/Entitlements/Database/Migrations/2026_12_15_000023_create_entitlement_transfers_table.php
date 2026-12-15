<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un abonnement transféré par la direction, à une autre personne ou dans une autre salle :
        // l'ancien droit s'arrête (ou s'annule s'il n'avait pas commencé), un nouveau droit reprend
        // les jours ou les séances qui restaient. L'argent ne bouge pas : la vente reste à l'acheteur.
        Schema::create('entitlement_transfers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete()->comment('Salle de départ');
            $table->foreignId('from_entitlement_id')->unique()->constrained('entitlements')->restrictOnDelete();
            $table->foreignId('to_entitlement_id')->unique()->constrained('entitlements')->restrictOnDelete();
            $table->foreignId('from_person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('to_person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedSmallInteger('days')->nullable()->comment('Jours repris par le nouvel abonnement');
            $table->unsignedSmallInteger('sessions')->nullable()->comment('Séances reprises par le nouveau carnet');
            $table->string('reason', 16)->comment('Déménagement, cadeau à un proche, santé, autre');
            $table->string('detail', 255)->nullable()->comment('Précision libre ; effacée avec le client');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['from_person_id'], 'idx_entitlement_transfers_from');
            $table->index(['to_person_id'], 'idx_entitlement_transfers_to');
            $table->index(['branch_id', 'created_at'], 'idx_entitlement_transfers_branch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_transfers');
    }
};
