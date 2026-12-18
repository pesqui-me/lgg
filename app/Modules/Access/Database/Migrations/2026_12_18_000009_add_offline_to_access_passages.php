<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 Accès, PR 7 : le poste d'accueil continue sans internet. Chaque passage vérifié hors
 * ligne porte l'identifiant donné par le poste (jamais noté deux fois) et l'heure où il est arrivé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_passages', function (Blueprint $table): void {
            $table->string('offline_id', 40)->nullable()->unique()->after('point_id')
                ->comment('Identifiant donné par le poste pour un passage vérifié hors ligne');
            $table->timestamp('synced_at')->nullable()->after('offline_id')
                ->comment('Arrivée au serveur d\'un passage vérifié hors ligne (UTC)');
        });
    }

    public function down(): void
    {
        Schema::table('access_passages', function (Blueprint $table): void {
            $table->dropUnique(['offline_id']);
            $table->dropColumn(['offline_id', 'synced_at']);
        });
    }
};
