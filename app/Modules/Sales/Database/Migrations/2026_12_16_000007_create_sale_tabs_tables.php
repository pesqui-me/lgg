<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // L'ardoise d'un client dans une salle : les produits pris sans payer. Chaque passage est une
        // vente non payée qui la porte (sales.tab_id) ; ce qui reste dû se calcule, rien n'est stocké.
        // Une ardoise soldée le reste : la suivante s'ouvre au prochain produit.
        Schema::create('sale_tabs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->char('currency', 3);
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            // Le dernier rappel envoyé au client par e-mail.
            $table->timestamp('reminded_at')->nullable();
            // La dernière fois que le gérant a été prévenu d'un ajout refusé (plafond) : une fois par jour.
            $table->timestamp('alerted_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['branch_id', 'person_id'], 'idx_sale_tabs_branch_person');
            $table->index(['branch_id', 'created_at'], 'idx_sale_tabs_branch_created');
        });

        // Un règlement de l'ardoise, en ajout seul : un moyen, un montant, réparti sur les ventes
        // de l'ardoise, les plus anciennes d'abord (un encaissement par vente).
        Schema::create('sale_tab_payments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tab_id')->constrained('sale_tabs')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('method', 20);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tab_id', 'id'], 'idx_sale_tab_payments_tab');
            $table->index(['branch_id', 'created_at'], 'idx_sale_tab_payments_branch_created');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->foreignId('tab_id')->nullable()->after('person_id')->constrained('sale_tabs')->restrictOnDelete();
        });

        // L'encaissement d'une vente dit de quel règlement d'ardoise il vient.
        Schema::table('sale_payments', function (Blueprint $table): void {
            $table->foreignId('tab_payment_id')->nullable()->after('sale_refund_id')->constrained('sale_tab_payments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tab_payment_id');
        });
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tab_id');
        });
        Schema::dropIfExists('sale_tab_payments');
        Schema::dropIfExists('sale_tabs');
    }
};
