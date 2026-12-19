<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La page publique d'un club : son repère, sa position, l'affluence montrée ou non.
        Schema::create('site_clubs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->unique()->constrained('branches')->cascadeOnDelete();
            $table->json('landmark')->nullable()->comment('Repère, par langue : « Face au campus de l\'UAC »');
            $table->string('latitude', 12)->nullable()->comment('Degrés décimaux, texte : pas de flottant');
            $table->string('longitude', 12)->nullable();
            $table->boolean('show_crowd')->default(false)->comment('Affluence publique, coupée par défaut');
            $table->foreignId('updated_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_clubs');
    }
};
