<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TelegramSendLog;
use App\Enum\SendStatus;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TelegramSendLog>
 */
class TelegramSendLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TelegramSendLog::class);
    }

    public function findByShopAndOrder(int $shopId, int $orderId): ?TelegramSendLog
    {
        return $this->findOneBy(['shopId' => $shopId, 'orderId' => $orderId]);
    }

    public function save(TelegramSendLog $log): void
    {
        $em = $this->getEntityManager();
        $em->persist($log);
        $em->flush();
    }

    public function findLastSentByShop(int $shopId): ?TelegramSendLog
    {
        return $this->createQueryBuilder('l')
            ->where('l.shopId = :shopId')
            ->andWhere('l.status = :status')
            ->setParameter('shopId', $shopId)
            ->setParameter('status', SendStatus::SENT->value)
            ->orderBy('l.sentAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Count logs of given status for shop in the last $days days.
     */
    public function countByShopSince(int $shopId, SendStatus $status, DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('l.shopId = :shopId')
            ->andWhere('l.status = :status')
            ->andWhere('l.sentAt >= :since')
            ->setParameter('shopId', $shopId)
            ->setParameter('status', $status->value)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
