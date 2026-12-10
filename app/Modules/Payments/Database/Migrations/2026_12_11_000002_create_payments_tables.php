<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('provider', 20)->nullable()->comment('Choisi par le client ; null tant qu\'il n\'a pas choisi');
            $table->string('provider_reference', 100)->nullable()->comment('Identifiant de la transaction chez le fournisseur');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 20)->default('pending');
            $table->string('description', 190);
            $table->string('purpose', 40)->comment('Ce qui est payé, ex. offer, test');
            $table->string('purpose_reference', 100)->nullable();
            $table->string('return_url', 500)->nullable()->comment('Où renvoyer le client après le paiement');
            $table->json('customer')->nullable()->comment('Nom, e-mail, téléphone saisis par le client');
            $table->json('metadata')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_reference'], 'idx_payments_provider_reference');
            $table->index(['branch_id', 'status', 'created_at'], 'idx_payments_branch_status');
        });

        // Journal en ajout seul de tout ce que les fournisseurs nous ont dit.
        Schema::create('payment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->string('provider', 20);
            $table->string('source', 20)->comment('start, return, webhook, check');
            $table->string('provider_status', 40)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
    }
};
