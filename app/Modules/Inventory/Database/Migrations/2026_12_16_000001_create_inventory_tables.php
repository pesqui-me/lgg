<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Le catalogue des produits, tenu par la direction pour toute l'organisation.
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 20)->unique()->comment('Code généré, ex. PRD-0001');
            $table->string('barcode', 64)->nullable()->unique()->comment('Code-barres imprimé sur le produit');
            $table->json('name')->comment('Traduisible {"fr": …}');
            $table->string('category', 20)->comment('drink, supplement, accessory, other');
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3);
            $table->unsignedInteger('low_stock_threshold')->default(0)->comment('Alerte quand le stock descend à ce nombre');
            $table->string('photo_path')->nullable()->comment('Disque privé');
            $table->timestamps();
            $table->softDeletes();
        });

        // Un inventaire : le gérant compte, les écarts deviennent des mouvements avec un motif.
        Schema::create('stock_counts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('counted_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->unsignedSmallInteger('products_counted');
            $table->unsignedSmallInteger('gaps');
            // useCurrent : sans défaut explicite, MariaDB 10.6 réécrirait la date à chaque mise à jour.
            $table->timestamp('created_at')->useCurrent();
        });

        // Le stock n'est jamais tapé : c'est la somme de ces mouvements (ajout seul).
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('kind', 20)->comment('receipt, count');
            $table->integer('quantity')->comment('Signé : + entre en stock, − sort');
            $table->unsignedBigInteger('unit_cost_minor')->nullable()->comment('Réception : coût d\'achat à l\'unité');
            $table->char('currency', 3)->nullable();
            $table->integer('counted')->nullable()->comment('Inventaire : nombre compté');
            $table->string('reason', 20)->nullable()->comment('Inventaire : breakage, expired, theft, error');
            $table->string('supplier', 120)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('stock_count_id')->nullable()->constrained('stock_counts')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['branch_id', 'product_id', 'created_at'], 'idx_stock_movements_branch_product');
        });

        // Une alerte de stock par produit, par salle et par jour, au plus.
        Schema::create('stock_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('kind', 10)->comment('low, negative');
            $table->date('day')->comment('Jour local de la succursale');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['branch_id', 'product_id', 'kind', 'day'], 'idx_stock_alerts_once_a_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('products');
    }
};
