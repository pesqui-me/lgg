<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Réserver en ligne, payer à l'accueil : la date de réservation (le délai se calcule) et
        // l'alerte au gérant une fois le délai passé, envoyée une seule fois.
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->dateTime('reserved_at')->nullable()->after('paid_at');
            $table->dateTime('reservation_alerted_at')->nullable()->after('reserved_at');
            $table->index(['branch_id', 'reserved_at']);
        });
    }

    public function down(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->dropIndex(['branch_id', 'reserved_at']);
            $table->dropColumn(['reserved_at', 'reservation_alerted_at']);
        });
    }
};
