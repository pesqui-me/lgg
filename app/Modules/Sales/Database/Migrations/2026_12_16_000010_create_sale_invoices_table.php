<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les factures tirées d'une vente et les avoirs qui les annulent, en ajout seul : une facture
        // émise est figée (lignes, montants, en-tête et client recopiés au moment de l'émission).
        // Numéro par salle, par sorte et par année : CAL-F-2026-0007, CAL-A-2026-0001.
        Schema::create('sale_invoices', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            // invoice : facture ; credit : avoir qui annule la facture cancels_id.
            $table->string('kind', 10);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('number');
            $table->foreignId('cancels_id')->nullable()->constrained('sale_invoices')->restrictOnDelete();
            $table->string('customer_name', 120);
            $table->string('customer_tax_id', 40)->nullable();
            $table->string('customer_address', 200)->nullable();
            $table->string('customer_email', 190)->nullable();
            // Le client de la salle pour qui l'entreprise paie (« Koffi Mensah (LG000231) »).
            $table->string('beneficiary', 160)->nullable();
            // [{label, detail, amount_minor}] : lignes, remise, retours ; négatives sur un avoir.
            $table->json('lines');
            $table->bigInteger('total_minor');
            $table->char('currency', 3);
            $table->string('words', 300)->nullable();
            $table->string('payment_note', 200)->nullable();
            // L'en-tête de la salle au moment de l'émission : nom, salle, téléphone, IFU, message du bas.
            $table->json('issuer');
            // Le motif d'un avoir.
            $table->string('reason', 200)->nullable();
            $table->string('locale', 8);
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['branch_id', 'kind', 'year', 'number'], 'uq_sale_invoices_number');
            $table->index(['sale_id', 'id'], 'idx_sale_invoices_sale');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_invoices');
    }
};
