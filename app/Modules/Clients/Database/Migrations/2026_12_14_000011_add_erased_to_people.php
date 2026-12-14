<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Effacement à la demande du client : la fiche reste (code, ventes) sans rien de personnel.
        Schema::table('people', function (Blueprint $table): void {
            $table->dateTime('erased_at')->nullable()->after('merged_into_id')->comment('Données personnelles effacées');
            $table->foreignId('erased_by')->nullable()->after('erased_at')->constrained('staff')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('erased_by');
            $table->dropColumn('erased_at');
        });
    }
};
