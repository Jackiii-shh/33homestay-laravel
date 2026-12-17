<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            !Schema::hasColumn('conversations', 'user_id')
            && Schema::hasColumn('conversations', 'active_wa_id')
        ) {
            Schema::table('conversations', function (Blueprint $table): void {
                if (Schema::hasIndex('conversations', 'conversations_active_wa_id_unique')) {
                    $table->dropUnique('conversations_active_wa_id_unique');
                }

                $table->dropColumn('active_wa_id');
            });
        }

        $addUserId = !Schema::hasColumn('conversations', 'user_id');
        Schema::table('conversations', function (Blueprint $table) use ($addUserId): void {
            $table->string('wa_id', 32)->nullable()->change();
            if ($addUserId) {
                $table->string('user_id', 160)->nullable();
            }
        });

        if (!Schema::hasColumn('conversations', 'active_wa_id')) {
            Schema::table('conversations', function (Blueprint $table): void {
                $table->string('active_wa_id', 32)
                    ->nullable()
                    ->virtualAs("CASE WHEN status <> 'closed' THEN wa_id ELSE NULL END");
            });
        }

        if (!Schema::hasColumn('conversations', 'active_user_id')) {
            Schema::table('conversations', function (Blueprint $table): void {
                $table->string('active_user_id', 160)
                    ->nullable()
                    ->virtualAs("CASE WHEN status <> 'closed' THEN user_id ELSE NULL END");
            });
        }

        if (!Schema::hasIndex('conversations', 'conversations_active_wa_id_unique')) {
            Schema::table('conversations', function (Blueprint $table): void {
                $table->unique('active_wa_id', 'conversations_active_wa_id_unique');
            });
        }

        if (!Schema::hasIndex('conversations', 'conversations_active_user_id_unique')) {
            Schema::table('conversations', function (Blueprint $table): void {
                $table->unique('active_user_id', 'conversations_active_user_id_unique');
            });
        }

        if (!Schema::hasIndex('conversations', 'conversations_user_id_index')) {
            Schema::table('conversations', function (Blueprint $table): void {
                $table->index('user_id');
            });
        }

        Schema::table('whatsapp_integrations', function (Blueprint $table): void {
            $table->timestamp('coexistence_connected_at')->nullable();
            $table->string('contacts_sync_status', 24)->default('not_requested');
            $table->string('contacts_sync_request_id')->nullable();
            $table->timestamp('contacts_sync_requested_at')->nullable();
            $table->timestamp('contacts_sync_consented_at')->nullable();
            $table->foreignId('contacts_sync_consented_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('history_sync_status', 24)->default('not_requested');
            $table->string('history_sync_request_id')->nullable();
            $table->unsignedTinyInteger('history_sync_progress')->nullable();
            $table->timestamp('history_sync_requested_at')->nullable();
            $table->timestamp('history_sync_consented_at')->nullable();
            $table->foreignId('history_sync_consented_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('whatsapp_contacts', function (Blueprint $table): void {
            $table->id();
            $table->string('waba_id', 64);
            $table->string('phone_number_id', 64);
            $table->string('user_id', 160);
            $table->string('parent_user_id', 160)->nullable();
            $table->longText('phone_number')->nullable();
            $table->longText('first_name')->nullable();
            $table->longText('full_name')->nullable();
            $table->longText('username')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['waba_id', 'phone_number_id', 'user_id'],
                'whatsapp_contacts_account_user_unique'
            );
        });

        Schema::create('whatsapp_webhook_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('waba_id', 64);
            $table->string('phone_number_id', 64);
            $table->string('field', 32);
            $table->longText('payload')->nullable();
            $table->string('status', 24)->default('queued');
            $table->unsignedInteger('processed_items')->default(0);
            $table->string('error_type', 120)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'field']);
        });

        Schema::create('jobs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    public function down(): void
    {
        if (
            DB::table('conversations')->whereNotNull('user_id')->exists() ||
            DB::table('conversations')->whereNull('wa_id')->exists() ||
            DB::table('whatsapp_contacts')->exists() ||
            DB::table('whatsapp_webhook_batches')->exists() ||
            DB::table('jobs')->exists()
        ) {
            throw new RuntimeException(
                'Coexistence sync data exists; refusing to discard it during rollback.'
            );
        }

        Schema::dropIfExists('whatsapp_webhook_batches');
        Schema::dropIfExists('whatsapp_contacts');

        Schema::table('whatsapp_integrations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('contacts_sync_consented_by');
            $table->dropConstrainedForeignId('history_sync_consented_by');
            $table->dropColumn([
                'contacts_sync_status',
                'coexistence_connected_at',
                'contacts_sync_request_id',
                'contacts_sync_requested_at',
                'contacts_sync_consented_at',
                'history_sync_status',
                'history_sync_request_id',
                'history_sync_progress',
                'history_sync_requested_at',
                'history_sync_consented_at',
            ]);
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropUnique('conversations_active_wa_id_unique');
            $table->dropUnique('conversations_active_user_id_unique');
            $table->dropIndex(['user_id']);
            $table->dropColumn(['active_wa_id', 'active_user_id', 'user_id']);
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->string('wa_id', 32)->nullable(false)->change();
            $table->string('active_wa_id', 32)
                ->nullable()
                ->virtualAs("CASE WHEN status <> 'closed' THEN wa_id ELSE NULL END");
            $table->unique('active_wa_id', 'conversations_active_wa_id_unique');
        });

        Schema::dropIfExists('jobs');
    }
};
