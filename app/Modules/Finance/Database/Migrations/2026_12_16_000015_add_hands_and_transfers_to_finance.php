<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // « En main » : l'argent remis à une personne à la fermeture de caisse, tant qu'elle ne l'a pas déposé.
        Schema::table('finance_accounts', function (Blueprint $table): void {
            $table->foreignId('holder_id')->nullable()->after('unsorted')->comment('Compte « en main » : la personne qui garde l\'argent')->constrained('staff')->restrictOnDelete();
        });

        // Un virement entre deux comptes. Arrivé ou annulé se lit dans le registre, rien n'est stocké.
        Schema::create('finance_transfers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('from_account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('fee_minor')->default(0)->comment('Frais pris sur le compte de départ');
            $table->char('currency', 3);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        // Un comptage du coffre : ce qui était compté, ce que NOGYM attendait.
        Schema::create('finance_counts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('counted_minor');
            $table->bigInteger('expected_minor');
            $table->char('currency', 3);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        // Une alerte par compte et par jour, au plus (argent gardé trop longtemps).
        Schema::create('finance_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->string('kind', 20)->comment('held');
            $table->date('day')->comment('Jour local de la salle');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['account_id', 'kind', 'day'], 'idx_finance_alerts_once_a_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_alerts');
        Schema::dropIfExists('finance_counts');
        Schema::dropIfExists('finance_transfers');
        Schema::table('finance_accounts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('holder_id');
        });
    }
};
