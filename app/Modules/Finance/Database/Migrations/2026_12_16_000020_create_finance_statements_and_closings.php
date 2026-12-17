<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les relevés (solde lu sur le téléphone ou sur le relevé bancaire, comparé à NOGYM), le pointage des
 * opérations retrouvées sur le relevé, les corrections de dépenses (l'ancienne annulée, la bonne notée)
 * et la clôture des mois. Rien n'efface une écriture d'argent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_statements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->bigInteger('balance_minor')->comment('Solde lu sur le relevé');
            $table->bigInteger('expected_minor')->comment('Solde de NOGYM au même moment');
            $table->char('currency', 3);
            $table->string('settled', 10)->nullable()->comment('fee : écart noté en frais ; adjust : écart inscrit tel quel');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['account_id', 'id']);
        });

        Schema::create('finance_entry_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entry_id')->unique()->constrained('ledger_entries')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('finance_expense_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->unique()->comment('La dépense corrigée')->constrained('finance_expenses')->restrictOnDelete();
            $table->foreignId('replacement_id')->unique()->comment('La bonne')->constrained('finance_expenses')->restrictOnDelete();
            $table->string('reason', 255);
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('finance_closings', function (Blueprint $table): void {
            $table->id();
            $table->date('month')->comment('Le 1er du mois clôturé');
            $table->foreignId('closed_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->index('month');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_closings');
        Schema::dropIfExists('finance_expense_corrections');
        Schema::dropIfExists('finance_entry_checks');
        Schema::dropIfExists('finance_statements');
    }
};
