<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique()->comment('Identifiant exposé (URL, API)');
            $table->string('name', 120);
            $table->string('email', 190)->unique()->comment('En minuscules');
            $table->string('password')->nullable()->comment('Null tant que l\'invitation n\'est pas acceptée');
            $table->string('locale', 5)->nullable()->comment('Langue choisie ; sinon réglage organization.locale');
            $table->timestamp('suspended_at')->nullable()->comment('Compte bloqué : plus de connexion ni de permission');
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('staff_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete()
                ->comment('Null = rôle d\'organisation (toutes les succursales)');
            $table->string('role', 32)->comment('Enum Identity\\Role');
            $table->timestamps();

            $table->unique(['staff_id', 'branch_id'], 'idx_staff_assignments_staff_branch');
            $table->index(['branch_id', 'role'], 'idx_staff_assignments_branch_role');
        });

        // Le compte « users » du squelette Laravel est remplacé par « staff » (vide en production).
        Schema::dropIfExists('users');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_assignments');
        Schema::dropIfExists('staff');
    }
};
