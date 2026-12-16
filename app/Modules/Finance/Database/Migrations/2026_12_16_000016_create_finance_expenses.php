<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Les catégories de dépenses et d'entrées, sur deux niveaux (un groupe, ses catégories).
        Schema::create('finance_categories', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('parent_id')->nullable()->comment('Null : un groupe')->constrained('finance_categories')->restrictOnDelete();
            $table->string('flow', 10)->comment('out : dépense ; in : entrée');
            $table->string('key', 40)->nullable()->unique()->comment('Catégorie de NOGYM (null : ajoutée par la direction)');
            $table->json('name')->nullable()->comment('Nom traduisible ; vide : celui de NOGYM');
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('proposed_by')->nullable()->comment('Proposée par un gérant, en attente de la direction')->constrained('staff')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });

        // Les catégories de NOGYM (leur nom vient des traductions, par leur clé). Les sorties de caisse
        // du module Caisse y ont chacune la leur (transport, upkeep, supplies, small_purchase,
        // staff_advance, other).
        $tree = [
            'out' => [
                'fixed' => ['rent', 'utilities', 'telecom'],
                'operations' => ['maintenance', 'upkeep', 'transport', 'supplies', 'small_purchase', 'marketing'],
                'staff' => ['salary', 'staff_advance'],
                'other_out' => ['taxes', 'bank_fees', 'other'],
            ],
            'in' => [
                'income' => ['room_rental', 'sponsorship', 'other_income'],
            ],
        ];
        $now = now();
        $position = 0;
        foreach ($tree as $flow => $groups) {
            foreach ($groups as $group => $keys) {
                $parent = DB::table('finance_categories')->insertGetId([
                    'public_id' => strtolower((string) Str::ulid()), 'flow' => $flow, 'key' => $group, 'position' => ++$position,
                    'reviewed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                foreach ($keys as $key) {
                    DB::table('finance_categories')->insert([
                        'public_id' => strtolower((string) Str::ulid()), 'parent_id' => $parent, 'flow' => $flow, 'key' => $key, 'position' => ++$position,
                        'reviewed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }

        // Une dépense, une entrée hors vente, un apport ou un prélèvement du propriétaire, en ajout seul.
        Schema::create('finance_expenses', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('kind', 12)->comment('expense, income, owner_in, owner_out');
            $table->foreignId('account_id')->nullable()->comment('Null : payé avec le tiroir de la caisse')->constrained('finance_accounts')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('finance_categories')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('occurred_on')->comment('Jour de la dépense, dans le fuseau de la salle');
            $table->string('payee', 120)->nullable();
            $table->string('label', 200);
            $table->string('note', 255)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('source_type', 30)->nullable()->comment('cash_out : sortie de caisse reprise');
            $table->string('source_ref', 40)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('photo_added_at')->nullable();

            $table->unique(['source_type', 'source_ref'], 'idx_finance_expenses_source');
            $table->index(['branch_id', 'occurred_on']);
        });

        // La part de chaque salle d'une dépense répartie (une seule ligne quand elle n'est pas répartie).
        Schema::create('finance_expense_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->constrained('finance_expenses')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedTinyInteger('percent');
            $table->unsignedBigInteger('amount_minor');

            $table->unique(['expense_id', 'branch_id']);
        });

        // Une dépense annulée dans les 15 minutes (son écriture inverse est au registre).
        Schema::create('finance_expense_cancellations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->unique()->constrained('finance_expenses')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_expense_cancellations');
        Schema::dropIfExists('finance_expense_shares');
        Schema::dropIfExists('finance_expenses');
        Schema::dropIfExists('finance_categories');
    }
};
