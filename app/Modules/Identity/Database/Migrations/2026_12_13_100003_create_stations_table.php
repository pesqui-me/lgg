<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('name', 80)->comment('Nom affiché, ex. « Accueil Calavi »');
            $table->char('token_hash', 64)->unique()->comment('SHA-256 du jeton gardé dans le cookie du poste, jamais le jeton');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('last_staff_id')->nullable()->constrained('staff')->nullOnDelete()
                ->comment('Dernière personne qui a ouvert le poste (mise en avant à l\'écran verrouillé)');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable()->comment('Poste retiré : le cookie ne vaut plus rien');
            $table->timestamps();

            $table->index(['branch_id', 'revoked_at'], 'idx_stations_branch_revoked');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stations');
    }
};
