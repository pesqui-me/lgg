<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // « Laisser entrer quand même » : une entrée sans droit (reason = let_in), avec ce que le
        // scan avait dit (verdict), le motif choisi (motive), un mot libre et le gérant qui l'a accordée.
        Schema::table('access_passages', function (Blueprint $table): void {
            $table->string('verdict', 20)->nullable()->after('reason')->comment('Laissé entrer : expired, none, blocked…');
            $table->string('motive', 20)->nullable()->after('verdict')->comment('Laissé entrer : renews, pays_on_exit, guest, other');
            $table->string('note', 200)->nullable()->after('motive');
            $table->foreignId('approved_by')->nullable()->after('created_by')->constrained('staff')->nullOnDelete()->comment('Gérant qui a tapé son code');
        });
    }

    public function down(): void
    {
        Schema::table('access_passages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['verdict', 'motive', 'note']);
        });
    }
};
