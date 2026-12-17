<?php

namespace App\Jobs;

use App\Models\WhatsAppWebhookBatch;
use App\Services\WhatsAppCoexistenceWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessWhatsAppCoexistenceWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @var array<int,int>
     */
    public array $backoff = [30, 120, 300];

    public function __construct(public readonly int $batchId)
    {
    }

    public function handle(WhatsAppCoexistenceWebhookService $processor): void
    {
        $batch = WhatsAppWebhookBatch::query()->findOrFail($this->batchId);

        if ($batch->status === 'processed') {
            return;
        }

        $batch->forceFill([
            'status' => 'processing',
            'error_type' => null,
        ])->save();

        $processedItems = $processor->process($batch);

        $batch->forceFill([
            'status' => 'processed',
            'processed_items' => $processedItems,
            'payload' => null,
            'processed_at' => now(),
            'error_type' => null,
        ])->save();
    }

    public function failed(Throwable $exception): void
    {
        WhatsAppWebhookBatch::query()
            ->whereKey($this->batchId)
            ->where('status', '<>', 'processed')
            ->update([
                'status' => 'failed',
                'error_type' => class_basename($exception),
                'updated_at' => now(),
            ]);

        Log::error('WhatsApp coexistence webhook batch processing failed.', [
            'batch_id' => $this->batchId,
            'error_type' => class_basename($exception),
        ]);
    }
}
