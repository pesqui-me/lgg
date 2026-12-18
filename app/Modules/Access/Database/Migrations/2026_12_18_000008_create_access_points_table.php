<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 Accès, PR 6 : les points d'accès d'une salle en plus du poste d'accueil. Une borne
 * libre-service (tablette fixée à l'entrée, appairée par un code) ou un tourniquet (branché plus
 * tard). Chaque passage dit par quel point il est venu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_points', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('kind', 16)->comment('kiosk (tablette), turnstile (tourniquet)');
            $table->string('direction', 8)->default('both')->comment('in, out ou both');
            $table->char('device_hash', 64)->nullable()->unique()->comment('SHA-256 du jeton de la tablette appairée');
            $table->string('pairing_code', 12)->nullable()->unique()->comment('Code à taper sur la tablette, valable 30 minutes');
            $table->dateTime('pairing_expires_at')->nullable();
            $table->dateTime('paired_at')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('disabled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
            $table->index(['branch_id', 'kind']);
        });

        Schema::table('access_passages', function (Blueprint $table): void {
            $table->foreignId('point_id')->nullable()->after('source')
                ->comment('Le point d\'accès (borne, tourniquet) ; vide = poste d\'accueil')
                ->constrained('access_points')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('access_passages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('point_id');
        });
        Schema::dropIfExists('access_points');
    }
};
