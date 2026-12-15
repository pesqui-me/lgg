<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sur MariaDB 10.6 (explicit_defaults_for_timestamp désactivé), la première colonne timestamp
 * d'une table, sans défaut explicite, reçoit ON UPDATE CURRENT_TIMESTAMP : la moindre modification
 * d'un paiement (choix du fournisseur, statut) ramenait son expiration à l'instant même. Un défaut
 * explicite retire cette mise à jour automatique. SQLite n'est pas concerné.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::table('payments', function (Blueprint $table): void {
            $table->timestamp('expires_at')->useCurrent()->change();
        });

        Schema::table('payment_events', function (Blueprint $table): void {
            $table->timestamp('created_at')->useCurrent()->change();
        });
    }

    public function down(): void
    {
        // Rien à rétablir : l'ancienne mise à jour automatique était un défaut.
    }
};
