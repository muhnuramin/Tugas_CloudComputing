<?php

namespace App\Jobs;

use App\Services\TelegramGatewayService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SendTelegramNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 15;

    public string $idempotencyKey;

    public function __construct(
        public string $chatId,
        public string $message,
        public ?string $parseMode = null,
    ) {
        $this->idempotencyKey = (string) Str::uuid();
    }

    public function handle(TelegramGatewayService $telegramGateway): void
    {
        if (! $telegramGateway->sendMessage(
            $this->chatId,
            $this->message,
            $this->parseMode,
            'personal',
            $this->idempotencyKey,
        )) {
            throw new RuntimeException('Telegram notification delivery failed.');
        }
    }

    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Telegram notification permanently failed.', [
            'error' => $exception->getMessage(),
        ]);
    }
}
