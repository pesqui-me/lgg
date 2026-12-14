<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Photo privée (jamais sur le disque public) et champs « plus tard » de l'inscription express.
        Schema::table('people', function (Blueprint $table): void {
            $table->string('photo_path', 190)->nullable()->after('gender')->comment('Chemin sur le disque privé, nom imprévisible');
            $table->dateTime('photo_at')->nullable()->after('photo_path')->comment('Dernier changement de photo (version de l\'adresse)');
            $table->string('emergency_name', 120)->nullable()->after('photo_at')->comment('Personne à prévenir en cas de malaise');
            $table->string('emergency_phone', 32)->nullable()->after('emergency_name')->comment('Son téléphone, au format de people.phone');
            $table->foreignId('referrer_id')->nullable()->after('emergency_phone')->constrained('people')->nullOnDelete()->comment('Parrain');
            $table->string('source', 20)->nullable()->after('referrer_id')->comment('Comment le client a connu le club');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referrer_id');
            $table->dropColumn(['photo_path', 'photo_at', 'emergency_name', 'emergency_phone', 'source']);
        });
    }
};
