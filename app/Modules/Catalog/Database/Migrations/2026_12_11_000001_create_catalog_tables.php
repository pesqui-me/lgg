<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 40)->unique()->comment('Code court, ex. MENS, TRIM, SEANCE');
            $table->json('name')->comment('Traduisible {"fr": …}');
            $table->json('description')->nullable()->comment('Traduisible');
            $table->string('kind', 20)->comment('membership, pass, single');
            $table->unsignedSmallInteger('duration_value')->nullable()->comment('Durée ou validité');
            $table->string('duration_unit', 10)->nullable()->comment('day, week, month, year');
            $table->unsignedSmallInteger('sessions')->nullable()->comment('Nombre de séances (carnet)');
            $table->boolean('all_branches_access')->default(false)
                ->comment('Faux = accès à la succursale d\'achat seulement');
            $table->boolean('is_public')->default(true)->comment('Visible et achetable sur le site');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('offer_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained('offers')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->boolean('is_available')->default(true)->comment('Vendue dans cette succursale');
            $table->timestamps();

            $table->unique(['offer_id', 'branch_id'], 'idx_offer_prices_offer_branch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_prices');
        Schema::dropIfExists('offers');
    }
};
