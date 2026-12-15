<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Client de passage : une boisson ou un accessoire se vend sans fiche client.
        Schema::table('sales', function (Blueprint $table): void {
            $table->unsignedBigInteger('person_id')->nullable()->change();
        });

        // Ligne de produit (panier mixte) : le produit est figé à la vente, par son identifiant public
        // et son code, sans lien vers les tables du stock.
        Schema::table('sale_lines', function (Blueprint $table): void {
            $table->string('product_ref', 26)->nullable()->after('entitlement_id');
            $table->string('product_code', 20)->nullable()->after('product_ref');
            $table->index('product_ref', 'idx_sale_lines_product');
        });
    }

    public function down(): void
    {
        Schema::table('sale_lines', function (Blueprint $table): void {
            $table->dropIndex('idx_sale_lines_product');
            $table->dropColumn(['product_ref', 'product_code']);
        });
    }
};
