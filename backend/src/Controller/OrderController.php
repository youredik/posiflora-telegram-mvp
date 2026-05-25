<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ShopRepository;
use App\Service\OrderService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class OrderController
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly ShopRepository $shopRepo,
    ) {
    }

    #[Route('/shops/{shopId}/orders', name: 'orders_create', methods: ['POST'], requirements: ['shopId' => '\d+'])]
    public function create(int $shopId, Request $request): JsonResponse
    {
        if ($this->shopRepo->find($shopId) === null) {
            return $this->error('not_found', sprintf('shop %d not found', $shopId), 404);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return $this->error('validation', 'invalid JSON body', 400);
        }

        $errors = $this->validatePayload($payload);
        if ($errors !== []) {
            return $this->error('validation', 'invalid payload', 400, $errors);
        }

        $result = $this->orderService->createOrder(
            $shopId,
            (string) $payload['number'],
            (string) $payload['total'],
            (string) $payload['customerName'],
        );

        return new JsonResponse([
            'order' => [
                'id' => $result->order->getId(),
                'shopId' => $result->order->getShopId(),
                'number' => $result->order->getNumber(),
                'total' => $result->order->getTotal(),
                'customerName' => $result->order->getCustomerName(),
                'createdAt' => $result->order->getCreatedAt()->format(DATE_ATOM),
            ],
            'notify' => $result->notifyStatus,
        ], 201);
    }

    /**
     * @return array<string, string>
     */
    private function validatePayload(array $payload): array
    {
        $errors = [];

        $number = $payload['number'] ?? null;
        if (!is_string($number) || trim($number) === '') {
            $errors['number'] = 'number is required (non-empty string)';
        }

        $total = $payload['total'] ?? null;
        if (!is_numeric($total)) {
            $errors['total'] = 'total is required (numeric)';
        } elseif ((float) $total < 0) {
            $errors['total'] = 'total must be >= 0';
        }

        $customerName = $payload['customerName'] ?? null;
        if (!is_string($customerName) || trim($customerName) === '') {
            $errors['customerName'] = 'customerName is required (non-empty string)';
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
