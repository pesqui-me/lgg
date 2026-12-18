<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 Accès, PR 3 : ce que donne une formule à la porte. Ses heures d'accès (vide = toute
 * heure d'ouverture) et le nombre de visites par mois dans une autre salle que la sienne.
 * Les droits déjà vendus suivent la formule telle qu'elle est réglée aujourd'hui.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->json('access_slots')->nullable()->after('allow_pause')
                ->comment('Heures d\'accès [{"days":[1,2,3,4,5],"from":"06:00","to":"16:00"}] ; vide = toute heure');
            $table->unsignedTinyInteger('visits_elsewhere')->default(0)->after('access_slots')
                ->comment('Visites par mois dans une autre salle (formule d\'une seule salle)');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn(['access_slots', 'visits_elsewhere']);
        });
    }
};
