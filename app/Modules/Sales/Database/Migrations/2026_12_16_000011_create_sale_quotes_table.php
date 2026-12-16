<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les pro-formas faits à la caisse : rien n'est encaissé, la caisse ne bouge pas. Le papier est
        // figé (lignes, total, en-tête, entreprise) ; le panier est gardé pour « Transformer en vente ».
        // Numéro par salle et par année : CAL-P-2026-0012. Valable 30 jours (valid_until, jour de la salle).
        Schema::create('sale_quotes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('number');
            // Le client de la salle (null : client de passage, des produits seulement).
            $table->unsignedBigInteger('person_id')->nullable();
            $table->date('valid_until');
            $table->string('customer_name', 120);
            $table->string('customer_tax_id', 40)->nullable();
            $table->string('customer_address', 200)->nullable();
            $table->string('customer_email', 190)->nullable();
            $table->string('beneficiary', 160)->nullable();
            // [{label, detail, amount_minor}] : lignes, frais d'inscription, remise.
            $table->json('lines');
            $table->bigInteger('total_minor');
            $table->char('currency', 3);
            $table->string('words', 300)->nullable();
            $table->json('issuer');
            // Le panier à remettre à la caisse : offres, produits, remise, code promo, coach, note.
            $table->json('cart');
            $table->string('locale', 8);
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->unique(['branch_id', 'year', 'number'], 'uq_sale_quotes_number');
            $table->index(['branch_id', 'id'], 'idx_sale_quotes_branch');
            $table->index(['person_id', 'id'], 'idx_sale_quotes_person');
        });

        // La vente tirée d'un pro-forma : une seule par pro-forma.
        Schema::table('sales', function (Blueprint $table): void {
            $table->foreignId('quote_id')->nullable()->unique()->constrained('sale_quotes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('quote_id');
        });
        Schema::dropIfExists('sale_quotes');
    }
};
