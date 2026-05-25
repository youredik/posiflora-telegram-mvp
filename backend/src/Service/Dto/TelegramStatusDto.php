<?php

declare(strict_types=1);

namespace App\Service\Dto;

use DateTimeImmutable;

final class TelegramStatusDto
{
    public function __construct(
        public readonly bool $enabled,
        public readonly ?string $chatIdMasked,
        public readonly ?DateTimeImmutable $lastSentAt,
        public readonly int $sentCount7d,
        public readonly int $failedCount7d,
    ) {
    }

    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'chatId' => $this->chatIdMasked,
            'lastSentAt' => $this->lastSentAt?->format(DATE_ATOM),
            'sentCount' => $this->sentCount7d,
            'failedCount' => $this->failedCount7d,
        ];
    }
}
