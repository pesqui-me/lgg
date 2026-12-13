<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table): void {
            $table->string('station_pin')->nullable()->after('password')
                ->comment('Empreinte du code de poste (4 à 6 chiffres), jamais le code');
            $table->timestamp('station_pin_set_at')->nullable()->after('station_pin');
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table): void {
            $table->dropColumn(['station_pin', 'station_pin_set_at']);
        });
    }
};
