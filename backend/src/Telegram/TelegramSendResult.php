<?php

declare(strict_types=1);

namespace App\Telegram;

final class TelegramSendResult
{
    public function __construct(
        public readonly bool $success,
        public readonly ?string $error = null,
    ) {
    }

    public static function ok(): self
    {
        return new self(true);
    }

    public static function fail(string $error): self
    {
        return new self(false, $error);
    }
}
