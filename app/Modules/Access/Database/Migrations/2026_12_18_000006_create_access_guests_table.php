<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 6 Accès, PR 4 : les invités. Un membre dont la formule inclut des invités entre avec
 * quelqu'un ; l'invité devient un client (fiche créée avec son téléphone) à relancer, et son
 * entrée est un passage du journal (reason = guest).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_guests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('people')->comment('Le membre qui invite');
            $table->foreignId('guest_id')->constrained('people')->comment('L\'invité, client à relancer');
            $table->foreignId('passage_id')->nullable()->constrained('access_passages')->nullOnDelete()->comment('Son entrée au journal');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('happened_at')->useCurrent();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->index(['member_id', 'happened_at']);
            $table->index(['branch_id', 'happened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_guests');
    }
};
