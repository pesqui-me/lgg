<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Images du site téléversées dans le Studio, déjà recadrées et allégées en WebP.
        Schema::create('site_images', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 60)->unique()->comment('Emplacement : hero, about, club:12…');
            $table->json('variants')->comment('{"largeur": "chemin sur le disque public"}');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->foreignId('updated_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_images');
    }
};
