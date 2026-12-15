<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Des jours offerts sur un abonnement (« Offrir des jours ») : accordés tout de suite par le
        // gérant dans sa limite du mois, ou demandés à la direction, qui les accorde ou les refuse.
        // L'état se lit sur les dates : accordés (granted_on), refusés (décidés sans granted_on),
        // retirés (withdrawn_at), sinon en attente.
        Schema::create('entitlement_gifts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('entitlement_id')->constrained('entitlements')->restrictOnDelete();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedSmallInteger('days');
            $table->string('reason', 16)->comment('Panne ou travaux, geste commercial, erreur de l\'équipe, autre');
            $table->string('detail', 255)->nullable()->comment('Précision libre ; effacée avec le client');
            $table->foreignId('requested_by')->nullable()->constrained('staff')->nullOnDelete()->comment('Vide quand le gérant accorde lui-même');
            $table->date('granted_on')->nullable()->comment('Jour (succursale) où la fin a reculé');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('refusal', 300)->nullable()->comment('Pourquoi la direction refuse ; effacé avec le client');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['person_id', 'granted_on'], 'idx_entitlement_gifts_person');
            $table->index(['branch_id', 'decided_at'], 'idx_entitlement_gifts_branch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_gifts');
    }
};
