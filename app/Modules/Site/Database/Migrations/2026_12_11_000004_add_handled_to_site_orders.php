<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->timestamp('handled_at')->nullable()->after('paid_at')->comment('Client reçu à l\'accueil, accès activé');
            $table->unsignedBigInteger('handled_by')->nullable()->after('handled_at')->comment('Membre du personnel');
        });
    }

    public function down(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->dropColumn(['handled_at', 'handled_by']);
        });
    }
};
