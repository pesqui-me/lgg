<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 Accès : le badge d'équipe. Chaque personne de l'équipe a un code à elle (QR sur son
 * téléphone ou badge imprimé) ; passé au scan, il note son arrivée ou son départ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table): void {
            $table->string('badge_code', 16)->nullable()->unique()->after('station_pin_set_at')
                ->comment('Code du badge d\'équipe (EQ-…), lu au scan');
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table): void {
            $table->dropUnique(['badge_code']);
            $table->dropColumn('badge_code');
        });
    }
};
