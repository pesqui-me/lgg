<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // « Bloquer l'accès » : le gérant arrête les entrées d'un client (badge prêté, comportement,
        // impayé) sans toucher à ses abonnements, dont les jours continuent de compter. Le blocage
        // vaut dans toutes les succursales jusqu'à « Débloquer » (lifted_at). Un seul en cours par client.
        Schema::create('access_blocks', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete()->comment('Succursale où le blocage a été posé');
            $table->string('reason', 16)->comment('Badge prêté, comportement, impayé');
            $table->foreignId('blocked_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['person_id', 'lifted_at'], 'idx_access_blocks_person');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_blocks');
    }
};
