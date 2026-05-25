<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TelegramIntegration;
use App\Enum\SendStatus;
use App\Repository\TelegramIntegrationRepository;
use App\Repository\TelegramSendLogRepository;
use App\Service\Dto\TelegramStatusDto;
use DateTimeImmutable;

final class TelegramIntegrationService
{
    public function __construct(
        private readonly TelegramIntegrationRepository $integrationRepo,
        private readonly TelegramSendLogRepository $sendLogRepo,
    ) {
    }

    /**
     * Upsert telegram integration by shopId. Creates new or updates existing.
     */
    public function upsert(int $shopId, string $botToken, string $chatId, bool $enabled): TelegramIntegration
    {
        $existing = $this->integrationRepo->findByShopId($shopId);

        if ($existing !== null) {
            $existing->update($botToken, $chatId, $enabled);
            $this->integrationRepo->save($existing);
            return $existing;
        }

        $integration = new TelegramIntegration($shopId, $botToken, $chatId, $enabled);
        $this->integrationRepo->save($integration);
        return $integration;
    }

    public function getStatus(int $shopId): TelegramStatusDto
    {
        $integration = $this->integrationRepo->findByShopId($shopId);
        if ($integration === null) {
            return new TelegramStatusDto(
                enabled: false,
                chatIdMasked: null,
                lastSentAt: null,
                sentCount7d: 0,
                failedCount7d: 0,
            );
        }

        $sevenDaysAgo = (new DateTimeImmutable())->modify('-7 days');
        $lastSent = $this->sendLogRepo->findLastSentByShop($shopId);

        return new TelegramStatusDto(
            enabled: $integration->isEnabled(),
            chatIdMasked: ChatIdMasker::mask($integration->getChatId()),
            lastSentAt: $lastSent?->getSentAt(),
            sentCount7d: $this->sendLogRepo->countByShopSince($shopId, SendStatus::SENT, $sevenDaysAgo),
            failedCount7d: $this->sendLogRepo->countByShopSince($shopId, SendStatus::FAILED, $sevenDaysAgo),
        );
    }
}
