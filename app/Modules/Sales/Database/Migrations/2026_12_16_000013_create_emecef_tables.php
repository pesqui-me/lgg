<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Factures normalisées (e-MECeF de la DGI du Bénin), une option coupée par défaut :
 * - le compte e-MECeF d'une salle (IFU, jeton chiffré, test ou production, groupe de taxe) ;
 * - chaque passage d'une facture par l'e-MECeF, en ajout seul : code MECeF/DGI, QR code,
 *   compteurs, NIM, ou l'erreur rendue. Le dernier passage dit où en est la facture.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emecef_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->unique()->constrained('branches')->restrictOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('mode', 12)->default('test');
            $table->string('ifu', 13);
            // Le jeton (JWT) donné par la DGI, chiffré par l'application.
            $table->text('token');
            $table->char('tax_group', 1)->default('E');
            $table->string('nim', 20)->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        Schema::create('sale_invoice_normalizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('sale_invoices')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            // confirmed : normalisée ; failed : refusée ou injoignable ; skipped : rien à faire.
            $table->string('status', 12);
            $table->string('mode', 12);
            $table->string('uid', 64)->nullable();
            $table->string('code', 64)->nullable();
            $table->text('qr_code')->nullable();
            $table->string('counters', 64)->nullable();
            $table->string('nim', 20)->nullable();
            $table->string('certified_at', 40)->nullable();
            $table->bigInteger('total_minor')->nullable();
            $table->string('error_code', 40)->nullable();
            $table->string('error_text', 300)->nullable();
            $table->dateTime('created_at');
            $table->index(['invoice_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_invoice_normalizations');
        Schema::dropIfExists('emecef_accounts');
    }
};
