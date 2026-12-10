<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fiche client unique pour toute l'organisation : un code, toutes les succursales.
        Schema::create('people', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 20)->nullable()->unique()->comment('Code client, donné à la création (préfixe + numéro)');
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 32)->nullable()->comment('Tel que saisi, nettoyé');
            $table->string('phone_key', 12)->nullable()->comment('8 derniers chiffres, pour repérer les doublons');
            $table->string('email', 190)->nullable();
            $table->date('birth_date')->nullable();
            $table->char('gender', 1)->nullable()->comment('f, m ou x');
            $table->foreignId('home_branch_id')->nullable()->constrained('branches')->nullOnDelete()->comment('Succursale d\'inscription');
            $table->text('notes')->nullable();
            $table->foreignId('merged_into_id')->nullable()->constrained('people')->nullOnDelete()->comment('Doublon fusionné dans cette fiche');
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['last_name', 'first_name'], 'idx_people_name');
            $table->index('phone_key', 'idx_people_phone_key');
            $table->index('email', 'idx_people_email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('people');
    }
};
