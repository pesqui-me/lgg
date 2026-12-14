<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lien de la carte sur téléphone (/carte/{jeton}), aussi dans le QR code du verso. Donné à la
        // première carte imprimée ou envoyée ; vidé quand la fiche est anonymisée.
        Schema::table('people', function (Blueprint $table): void {
            $table->string('card_token', 32)->nullable()->unique()->after('code');
        });

        // Chaque carte imprimée ou envoyée : la fiche le montre (« imprimée le 12 déc. »), le
        // journal aussi, et la page des cartes propose le format et l'emplacement suivants.
        Schema::create('client_card_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('method', 16)->comment('card (imprimante à cartes), sheet (planche A4), whatsapp');
            $table->unsignedTinyInteger('slot')->nullable()->comment('Emplacement sur la planche A4, de 1 à 10');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->dateTime('created_at');

            $table->index(['person_id', 'id'], 'idx_card_deliveries_person');
            $table->index(['branch_id', 'method', 'id'], 'idx_card_deliveries_branch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_card_deliveries');
        Schema::table('people', function (Blueprint $table): void {
            $table->dropUnique(['card_token']);
            $table->dropColumn('card_token');
        });
    }
};
