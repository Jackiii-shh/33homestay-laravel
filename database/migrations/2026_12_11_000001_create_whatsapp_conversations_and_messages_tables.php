<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('wa_id', 32);
            $table->string('customer_name')->nullable();
            $table->string('status', 20)->default('open');
            $table->string('handling_mode', 20)->default('ai');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->string('active_wa_id', 32)
                ->nullable()
                ->storedAs("CASE WHEN status <> 'closed' THEN wa_id ELSE NULL END");
            $table->unique('active_wa_id', 'conversations_active_wa_id_unique');
            $table->index('wa_id');
            $table->index(['status', 'last_message_at']);
            $table->index(['handling_mode', 'status']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('whatsapp_message_id')->nullable()->unique();
            $table->string('direction', 20);
            $table->string('sender_type', 20);
            $table->string('message_type', 20)->default('text');
            $table->text('message_body')->nullable();
            $table->string('status', 20)->default('received');
            $table->json('metadata')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
