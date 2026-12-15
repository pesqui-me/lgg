<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Chaque retour sur une vente, en ajout seul : une annulation dans les 15 minutes, ou un
        // remboursement (tout ou partie, ligne par ligne). La vente, elle, ne change pas.
        Schema::create('sale_refunds', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            // « cancel » (annulée par le vendeur dans les 15 minutes) ou « refund ».
            $table->string('kind', 10);
            // Ce que valent les articles rendus (remise reprise), et l'argent rendu au client
            // (moins, si la vente n'était pas soldée).
            $table->unsignedBigInteger('value_minor');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            // Par où l'argent sort ; null quand rien ne sort ou quand une annulation rend par les moyens payés.
            $table->string('method', 20)->nullable();
            $table->string('reference', 60)->nullable();
            $table->string('reason_key', 20);
            $table->string('reason', 255)->nullable();
            // Le gérant qui a tapé son code à l'accueil (null : le vendeur pouvait le faire lui-même).
            $table->foreignId('approved_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['sale_id', 'id'], 'idx_sale_refunds_sale');
            $table->index(['branch_id', 'created_at'], 'idx_sale_refunds_branch_created');
        });

        Schema::create('sale_refund_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_refund_id')->constrained('sale_refunds')->restrictOnDelete();
            $table->foreignId('sale_line_id')->constrained('sale_lines')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('value_minor');
            // Produit remis en stock (false : abîmé, il ne revient pas dans le stock).
            $table->boolean('restocked')->default(false);
            $table->index('sale_line_id', 'idx_sale_refund_lines_line');
        });

        // L'encaissement négatif d'un remboursement dit de quel retour il vient.
        Schema::table('sale_payments', function (Blueprint $table): void {
            $table->foreignId('sale_refund_id')->nullable()->after('reference')->constrained('sale_refunds')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sale_refund_id');
        });
        Schema::dropIfExists('sale_refund_lines');
        Schema::dropIfExists('sale_refunds');
    }
};
