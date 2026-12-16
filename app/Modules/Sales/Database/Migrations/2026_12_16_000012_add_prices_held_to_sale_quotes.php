<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pro-forma à prix garantis : ses prix (formules, produits, frais d'inscription) valent jusqu'à la
 * fin de sa validité. Les pro-formas déjà faits restent au prix du jour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_quotes', function (Blueprint $table): void {
            $table->boolean('prices_held')->default(false)->after('valid_until');
        });
    }

    public function down(): void
    {
        Schema::table('sale_quotes', function (Blueprint $table): void {
            $table->dropColumn('prices_held');
        });
    }
};
