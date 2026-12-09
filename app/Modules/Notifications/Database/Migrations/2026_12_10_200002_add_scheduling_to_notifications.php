<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_deliveries', function (Blueprint $table): void {
            $table->timestamp('available_at')->nullable()->after('status')
                ->comment('Envoi retardé jusqu\'à la fin des heures calmes');
        });

        Schema::table('staff_notifications', function (Blueprint $table): void {
            $table->timestamp('escalated_at')->nullable()->after('resolved_at')
                ->comment('Élément à traiter transmis au niveau au-dessus');
        });
    }

    public function down(): void
    {
        Schema::table('notification_deliveries', fn (Blueprint $table) => $table->dropColumn('available_at'));
        Schema::table('staff_notifications', fn (Blueprint $table) => $table->dropColumn('escalated_at'));
    }
};
