<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les moments de relance atteints par un droit (fin dans 7 jours, la veille, fini depuis
        // 3 jours, fin de pause, carnet presque fini) et ce qui en est sorti : e-mail parti, client
        // sans e-mail, rappel coupé par la direction. Une ligne par moment et par droit (due_on =
        // jour de fin, de reprise ou de début du carnet) : jamais deux fois le même rappel. Aucun
        // texte ni adresse n'est gardé ici.
        Schema::create('entitlement_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entitlement_id')->constrained('entitlements')->restrictOnDelete();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('kind', 24)->comment('ends_soon, ends_tomorrow, ended, pause_ends, pass_low');
            $table->date('due_on')->comment('Jour de fin, de reprise ou début du carnet : la clé du moment');
            $table->string('status', 16)->comment('queued, sent, no_email, off, failed');
            $table->string('error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['entitlement_id', 'kind', 'due_on'], 'idx_entitlement_reminders_once');
            $table->index(['branch_id', 'created_at'], 'idx_entitlement_reminders_branch');
            $table->index(['person_id', 'created_at'], 'idx_entitlement_reminders_person');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_reminders');
    }
};
