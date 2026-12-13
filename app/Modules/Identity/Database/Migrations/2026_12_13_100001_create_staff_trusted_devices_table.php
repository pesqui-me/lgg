<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_trusted_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique()->comment('SHA-256 du jeton gardé dans le cookie, jamais le jeton');
            $table->string('label', 160)->nullable()->comment('Navigateur et système, pour reconnaître l\'appareil');
            $table->timestamp('last_used_at')->nullable();
            // DATETIME : MariaDB refuse un TIMESTAMP NOT NULL sans valeur par défaut (mode strict).
            $table->dateTime('expires_at')->comment('30 jours après la confiance accordée');
            $table->timestamps();

            $table->index(['staff_id', 'expires_at'], 'idx_staff_trusted_devices_staff_expires');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_trusted_devices');
    }
};
