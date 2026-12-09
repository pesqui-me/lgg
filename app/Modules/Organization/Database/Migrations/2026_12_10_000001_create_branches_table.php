<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique()->comment('Identifiant exposé (URL, API)');
            $table->string('code', 16)->unique()->comment('Code court affiché, ex. CAL');
            $table->string('name', 120)->comment('Nom de la succursale (nom propre, non traduit)');
            $table->string('timezone', 64)->comment('Fuseau IANA pour l\'affichage des dates');
            $table->string('city', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('phone', 32)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
