<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // À l'activation, la commande en ligne est rattachée à une fiche client et à son droit d'accès.
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->foreignId('person_id')->nullable()->after('locale')->constrained('people')->nullOnDelete();
            $table->foreignId('entitlement_id')->nullable()->after('person_id')->constrained('entitlements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('entitlement_id');
            $table->dropConstrainedForeignId('person_id');
        });
    }
};
