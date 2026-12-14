<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pré-inscription faite par le client sur son téléphone (affiche à QR code). Elle attend
        // l'accueil 7 jours, puis s'efface ; reprise à l'accueil, elle devient une fiche et disparaît.
        Schema::create('pre_registrations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete()->comment('Club de l\'affiche');
            $table->char('code', 6)->unique()->comment('Code montré par le client à l\'accueil (QR « PRE-XXXXXX »)');
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 32)->comment('Au format de people.phone');
            $table->string('phone_key', 8)->comment('8 derniers chiffres, pour retrouver la pré-inscription au téléphone');
            $table->date('birth_date')->nullable();
            $table->boolean('whatsapp_offers')->default(false)->comment('Accepte de recevoir les offres du club sur WhatsApp');
            $table->string('photo_path', 190)->nullable()->comment('Selfie sur le disque privé, nom imprévisible');
            $table->dateTime('expires_at')->comment('Fin de validité (7 jours)');
            $table->timestamps();
            $table->index(['branch_id', 'phone_key'], 'idx_pre_registrations_branch_phone');
            $table->index('expires_at', 'idx_pre_registrations_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pre_registrations');
    }
};
