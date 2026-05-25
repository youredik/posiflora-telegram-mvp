<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TelegramIntegrationRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TelegramIntegrationRepository::class)]
#[ORM\Table(name: 'telegram_integrations')]
#[ORM\UniqueConstraint(name: 'telegram_integrations_shop_id_unique', columns: ['shop_id'])]
#[ORM\HasLifecycleCallbacks]
class TelegramIntegration
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'shop_id')]
    private int $shopId;

    #[ORM\Column(name: 'bot_token', type: 'text')]
    private string $botToken;

    #[ORM\Column(name: 'chat_id', type: 'text')]
    private string $chatId;

    #[ORM\Column]
    private bool $enabled = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(int $shopId, string $botToken, string $chatId, bool $enabled = true)
    {
        $this->shopId = $shopId;
        $this->botToken = $botToken;
        $this->chatId = $chatId;
        $this->enabled = $enabled;
        $this->createdAt = new DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    public function update(string $botToken, string $chatId, bool $enabled): void
    {
        $this->botToken = $botToken;
        $this->chatId = $chatId;
        $this->enabled = $enabled;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getShopId(): int { return $this->shopId; }
    public function getBotToken(): string { return $this->botToken; }
    public function getChatId(): string { return $this->chatId; }
    public function isEnabled(): bool { return $this->enabled; }
    public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): DateTimeImmutable { return $this->updatedAt; }
}
