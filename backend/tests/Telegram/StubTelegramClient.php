<?php

declare(strict_types=1);

namespace App\Tests\Telegram;

use App\Telegram\TelegramClientInterface;
use App\Telegram\TelegramSendResult;

/**
 * Test stub for TelegramClient. Records calls; switchable success/failure.
 */
final class StubTelegramClient implements TelegramClientInterface
{
    public bool $shouldSucceed = true;
    public ?string $errorMessage = null;
    /** @var list<array{token:string, chat:string, text:string}> */
    public array $calls = [];

    public function sendMessage(string $botToken, string $chatId, string $text): TelegramSendResult
    {
        $this->calls[] = ['token' => $botToken, 'chat' => $chatId, 'text' => $text];

        return $this->shouldSucceed
            ? TelegramSendResult::ok()
            : TelegramSendResult::fail($this->errorMessage ?? 'stub failure');
    }
}
