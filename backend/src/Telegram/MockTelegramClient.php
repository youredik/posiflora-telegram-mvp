<?php

declare(strict_types=1);

namespace App\Telegram;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Mock client — does not call Telegram API. Useful for local dev and tests.
 * To switch to real sending, set TELEGRAM_MODE=real in env.
 */
final class MockTelegramClient implements TelegramClientInterface
{
    public function __construct(
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function sendMessage(string $botToken, string $chatId, string $text): TelegramSendResult
    {
        // Never log bot_token in plaintext.
        $this->logger->info('[MockTelegram] sendMessage', [
            'chat_id' => self::maskChatId($chatId),
            'text' => $text,
        ]);

        return TelegramSendResult::ok();
    }

    private static function maskChatId(string $chatId): string
    {
        $len = strlen($chatId);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return substr($chatId, 0, 2) . str_repeat('*', max(0, $len - 4)) . substr($chatId, -2);
    }
}
