<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une pause demandée par le client depuis « Mon abonnement » (son téléphone). L'accueil
        // l'accepte (elle devient une pause) ou la refuse avec un motif ; le client peut la retirer
        // tant qu'elle attend. « En attente » se lit : ni décidée ni retirée.
        Schema::create('entitlement_pause_requests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('entitlement_id')->constrained('entitlements')->restrictOnDelete();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->date('starts_on')->comment('Premier jour demandé');
            $table->unsignedSmallInteger('days');
            $table->string('reason_code', 16)->nullable()->comment('Voyage, santé… ; effacé avec le client');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->boolean('accepted')->nullable();
            $table->string('refusal', 300)->nullable()->comment('Motif du refus, montré au client');
            $table->foreignId('pause_id')->nullable()->constrained('entitlement_pauses')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable()->comment('Retirée par le client');
            $table->timestamps();

            $table->index(['branch_id', 'decided_at'], 'idx_pause_requests_branch');
            $table->index(['person_id', 'created_at'], 'idx_pause_requests_person');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_pause_requests');
    }
};
