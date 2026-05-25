<?php

declare(strict_types=1);

namespace App\Logging;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

/**
 * Decorates the application logger to mask Telegram bot tokens in any log line.
 *
 * Symfony's HTTP client logs full request URLs (including ?key= and /bot<TOKEN>/),
 * which would leak secrets via stdout/log files. This decorator scrubs the token
 * before delegating to the underlying logger.
 */
final class TokenScrubbingLogger extends AbstractLogger
{
    /**
     * Matches Telegram bot URL path: /bot<digits>:<token>/<method>
     * Captures the numeric bot id so the masked log still tells which bot was used.
     */
    private const TELEGRAM_TOKEN_PATTERN = '#/bot(\d+):[A-Za-z0-9_\-]+/#';
    private const TELEGRAM_TOKEN_REPLACEMENT = '/bot$1:***/';

    public function __construct(private readonly LoggerInterface $inner)
    {
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->inner->log(
            $level,
            $this->scrub((string) $message),
            $this->scrubContext($context),
        );
    }

    private function scrub(string $value): string
    {
        return (string) preg_replace(self::TELEGRAM_TOKEN_PATTERN, self::TELEGRAM_TOKEN_REPLACEMENT, $value);
    }

    private function scrubContext(array $context): array
    {
        foreach ($context as $key => $value) {
            if (is_string($value)) {
                $context[$key] = $this->scrub($value);
            } elseif (is_array($value)) {
                $context[$key] = $this->scrubContext($value);
            }
        }
        return $context;
    }
}
