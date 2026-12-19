<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 Accès, PR 8b : les passages de l'équipe. Un badge d'équipe passé au scan note
 * l'arrivée, le suivant le départ. Les heures (paie) viendront avec le module Équipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_staff_passages', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('staff_id')->constrained('staff');
            $table->string('kind', 8)->comment('in (arrivée) ou out (départ)');
            $table->string('source', 16);
            $table->foreignId('point_id')->nullable()->constrained('access_points')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('happened_at')->useCurrent();
            $table->index(['branch_id', 'happened_at']);
            $table->index(['staff_id', 'happened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_staff_passages');
    }
};
