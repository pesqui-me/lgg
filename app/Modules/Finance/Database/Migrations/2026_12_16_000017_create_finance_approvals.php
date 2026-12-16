<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le circuit d'accord des dépenses : l'exception d'une catégorie (salaires : toujours la direction),
 * le niveau d'accord attendu par une dépense payée puis à valider, les demandes faites avant de payer,
 * et les réponses (ajout seul : l'état se lit, il ne se stocke pas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_categories', function (Blueprint $table): void {
            // null : les paliers de la salle ; direction_before, direction_after, free.
            $table->string('approval', 20)->nullable()->after('position');
        });
        DB::table('finance_categories')->whereIn('key', ['salary', 'staff_advance'])->update(['approval' => 'direction_before']);

        Schema::create('finance_expense_requests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('account_id')->nullable()->constrained('finance_accounts');
            $table->foreignId('category_id')->constrained('finance_categories');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('payee', 120)->nullable();
            $table->string('label', 200);
            $table->string('note', 255)->nullable();
            $table->string('photo_path')->nullable();
            // Répartition voulue entre les salles : { salle: pourcentage }.
            $table->json('shares')->nullable();
            // manager ou direction.
            $table->string('level', 20);
            $table->foreignId('created_by')->nullable()->constrained('staff');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['branch_id', 'created_at']);
        });

        Schema::table('finance_expenses', function (Blueprint $table): void {
            // Payée puis à valider : par qui (manager, direction). null : rien à valider.
            $table->string('approval_level', 20)->nullable()->after('source_ref');
            $table->foreignId('request_id')->nullable()->unique()->after('approval_level')->constrained('finance_expense_requests');
        });

        Schema::create('finance_approvals', function (Blueprint $table): void {
            $table->id();
            // expense (payée, à valider) ou request (demandée avant de payer).
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            // yes, no, withdrawn (demande retirée par son auteur).
            $table->string('decision', 20);
            $table->string('note', 255)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('staff');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_approvals');
        Schema::table('finance_expenses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('request_id');
            $table->dropColumn('approval_level');
        });
        Schema::dropIfExists('finance_expense_requests');
        Schema::table('finance_categories', function (Blueprint $table): void {
            $table->dropColumn('approval');
        });
    }
};
