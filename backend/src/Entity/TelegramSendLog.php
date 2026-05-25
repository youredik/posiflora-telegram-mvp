<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\SendStatus;
use App\Repository\TelegramSendLogRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TelegramSendLogRepository::class)]
#[ORM\Table(name: 'telegram_send_log')]
#[ORM\UniqueConstraint(name: 'telegram_send_log_shop_order_unique', columns: ['shop_id', 'order_id'])]
class TelegramSendLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'shop_id')]
    private int $shopId;

    #[ORM\Column(name: 'order_id')]
    private int $orderId;

    #[ORM\Column(type: 'text')]
    private string $message;

    #[ORM\Column(type: 'string', length: 16, enumType: SendStatus::class)]
    private SendStatus $status;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $error = null;

    #[ORM\Column(name: 'sent_at', type: 'datetime_immutable')]
    private DateTimeImmutable $sentAt;

    public function __construct(
        int $shopId,
        int $orderId,
        string $message,
        SendStatus $status,
        ?string $error = null
    ) {
        $this->shopId = $shopId;
        $this->orderId = $orderId;
        $this->message = $message;
        $this->status = $status;
        $this->error = $error;
        $this->sentAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getShopId(): int { return $this->shopId; }
    public function getOrderId(): int { return $this->orderId; }
    public function getMessage(): string { return $this->message; }
    public function getStatus(): SendStatus { return $this->status; }
    public function getError(): ?string { return $this->error; }
    public function getSentAt(): DateTimeImmutable { return $this->sentAt; }
}
