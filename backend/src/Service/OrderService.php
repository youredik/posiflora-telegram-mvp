<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Repository\OrderRepository;
use App\Service\Dto\OrderCreationResult;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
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

    /**
     * Creates an order with HTTP-level idempotency on (shop_id, number):
     * a repeated POST with the same number returns the existing order and
     * does not trigger a second Telegram notification.
     */
    public function createOrder(int $shopId, string $number, string $total, string $customerName): OrderCreationResult
    {
        $existing = $this->orderRepo->findByShopAndNumber($shopId, $number);
        if ($existing !== null) {
            return new OrderCreationResult($existing, OrderCreationResult::NOTIFY_SKIPPED);
        }

        $order = new Order($shopId, $number, $total, $customerName);
        try {
            $this->orderRepo->save($order);
        } catch (UniqueConstraintViolationException) {
            // Race condition — another request created the same (shop, number) concurrently.
            $existing = $this->orderRepo->findByShopAndNumber($shopId, $number);
            if ($existing !== null) {
                return new OrderCreationResult($existing, OrderCreationResult::NOTIFY_SKIPPED);
            }
            throw new \RuntimeException('order race resolution failed');
        }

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
