<?php

declare(strict_types=1);

namespace App\Service\Dto;

use App\Entity\Order;

final class OrderCreationResult
{
    public const NOTIFY_SENT = 'sent';
    public const NOTIFY_FAILED = 'failed';
    public const NOTIFY_SKIPPED = 'skipped';

    public function __construct(
        public readonly Order $order,
        public readonly string $notifyStatus,
    ) {
    }
}
