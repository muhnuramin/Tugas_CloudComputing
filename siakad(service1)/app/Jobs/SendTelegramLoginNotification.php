<?php

namespace App\Jobs;

use App\Services\TelegramGatewayService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class SendTelegramLoginNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $timeout = 30;

    public string $idempotencyKey;

    public function __construct(public string $message)
    {
        $this->idempotencyKey = (string) Str::uuid();
    }

    public function handle(TelegramGatewayService $telegramGateway): void
    {
        $chatId = config('services.telegram.notification_chat_id');

        if (! $chatId) {
            throw new InvalidArgumentException('Telegram notification chat ID must be configured.');
        }

        $message = 'Notifikasi login LMS: '.$this->message;

        if (! $telegramGateway->sendMessage(
            $chatId,
            $message,
            null,
            'general',
            $this->idempotencyKey,
        )) {
            throw new RuntimeException('Telegram login notification could not be delivered.');
        }
    }

    public function backoff(): array
    {
        return [5, 15, 30];
    }
}
