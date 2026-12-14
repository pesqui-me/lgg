<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Accords datés du client, canal par canal (offres WhatsApp, SMS, e-mail ; photo sur la carte).
        // Ajout seul : l'état du jour est la dernière ligne de chaque sorte.
        Schema::create('client_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->boolean('granted');
            $table->string('source', 20)->comment('desk, pre_registration, client');
            $table->dateTime('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('staff')->nullOnDelete();

            $table->index(['person_id', 'kind', 'recorded_at'], 'idx_client_consents_person_kind');
        });

        // L'accord WhatsApp de la pré-inscription devient la première ligne de l'historique.
        DB::table('people')->whereNotNull('whatsapp_offers_at')->orderBy('id')->select(['id', 'whatsapp_offers_at'])
            ->chunk(500, function ($people): void {
                DB::table('client_consents')->insert($people->map(fn (object $p): array => [
                    'person_id' => $p->id,
                    'kind' => 'offers_whatsapp',
                    'granted' => true,
                    'source' => 'pre_registration',
                    'recorded_at' => $p->whatsapp_offers_at,
                    'recorded_by' => null,
                ])->all());
            });

        Schema::table('people', function (Blueprint $table): void {
            $table->dropColumn('whatsapp_offers_at');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dateTime('whatsapp_offers_at')->nullable();
        });
        $latest = DB::table('client_consents')->where('kind', 'offers_whatsapp')->orderBy('recorded_at')->orderBy('id')->get();
        foreach ($latest->groupBy('person_id') as $personId => $rows) {
            $last = $rows->last();
            if ($last === null) {
                continue;
            }
            DB::table('people')->where('id', $personId)->update(['whatsapp_offers_at' => $last->granted ? $last->recorded_at : null]);
        }
        Schema::dropIfExists('client_consents');
    }
};
