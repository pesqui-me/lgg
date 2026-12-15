<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            // La monnaie rendue en espèces : le reçu montre « Espèces reçues 20 000 F, rendu 3 765 F ».
            $table->unsignedBigInteger('change_minor')->default(0)->after('total_minor');
            // Le reçu envoyé au client par e-mail (null : pas encore, ou pas d'adresse).
            $table->timestamp('receipt_emailed_at')->nullable()->after('refund_reason');
        });

        // Chaque impression du reçu, en ajout seul : la première est l'original, les suivantes des duplicatas.
        Schema::create('sale_receipt_prints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->boolean('duplicate')->default(false);
            $table->foreignId('printed_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['sale_id', 'id'], 'idx_sale_receipt_prints_sale');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_receipt_prints');
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn(['change_minor', 'receipt_emailed_at']);
        });
    }
};
