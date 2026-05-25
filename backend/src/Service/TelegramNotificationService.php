<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Entity\TelegramSendLog;
use App\Enum\SendStatus;
use App\Repository\TelegramIntegrationRepository;
use App\Repository\TelegramSendLogRepository;
use App\Service\Dto\OrderCreationResult;
use App\Telegram\TelegramClientInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Sends Telegram notification for an order, with idempotency on (shopId, orderId).
 *
 * Idempotency guarantee:
 *  1) Pre-check the send log for existing record — if present, skip.
 *  2) Insert SENT/FAILED record after send; rely on the unique constraint
 *     as a second safety net for concurrent insertions.
 */
final class TelegramNotificationService
{
    public function __construct(
        private readonly TelegramIntegrationRepository $integrationRepo,
        private readonly TelegramSendLogRepository $sendLogRepo,
        private readonly TelegramClientInterface $telegramClient,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @return string one of OrderCreationResult::NOTIFY_*
     */
    public function notifyOrderCreated(Order $order): string
    {
        $shopId = $order->getShopId();
        $orderId = $order->getId();
        if ($orderId === null) {
            throw new \LogicException('Order must be persisted before notification.');
        }

        // Idempotency #1 — has this pair already been processed?
        $existing = $this->sendLogRepo->findByShopAndOrder($shopId, $orderId);
        if ($existing !== null) {
            return OrderCreationResult::NOTIFY_SKIPPED;
        }

        $integration = $this->integrationRepo->findByShopId($shopId);
        if ($integration === null || !$integration->isEnabled()) {
            return OrderCreationResult::NOTIFY_SKIPPED;
        }

        $text = $this->formatMessage($order);
        $result = $this->telegramClient->sendMessage(
            $integration->getBotToken(),
            $integration->getChatId(),
            $text,
        );

        $log = new TelegramSendLog(
            shopId: $shopId,
            orderId: $orderId,
            message: $text,
            status: $result->success ? SendStatus::SENT : SendStatus::FAILED,
            error: $result->error,
        );

        // Idempotency #2 — concurrent inserts collapse to one via unique constraint.
        try {
            $this->sendLogRepo->save($log);
        } catch (UniqueConstraintViolationException $e) {
            $this->logger->info('telegram send log collision (idempotent skip)', [
                'shop_id' => $shopId,
                'order_id' => $orderId,
            ]);
            return OrderCreationResult::NOTIFY_SKIPPED;
        }

        return $result->success ? OrderCreationResult::NOTIFY_SENT : OrderCreationResult::NOTIFY_FAILED;
    }

    private function formatMessage(Order $order): string
    {
        return sprintf(
            'Новый заказ %s на сумму %s ₽, клиент %s',
            $order->getNumber(),
            $this->formatTotal($order->getTotal()),
            $order->getCustomerName(),
        );
    }

    private function formatTotal(string $total): string
    {
        // Trim trailing zeros / dot for nicer display: "2490.00" -> "2490".
        if (str_contains($total, '.')) {
            $total = rtrim(rtrim($total, '0'), '.');
        }
        return $total;
    }
}
