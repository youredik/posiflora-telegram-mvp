<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Shop;
use App\Entity\TelegramIntegration;
use App\Enum\SendStatus;
use App\Repository\TelegramSendLogRepository;
use App\Service\Dto\OrderCreationResult;
use App\Service\OrderService;
use App\Service\TelegramIntegrationService;
use App\Telegram\TelegramClientInterface;
use App\Tests\Telegram\StubTelegramClient;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class OrderServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private OrderService $orderService;
    private StubTelegramClient $stubClient;
    private TelegramSendLogRepository $sendLogRepo;
    private int $shopId;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $this->em = $container->get(EntityManagerInterface::class);

        // Reset schema for test isolation
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        // Replace TelegramClient with our stub BEFORE pulling dependent services
        $this->stubClient = new StubTelegramClient();
        $container->set(TelegramClientInterface::class, $this->stubClient);

        $this->orderService = $container->get(OrderService::class);
        $this->sendLogRepo = $container->get(TelegramSendLogRepository::class);

        // Seed: one shop with enabled integration
        $shop = new Shop('Test Shop');
        $this->em->persist($shop);
        $this->em->flush();
        $this->shopId = $shop->getId();

        /** @var TelegramIntegrationService $integrationService */
        $integrationService = $container->get(TelegramIntegrationService::class);
        $integrationService->upsert($this->shopId, '123:test-token', '987654321', true);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        parent::tearDown();
    }

    public function testOrderCreationSendsTelegramAndLogsSent(): void
    {
        $this->stubClient->shouldSucceed = true;

        $result = $this->orderService->createOrder($this->shopId, 'A-1005', '2490', 'Анна');

        self::assertSame(OrderCreationResult::NOTIFY_SENT, $result->notifyStatus);
        self::assertCount(1, $this->stubClient->calls);
        self::assertSame('987654321', $this->stubClient->calls[0]['chat']);
        self::assertStringContainsString('A-1005', $this->stubClient->calls[0]['text']);
        self::assertStringContainsString('Анна', $this->stubClient->calls[0]['text']);

        $log = $this->sendLogRepo->findByShopAndOrder($this->shopId, $result->order->getId());
        self::assertNotNull($log);
        self::assertSame(SendStatus::SENT, $log->getStatus());
        self::assertNull($log->getError());
    }

    public function testIdempotencyDoesNotResendOrDuplicateLogs(): void
    {
        $this->stubClient->shouldSucceed = true;

        $first = $this->orderService->createOrder($this->shopId, 'A-2001', '1000', 'Виктор');
        self::assertSame(OrderCreationResult::NOTIFY_SENT, $first->notifyStatus);

        // Simulate a re-trigger for the same order via the notification service directly
        /** @var \App\Service\TelegramNotificationService $notifier */
        $notifier = self::getContainer()->get(\App\Service\TelegramNotificationService::class);
        $secondStatus = $notifier->notifyOrderCreated($first->order);

        self::assertSame(OrderCreationResult::NOTIFY_SKIPPED, $secondStatus);
        self::assertCount(1, $this->stubClient->calls, 'Telegram must not be called twice for the same order');

        $logs = $this->sendLogRepo->findBy(['shopId' => $this->shopId, 'orderId' => $first->order->getId()]);
        self::assertCount(1, $logs, 'telegram_send_log must contain exactly one entry per (shop, order)');
    }

    public function testTelegramFailureDoesNotBlockOrderCreationAndLogsFailed(): void
    {
        $this->stubClient->shouldSucceed = false;
        $this->stubClient->errorMessage = 'bad chat_id';

        $result = $this->orderService->createOrder($this->shopId, 'A-3001', '5000', 'Павел');

        self::assertSame(OrderCreationResult::NOTIFY_FAILED, $result->notifyStatus);
        self::assertNotNull($result->order->getId(), 'order must be persisted even if Telegram fails');

        $log = $this->sendLogRepo->findByShopAndOrder($this->shopId, $result->order->getId());
        self::assertNotNull($log);
        self::assertSame(SendStatus::FAILED, $log->getStatus());
        self::assertSame('bad chat_id', $log->getError());
    }

    public function testRepeatedPostWithSameNumberDoesNotCreateDuplicateOrder(): void
    {
        $this->stubClient->shouldSucceed = true;

        $first = $this->orderService->createOrder($this->shopId, 'A-5001', '700', 'Ольга');
        self::assertSame(OrderCreationResult::NOTIFY_SENT, $first->notifyStatus);

        $second = $this->orderService->createOrder($this->shopId, 'A-5001', '700', 'Ольга');

        self::assertSame($first->order->getId(), $second->order->getId(), 'same (shop, number) must return existing order');
        self::assertSame(OrderCreationResult::NOTIFY_SKIPPED, $second->notifyStatus, 'second call must not notify');
        self::assertCount(1, $this->stubClient->calls, 'Telegram must be called once per unique (shop, number)');
    }

    public function testDisabledIntegrationSkipsNotification(): void
    {
        // Toggle integration off
        /** @var TelegramIntegrationService $integrationService */
        $integrationService = self::getContainer()->get(TelegramIntegrationService::class);
        $integrationService->upsert($this->shopId, '123:test-token', '987654321', false);

        $result = $this->orderService->createOrder($this->shopId, 'A-4001', '300', 'Светлана');

        self::assertSame(OrderCreationResult::NOTIFY_SKIPPED, $result->notifyStatus);
        self::assertCount(0, $this->stubClient->calls);

        $log = $this->sendLogRepo->findByShopAndOrder($this->shopId, $result->order->getId());
        self::assertNull($log, 'no log row when integration is disabled');
    }
}
