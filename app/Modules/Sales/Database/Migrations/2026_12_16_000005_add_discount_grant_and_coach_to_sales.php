<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            // Au-delà de ce que l'accueil accorde sans code : le gérant qui a tapé son code de poste.
            $table->foreignId('discount_approved_by')->nullable()->after('discount_reason')->constrained('staff')->nullOnDelete();
            // « Amené par » : le coach qui a fait venir le client (commissions au module Personnel).
            $table->foreignId('brought_by')->nullable()->after('created_by')->constrained('staff')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('discount_approved_by');
            $table->dropConstrainedForeignId('brought_by');
        });
    }
};
