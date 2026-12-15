<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Le point du lundi : une ligne par succursale et par semaine, posée par le premier passage
        // de la tâche planifiée qui l'envoie (l'unicité empêche un second envoi). Les chiffres ne
        // sont pas gardés : la page du point les recalcule.
        Schema::create('entitlement_weekly_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->date('week_starts_on')->comment('Lundi de la semaine résumée (jour local)');
            $table->boolean('notified')->default(false)->comment('Faux : semaine sans rien à dire, personne n\'a été prévenu');
            $table->timestamps();

            $table->unique(['branch_id', 'week_starts_on'], 'uq_entitlement_weekly_reports');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_weekly_reports');
    }
};
