<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_integrations', function (Blueprint $table): void {
            $table->id();
            $table->string('integration_key', 32)->unique();
            $table->string('waba_id', 64);
            $table->string('phone_number_id', 64);
            $table->string('business_name')->nullable();
            $table->string('display_phone_number', 32)->nullable();
            $table->string('platform_type', 32)->nullable();
            $table->boolean('is_on_biz_app')->default(false);
            $table->string('status', 32)->default('pending');
            $table->longText('access_token');
            $table->timestamp('access_token_expires_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_webhook_received_at')->nullable();
            $table->string('last_webhook_field', 64)->nullable();
            $table->timestamps();

            $table->index(['status', 'integration_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_integrations');
    }
};
