<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // « Nouveau lien » : la carte sur téléphone change d'adresse (lien perdu ou partagé), l'ancien
        // ne marche plus. La fiche et le journal disent quand et par qui.
        Schema::table('people', function (Blueprint $table): void {
            $table->dateTime('card_renewed_at')->nullable()->after('card_token');
            $table->foreignId('card_renewed_by')->nullable()->after('card_renewed_at')->constrained('staff')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('card_renewed_by');
            $table->dropColumn('card_renewed_at');
        });
    }
};
