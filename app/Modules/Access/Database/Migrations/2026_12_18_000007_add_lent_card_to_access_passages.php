<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 Accès, PR 5 : une entrée notée alors que la même carte vient de passer dans une autre
 * salle (ou que le client y est encore) est signalée « carte prêtée ? », jamais bloquée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_passages', function (Blueprint $table): void {
            $table->foreignId('lent_from_id')->nullable()->after('off_hours')
                ->comment('Entrée de la même carte dans une autre salle, juste avant : carte prêtée ?')
                ->constrained('access_passages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('access_passages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lent_from_id');
        });
    }
};
