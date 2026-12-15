<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 2 Offres : une offre (« Illimité ») se vend en plusieurs durées (1, 3, 6, 12 mois) ou
 * tailles de carnet (5, 10, 20 séances). La durée devient l'unité vendue, avec son code et ses prix.
 *
 * Chaque offre existante reçoit une durée qui reprend son identifiant public et son code : les
 * liens d'achat, les commandes en ligne et les ventes passées continuent de la retrouver.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_durations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('offer_id')->constrained('offers')->restrictOnDelete();
            $table->string('code', 40)->unique()->comment('Code généré, ex. ILLIMITE-3M, CARNET-10');
            $table->unsignedSmallInteger('duration_value')->nullable()->comment('Durée, ou validité d\'un carnet');
            $table->string('duration_unit', 10)->nullable()->comment('day, week, month, year');
            $table->unsignedSmallInteger('sessions')->nullable()->comment('Nombre de séances (carnet)');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('offers', function (Blueprint $table): void {
            $table->dateTime('code_locked_at')->nullable()->after('code')->comment('Première vente : le code ne change plus');
            $table->string('status', 12)->default('on_sale')->after('kind')->comment('draft, on_sale');
            $table->boolean('allow_pause')->default(true)->after('all_branches_access')->comment('Abonnement : pause permise');
        });

        Schema::table('offer_prices', function (Blueprint $table): void {
            $table->foreignId('offer_duration_id')->nullable()->after('offer_id')->constrained('offer_durations')->restrictOnDelete();
            // La clé étrangère offer_id garde son index quand l'unicité (offre, succursale) disparaît.
            $table->index('offer_id', 'idx_offer_prices_offer');
        });

        $now = now();
        foreach (DB::table('offers')->orderBy('id')->get() as $offer) {
            $durationId = DB::table('offer_durations')->insertGetId([
                'public_id' => $offer->public_id,
                'offer_id' => $offer->id,
                'code' => $offer->code,
                'duration_value' => $offer->kind === 'single' ? null : $offer->duration_value,
                'duration_unit' => $offer->kind === 'single' ? null : $offer->duration_unit,
                'sessions' => $offer->kind === 'pass' ? $offer->sessions : null,
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('offer_prices')->where('offer_id', $offer->id)->update(['offer_duration_id' => $durationId]);
            // Code choisi à la main, peut-être déjà imprimé ou vendu : il ne bouge plus.
            DB::table('offers')->where('id', $offer->id)->update(['code_locked_at' => $now]);
        }

        Schema::table('offer_prices', function (Blueprint $table): void {
            $table->dropUnique('idx_offer_prices_offer_branch');
            $table->unique(['offer_duration_id', 'branch_id'], 'idx_offer_prices_duration_branch');
        });

        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn(['duration_value', 'duration_unit', 'sessions']);
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->unsignedSmallInteger('duration_value')->nullable();
            $table->string('duration_unit', 10)->nullable();
            $table->unsignedSmallInteger('sessions')->nullable();
        });

        foreach (DB::table('offer_durations')->whereNull('deleted_at')->orderBy('sort_order')->orderBy('id')->get() as $duration) {
            DB::table('offers')->where('id', $duration->offer_id)->whereNull('duration_value')->whereNull('sessions')->update([
                'duration_value' => $duration->duration_value,
                'duration_unit' => $duration->duration_unit,
                'sessions' => $duration->sessions,
            ]);
        }

        // Une seule ligne de prix par offre et succursale : on garde la première durée.
        $keep = DB::table('offer_prices')->selectRaw('min(id) as id')->groupBy('offer_id', 'branch_id')->pluck('id');
        DB::table('offer_prices')->whereNotIn('id', $keep)->delete();

        // MariaDB refuse de retirer un index qu'une clé étrangère utilise : la clé part d'abord.
        Schema::table('offer_prices', function (Blueprint $table): void {
            $table->dropForeign(['offer_duration_id']);
        });
        Schema::table('offer_prices', function (Blueprint $table): void {
            $table->dropUnique('idx_offer_prices_duration_branch');
            $table->dropColumn('offer_duration_id');
            $table->unique(['offer_id', 'branch_id'], 'idx_offer_prices_offer_branch');
        });
        Schema::table('offer_prices', function (Blueprint $table): void {
            $table->dropIndex('idx_offer_prices_offer');
        });
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn(['code_locked_at', 'status', 'allow_pause']);
        });
        Schema::dropIfExists('offer_durations');
    }
};
