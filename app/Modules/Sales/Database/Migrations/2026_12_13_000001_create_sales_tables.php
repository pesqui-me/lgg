<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vente au comptoir. Le statut (payée, partielle, remboursée) se calcule à partir des paiements.
        Schema::create('sales', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedInteger('number')->comment('Numéro de vente, suivi dans la succursale');
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->string('discount_reason', 300)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_reason', 500)->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'number'], 'idx_sales_branch_number');
            $table->index(['branch_id', 'created_at'], 'idx_sales_branch_created');
            $table->index(['person_id', 'created_at'], 'idx_sales_person_created');
        });

        Schema::create('sale_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->foreignId('offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->string('offer_code', 40)->comment('Figé à la vente');
            $table->string('label', 190)->comment('Figé à la vente');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('total_minor');
            $table->date('starts_on')->nullable();
            $table->foreignId('entitlement_id')->nullable()->constrained('entitlements')->nullOnDelete();
            $table->timestamps();
        });

        // Encaissements au comptoir, en ajout seul. Un remboursement est une ligne négative.
        Schema::create('sale_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('method', 20)->comment('cash, mobile_money, card, transfer, online');
            $table->bigInteger('amount_minor')->comment('Négatif pour un remboursement');
            $table->char('currency', 3);
            $table->string('reference', 100)->nullable()->comment('Ex. référence Mobile Money');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['branch_id', 'created_at'], 'idx_sale_payments_branch_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
    }
};
