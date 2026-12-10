<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Droit d'accès unique : remplace abonnement, prévente (début futur) et pause.
        // On stocke les faits (dates, pauses, annulation) ; le statut se calcule.
        Schema::create('entitlements', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete()->comment('Succursale qui a vendu le droit');
            $table->foreignId('offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->string('offer_code', 40)->comment('Figé à la création');
            $table->string('offer_name', 190)->comment('Figé à la création, dans la langue principale');
            $table->string('kind', 20)->comment('membership, pass ou single');
            $table->date('starts_on');
            $table->date('base_ends_on')->nullable()->comment('Fin sans les pauses ; null = sans date de fin');
            $table->unsignedSmallInteger('sessions_total')->nullable();
            $table->boolean('all_branches')->default(false)->comment('Valable dans toutes les succursales');
            $table->string('source', 20)->comment('desk, online, import');
            $table->string('source_ref', 60)->nullable()->comment('Ex. code de commande en ligne');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'starts_on'], 'idx_entitlements_branch_starts');
            $table->index(['person_id', 'starts_on'], 'idx_entitlements_person_starts');
        });

        Schema::create('entitlement_pauses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entitlement_id')->constrained('entitlements')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->comment('Inclus ; avancé si le client revient plus tôt');
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['entitlement_id', 'starts_on'], 'idx_entitlement_pauses_entitlement');
        });

        // Journal en ajout seul de tout ce qui arrive à un droit.
        Schema::create('entitlement_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entitlement_id')->constrained('entitlements')->cascadeOnDelete();
            $table->string('type', 30)->comment('granted, paused, resumed, cancelled, moved');
            $table->json('data')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['entitlement_id', 'created_at'], 'idx_entitlement_events_entitlement');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_events');
        Schema::dropIfExists('entitlement_pauses');
        Schema::dropIfExists('entitlements');
    }
};
