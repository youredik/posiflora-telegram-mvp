<?php

declare(strict_types=1);

namespace App\Telegram;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class RealTelegramClient implements TelegramClientInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiBase = 'https://api.telegram.org',
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function sendMessage(string $botToken, string $chatId, string $text): TelegramSendResult
    {
        $url = sprintf('%s/bot%s/sendMessage', rtrim($this->apiBase, '/'), $botToken);

        try {
            $response = $this->httpClient->request('POST', $url, [
                'json' => [
                    'chat_id' => $chatId,
                    'text' => $text,
                ],
                'timeout' => 5,
            ]);

            $status = $response->getStatusCode();
            $body = $response->toArray(false);

            if ($status >= 200 && $status < 300 && ($body['ok'] ?? false) === true) {
                return TelegramSendResult::ok();
            }

            $description = $body['description'] ?? sprintf('HTTP %d', $status);
            return TelegramSendResult::fail($description);
        } catch (TransportException $e) {
            return TelegramSendResult::fail('transport: ' . $e->getMessage());
        } catch (ExceptionInterface $e) {
            return TelegramSendResult::fail($e->getMessage());
        } catch (\Throwable $e) {
            return TelegramSendResult::fail('unexpected: ' . $e->getMessage());
        }
    }
}
