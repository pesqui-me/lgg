<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les endroits où l'argent se trouve : coffre, numéro Mobile Money, banque, service en ligne.
        Schema::create('finance_accounts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->nullable()->comment('Null : compte commun à toutes les salles')->constrained('branches')->restrictOnDelete();
            $table->string('kind', 20)->comment('safe, mobile_money, bank, online, other');
            $table->string('provider', 20)->nullable()->comment('mtn, moov, celtiis, kkiapay, fedapay');
            $table->json('name')->nullable()->comment('Traduisible {"fr": …} ; null pour « À ranger »');
            $table->string('detail', 60)->nullable()->comment('Numéro de téléphone ou de compte');
            $table->char('currency', 3);
            $table->boolean('managers_see')->default(true)->comment('Compte commun : les gérants le voient aussi');
            $table->boolean('unsorted')->default(false)->comment('Compte « À ranger » de la salle, créé par NOGYM');
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });

        // Le registre (règle 5 : ajout seul). Le solde d'un compte est la somme de ses lignes.
        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->comment('Salle d\'où vient l\'opération')->constrained('branches')->restrictOnDelete();
            $table->string('kind', 20)->comment('opening, sale, refund, online, sorted');
            $table->bigInteger('amount_minor')->comment('Signé : + entre, − sort');
            $table->char('currency', 3);
            $table->timestamp('occurred_at')->useCurrent()->comment('Quand l\'argent a bougé (UTC)');
            $table->string('source_type', 30)->nullable()->comment('sale_payment, online_payment, sort…');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('label', 160)->nullable()->comment('Référence lisible, ex. CAL-000418');
            $table->string('note', 255)->nullable();
            $table->ulid('group')->nullable()->comment('Relie les deux lignes d\'un déplacement');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            // Une même opération n'est jamais comptée deux fois sur un compte.
            $table->unique(['source_type', 'source_id', 'account_id'], 'idx_ledger_entries_source');
            $table->index(['account_id', 'occurred_at'], 'idx_ledger_entries_account');
        });

        // Où arrivent les paiements de la caisse : un compte par moyen, pour une salle ou pour toutes.
        Schema::create('finance_payment_routes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->comment('Null : toutes les salles')->constrained('branches')->restrictOnDelete();
            $table->string('method', 20)->comment('mobile_money, card, transfer, online');
            $table->foreignId('account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['method', 'branch_id'], 'idx_finance_routes_method');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_payment_routes');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('finance_accounts');
    }
};
