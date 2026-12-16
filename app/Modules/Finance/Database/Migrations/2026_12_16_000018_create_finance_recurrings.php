<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les dépenses qui reviennent (loyer, électricité, internet, salaires) : leur rythme, et ce qu'on a fait
 * de chaque échéance (payée par une dépense, sautée). « À payer » se calcule, il ne se stocke pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_recurrings', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('account_id')->nullable()->comment('Compte proposé pour payer')->constrained('finance_accounts')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('finance_categories')->restrictOnDelete();
            $table->string('label', 200);
            $table->string('payee', 120)->nullable();
            $table->bigInteger('amount_minor')->comment('Montant habituel ; estimé si variable');
            $table->char('currency', 3);
            $table->boolean('variable')->default(false)->comment('Le montant change (électricité) : on le tape en payant');
            $table->unsignedTinyInteger('every_months')->default(1)->comment('1, 2, 3, 6 ou 12');
            $table->unsignedTinyInteger('day')->comment('Jour du mois, 1 à 28 ; 31 : le dernier jour');
            $table->date('starts_on')->comment('Premier mois dû (le 1er du mois)');
            $table->date('ends_on')->nullable()->comment('Dernier mois dû (le 1er du mois)');
            $table->json('shares')->nullable()->comment('Répartition entre salles : { salle: pourcentage }');
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('finance_recurring_skips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recurring_id')->constrained('finance_recurrings')->restrictOnDelete();
            $table->date('month')->comment('Le 1er du mois sauté');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['recurring_id', 'month']);
        });

        Schema::create('finance_recurring_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recurring_id')->constrained('finance_recurrings')->restrictOnDelete();
            $table->date('month');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['recurring_id', 'month']);
        });

        foreach (['finance_expenses', 'finance_expense_requests'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('recurring_id')->nullable()->constrained('finance_recurrings')->restrictOnDelete();
                $table->date('recurring_month')->nullable()->comment('Le 1er du mois de l\'échéance payée');
                $table->index(['recurring_id', 'recurring_month']);
            });
        }
    }

    public function down(): void
    {
        foreach (['finance_expense_requests', 'finance_expenses'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropIndex(['recurring_id', 'recurring_month']);
                $table->dropConstrainedForeignId('recurring_id');
                $table->dropColumn('recurring_month');
            });
        }
        Schema::dropIfExists('finance_recurring_reminders');
        Schema::dropIfExists('finance_recurring_skips');
        Schema::dropIfExists('finance_recurrings');
    }
};
