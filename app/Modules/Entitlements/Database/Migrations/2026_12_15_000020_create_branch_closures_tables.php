<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une fermeture exceptionnelle de la salle (jour férié, travaux, panne) : chaque abonnement
        // qui couvrait ces jours recule d'autant. Annulée (cancelled_at) avant son premier jour, les
        // jours repartent. Le nombre d'abonnements se compte sur branch_closure_rights.
        Schema::create('branch_closures', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->date('starts_on')->comment('Premier jour fermé (jour de la succursale)');
            $table->date('ends_on')->comment('Dernier jour fermé');
            $table->string('reason', 16)->comment('Jour férié, travaux, panne, autre');
            $table->string('detail', 120)->nullable()->comment('Précision libre : Noël, peinture…');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'starts_on'], 'idx_branch_closures_branch');
        });

        // Les jours rendus à chaque abonnement par une fermeture (ils sont dans base_ends_on).
        Schema::create('branch_closure_rights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('closure_id')->constrained('branch_closures')->restrictOnDelete();
            $table->foreignId('entitlement_id')->constrained('entitlements')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedSmallInteger('days');
            $table->timestamps();

            $table->unique(['closure_id', 'entitlement_id'], 'uq_branch_closure_rights');
            $table->index('entitlement_id', 'idx_branch_closure_rights_right');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_closure_rights');
        Schema::dropIfExists('branch_closures');
    }
};
