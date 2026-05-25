<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ShopRepository;
use App\Service\ChatIdMasker;
use App\Service\TelegramIntegrationService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class TelegramController
{
    public function __construct(
        private readonly TelegramIntegrationService $integrationService,
        private readonly ShopRepository $shopRepo,
    ) {
    }

    #[Route('/shops/{shopId}/telegram/connect', name: 'telegram_connect', methods: ['POST'], requirements: ['shopId' => '\d+'])]
    public function connect(int $shopId, Request $request): JsonResponse
    {
        if ($this->shopRepo->find($shopId) === null) {
            return $this->error('not_found', sprintf('shop %d not found', $shopId), 404);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return $this->error('validation', 'invalid JSON body', 400);
        }

        $errors = $this->validateConnectPayload($payload);
        if ($errors !== []) {
            return $this->error('validation', 'invalid payload', 400, $errors);
        }

        $integration = $this->integrationService->upsert(
            $shopId,
            (string) $payload['botToken'],
            (string) $payload['chatId'],
            (bool) ($payload['enabled'] ?? true),
        );

        // Intentionally do not return botToken (write-only secret) and mask chatId.
        return new JsonResponse([
            'id' => $integration->getId(),
            'shopId' => $integration->getShopId(),
            'chatId' => ChatIdMasker::mask($integration->getChatId()),
            'enabled' => $integration->isEnabled(),
            'createdAt' => $integration->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $integration->getUpdatedAt()->format(DATE_ATOM),
        ]);
    }

    #[Route('/shops/{shopId}/telegram/status', name: 'telegram_status', methods: ['GET'], requirements: ['shopId' => '\d+'])]
    public function status(int $shopId): JsonResponse
    {
        if ($this->shopRepo->find($shopId) === null) {
            return $this->error('not_found', sprintf('shop %d not found', $shopId), 404);
        }

        $status = $this->integrationService->getStatus($shopId);
        return new JsonResponse($status->toArray());
    }

    /**
     * @return array<string, string>
     */
    private function validateConnectPayload(array $payload): array
    {
        $errors = [];
        foreach (['botToken', 'chatId'] as $field) {
            $value = $payload[$field] ?? null;
            if (!is_string($value) || trim($value) === '') {
                $errors[$field] = sprintf('%s is required and must be a non-empty string', $field);
            }
        }
        if (array_key_exists('enabled', $payload) && !is_bool($payload['enabled'])) {
            $errors['enabled'] = 'enabled must be boolean';
        }
        return $errors;
    }

    private function error(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        $body = ['error' => $code, 'message' => $message];
        if ($details !== []) {
            $body['details'] = $details;
        }
        return new JsonResponse($body, $status);
    }
}
