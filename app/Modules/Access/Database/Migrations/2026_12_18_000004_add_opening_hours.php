<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 Accès, PR 3 : les horaires d'ouverture de chaque salle, jour par jour (sans ligne :
 * 6 h – 22 h). Hors de ces heures une carte reste acceptée ; le passage est marqué
 * « hors horaires » dans le journal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday')->comment('1 = lundi … 7 = dimanche (ISO)');
            $table->boolean('is_open')->default(true);
            $table->char('opens', 5)->default('06:00')->comment('Heure locale HH:MM');
            $table->char('closes', 5)->default('22:00')->comment('Heure locale HH:MM, 24:00 = minuit');
            $table->foreignId('updated_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
            $table->unique(['branch_id', 'weekday']);
        });

        Schema::table('access_passages', function (Blueprint $table): void {
            $table->boolean('off_hours')->default(false)->after('reason')->comment('Passé en dehors des horaires d\'ouverture');
        });
    }

    public function down(): void
    {
        Schema::table('access_passages', function (Blueprint $table): void {
            $table->dropColumn('off_hours');
        });
        Schema::dropIfExists('access_hours');
    }
};
