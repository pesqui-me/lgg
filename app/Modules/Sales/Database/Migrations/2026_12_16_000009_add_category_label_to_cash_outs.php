<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une catégorie de sortie ajoutée par la direction (Réglages › Caisse) : la sortie est notée
        // « Autre » et garde le nom de la catégorie, même si elle est retirée plus tard.
        Schema::table('cash_outs', function (Blueprint $table): void {
            $table->json('category_label')->nullable()->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('cash_outs', function (Blueprint $table): void {
            $table->dropColumn('category_label');
        });
    }
};
