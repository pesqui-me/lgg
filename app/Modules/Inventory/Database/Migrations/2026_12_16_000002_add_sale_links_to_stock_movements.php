<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une vente (ou son remboursement) fait bouger le stock : on garde sa référence lisible
        // (« CAL-000418 ») et l'identifiant public de la vente, sans lien vers les tables des ventes.
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->string('reference', 40)->nullable()->after('note');
            $table->string('source_id', 26)->nullable()->after('reference');
            $table->index('source_id', 'idx_stock_movements_source');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropIndex('idx_stock_movements_source');
            $table->dropColumn(['reference', 'source_id']);
        });
    }
};
