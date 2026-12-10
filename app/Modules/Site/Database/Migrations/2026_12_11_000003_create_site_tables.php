<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Textes du site saisis dans le « Studio du site », par langue.
        Schema::create('site_contents', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 60)->unique();
            $table->json('content')->comment('Traduisible {"fr": …}');
            $table->timestamps();
        });

        // Achats faits sur le site. Le prix est figé au moment de la commande.
        Schema::create('site_orders', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 12)->unique()->comment('Code court donné au client');
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('offer_public_id', 26);
            $table->string('offer_code', 40);
            $table->string('offer_name', 190);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('customer_name', 120);
            $table->string('customer_email', 190);
            $table->string('customer_phone', 40);
            $table->string('locale', 5);
            $table->string('payment_public_id', 26)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'paid_at'], 'idx_site_orders_branch_paid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_orders');
        Schema::dropIfExists('site_contents');
    }
};
