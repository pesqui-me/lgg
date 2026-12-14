<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dateTime('whatsapp_offers_at')->nullable()->after('source')->comment('Accord du client pour recevoir les offres sur WhatsApp (date de l\'accord)');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dropColumn('whatsapp_offers_at');
        });
    }
};
