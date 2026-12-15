<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ce qu'un client relancé a répondu, noté par l'accueil sur Relances : il va renouveler
        // (aujourd'hui, cette semaine, en ligne), il faut le rappeler (un jour), ou il ne renouvelle
        // pas (un motif). Une seule réponse active par droit ; « Modifier » la retire (cleared_at)
        // sans l'effacer. Le droit revient dans la liste le jour follow_up_on, s'il n'a pas été
        // renouvelé entre-temps.
        Schema::create('renewal_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entitlement_id')->constrained('entitlements')->restrictOnDelete();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('answer', 16)->comment('will_renew, call_back, not_renewing');
            $table->string('detail', 16)->nullable()->comment('Quand (today, this_week, online) ou motif (price, health…) ; motif effacé avec le client');
            $table->date('follow_up_on')->nullable()->comment('Jour où le droit revient dans « Finit bientôt »');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('cleared_at')->nullable()->comment('Réponse modifiée ou retirée');
            $table->foreignId('cleared_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'cleared_at', 'created_at'], 'idx_renewal_answers_branch');
            $table->index(['entitlement_id', 'cleared_at'], 'idx_renewal_answers_right');
            $table->index('person_id', 'idx_renewal_answers_person');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('renewal_answers');
    }
};
