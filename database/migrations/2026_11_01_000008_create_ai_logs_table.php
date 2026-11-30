<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_logs', function (Blueprint $table) {
            $table->id();
            // intent_classify | rag_answer | booking_extract | chatbot
            $table->string('service_type', 40)->index();
            // Masukan yang sudah disensor nomor teleponnya (tanpa PII nomor telepon)
            $table->text('input_text');
            // Ringkasan keluaran JSON / teks dari layanan AI
            $table->text('output_payload')->nullable();
            // success | fallback | error
            $table->string('status', 20)->default('success')->index();
            // Lama respons dalam milidetik (ms)
            $table->unsignedInteger('response_time_ms')->default(0);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_logs');
    }
};
