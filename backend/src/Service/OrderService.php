<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Repository\OrderRepository;
use App\Service\Dto\OrderCreationResult;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class OrderService
{
    public function __construct(
        private readonly OrderRepository $orderRepo,
        private readonly TelegramNotificationService $notifier,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function createOrder(int $shopId, string $number, string $total, string $customerName): OrderCreationResult
    {
        $order = new Order($shopId, $number, $total, $customerName);
        $this->orderRepo->save($order);

        // Telegram failures must NOT block order creation — wrap and log.
        try {
            $notifyStatus = $this->notifier->notifyOrderCreated($order);
        } catch (\Throwable $e) {
            $this->logger->error('telegram notification threw, order still created', [
                'shop_id' => $shopId,
                'order_id' => $order->getId(),
                'error' => $e->getMessage(),
            ]);
            $notifyStatus = OrderCreationResult::NOTIFY_FAILED;
        }

        return new OrderCreationResult($order, $notifyStatus);
    }
}
