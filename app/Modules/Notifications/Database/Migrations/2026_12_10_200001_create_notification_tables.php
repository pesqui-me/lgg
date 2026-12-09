<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 120)->comment('Code de la règle par défaut surchargée');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete()
                ->comment('Null = surcharge de l\'organisation');
            $table->json('data')->comment('Champs surchargés (destinataires, seuil, canaux, moment…)');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['code', 'branch_id'], 'idx_notification_rules_code_branch');
        });

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->string('rule_code', 120);
            $table->json('channels')->nullable()->comment('Canaux choisis ; null = ceux de la règle');
            $table->boolean('is_muted')->default(false)->comment('Sans effet sur une règle obligatoire');
            $table->timestamps();

            $table->unique(['staff_id', 'rule_code'], 'idx_notification_preferences_staff_rule');
        });

        Schema::create('staff_notifications', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->string('rule_code', 120);
            $table->string('event_key', 120);
            $table->unsignedBigInteger('branch_id')->nullable()->comment('Succursale de l\'événement');
            $table->string('importance', 32);
            $table->json('data')->comment('Variables du message');
            $table->boolean('is_in_app')->default(true)->comment('Visible dans la cloche');
            $table->string('action_key', 120)->nullable()->comment('Élément à traiter partagé par tous les destinataires');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['staff_id', 'resolved_at', 'created_at'], 'idx_staff_notifications_inbox');
            $table->index('action_key', 'idx_staff_notifications_action');
            $table->index(['staff_id', 'rule_code', 'created_at'], 'idx_staff_notifications_grouping');
        });

        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_notification_id')->constrained('staff_notifications')->restrictOnDelete();
            $table->string('channel', 32);
            $table->string('status', 32)->comment('queued, sent, failed, skipped, grouped, digest');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 255)->nullable()->comment('Raison de l\'échec ou du saut');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'channel'], 'idx_notification_deliveries_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('staff_notifications');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_rules');
    }
};
