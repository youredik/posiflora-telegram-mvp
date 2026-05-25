<?php

declare(strict_types=1);

namespace App\Telegram;

final class TelegramClientFactory
{
    public function __construct(
        private readonly string $mode,
        private readonly MockTelegramClient $mock,
        private readonly RealTelegramClient $real,
    ) {
    }

    public function create(): TelegramClientInterface
    {
        return match (strtolower($this->mode)) {
            'real' => $this->real,
            default => $this->mock,
        };
    }
}
