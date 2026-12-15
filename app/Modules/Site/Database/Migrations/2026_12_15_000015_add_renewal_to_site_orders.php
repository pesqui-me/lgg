<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 3 Abonnements, PR 4b : le client renouvelle son abonnement depuis le lien de sa carte.
 * La commande connaît sa fiche dès le départ (person_id) et s'active seule une fois payée,
 * « à la suite » de ce qui est déjà payé ; starts_on garde le premier jour ouvert (toute activation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->boolean('renewal')->default(false)->after('locale')->comment('Renouvellement depuis le lien de la carte');
            $table->date('starts_on')->nullable()->after('entitlement_id')->comment('Premier jour du droit ouvert');
        });
    }

    public function down(): void
    {
        Schema::table('site_orders', function (Blueprint $table): void {
            $table->dropColumn(['renewal', 'starts_on']);
        });
    }
};
