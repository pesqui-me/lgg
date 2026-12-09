<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 32)->comment('organization | branch | person');
            $table->unsignedBigInteger('scope_id')->default(0)->comment('0 pour l\'organisation, sinon id de la succursale ou de la personne');
            $table->string('key', 120)->comment('Clé déclarée par un module, ex. organization.currency');
            $table->json('value')->comment('Valeur validée par la déclaration du réglage');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('Membre du personnel auteur du changement');
            $table->timestamps();

            $table->unique(['scope', 'scope_id', 'key'], 'idx_settings_scope_key');
            $table->index('key', 'idx_settings_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
