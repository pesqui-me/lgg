<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les budgets du mois, facultatifs : un montant par salle, par catégorie de dépense et par mois. Ce qui
 * est dépensé se calcule à partir des dépenses ; un dépassement prévient, il ne bloque jamais.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('finance_categories')->restrictOnDelete();
            $table->date('month')->comment('Le 1er du mois');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
            $table->unique(['branch_id', 'category_id', 'month']);
        });

        Schema::create('finance_budget_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('budget_id')->constrained('finance_budgets')->cascadeOnDelete();
            $table->unsignedSmallInteger('level')->comment('Pourcentage atteint : le seuil de la salle (80) ou 100');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['budget_id', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_budget_alerts');
        Schema::dropIfExists('finance_budgets');
    }
};
