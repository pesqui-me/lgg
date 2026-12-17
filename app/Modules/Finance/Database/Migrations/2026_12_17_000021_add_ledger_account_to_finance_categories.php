<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Le compte du plan comptable (SYSCOHADA) d'une catégorie, facultatif : il part dans l'export
        // pour le comptable. Vide : le comptable le choisit lui-même.
        Schema::table('finance_categories', function (Blueprint $table): void {
            $table->string('ledger_account', 12)->nullable()->after('position')->comment('Compte SYSCOHADA, facultatif');
        });
    }

    public function down(): void
    {
        Schema::table('finance_categories', function (Blueprint $table): void {
            $table->dropColumn('ledger_account');
        });
    }
};
