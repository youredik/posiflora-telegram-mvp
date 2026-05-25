<?php

declare(strict_types=1);

namespace App\Service;

final class ChatIdMasker
{
    public static function mask(string $chatId): string
    {
        $len = strlen($chatId);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return substr($chatId, 0, 2) . str_repeat('*', max(0, $len - 4)) . substr($chatId, -2);
    }
}
