<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Notes de l'équipe sur un client. Une note « à savoir » (épinglée, ou un rappel arrivé à sa
        // date) s'affiche en tête de la fiche, au scan et à la caisse ; les autres restent dans le
        // journal. Chaque note a son public : toute l'équipe, les coachs ou la direction.
        Schema::create('client_notes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->text('body');
            $table->dateTime('pinned_at')->nullable()->comment('Note « à savoir », montrée en tête de fiche');
            $table->string('audience', 16)->default('team')->comment('team, coaches ou management : qui lit la note');
            $table->date('remind_on')->nullable()->comment('Rappel daté : « à savoir » à partir de ce jour, jusqu\'à « Fait »');
            $table->dateTime('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->softDeletes();

            $table->index(['person_id', 'created_at'], 'idx_client_notes_person');
        });

        // Le champ unique « notes internes » devient une note « à savoir » : rien n'est perdu, et la
        // fiche n'a plus qu'un endroit pour les notes.
        $now = CarbonImmutable::now();
        // lazyById : les fiches vidées au fil de l'eau ne décalent pas la lecture suivante.
        DB::table('people')->whereNotNull('notes')->where('notes', '!=', '')
            ->lazyById(500)
            ->each(function (object $person) use ($now): void {
                DB::table('client_notes')->insert([
                    'public_id' => strtolower((string) Str::ulid()),
                    'person_id' => $person->id,
                    'body' => $person->notes,
                    'pinned_at' => $now,
                    'created_by' => null,
                    'created_at' => $person->updated_at ?? $now,
                    'updated_at' => $now,
                ]);
                DB::table('people')->where('id', $person->id)->update(['notes' => null]);
            });
    }

    public function down(): void
    {
        // Retour arrière : les notes reviennent dans le champ unique, de la plus ancienne à la plus récente.
        DB::table('client_notes')->whereNull('deleted_at')->orderBy('person_id')->orderBy('created_at')->get()
            ->groupBy('person_id')
            ->each(function ($notes, int|string $personId): void {
                DB::table('people')->where('id', (int) $personId)->update(['notes' => $notes->pluck('body')->implode("\n\n")]);
            });
        Schema::dropIfExists('client_notes');
    }
};
