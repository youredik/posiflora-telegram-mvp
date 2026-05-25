<?php

declare(strict_types=1);

namespace App\Tests\Logging;

use App\Logging\TokenScrubbingLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

final class TokenScrubbingLoggerTest extends TestCase
{
    private LoggerInterface $inner;
    private TokenScrubbingLogger $logger;

    /** @var list<array{level:mixed, message:string, context:array}> */
    private array $captured = [];

    protected function setUp(): void
    {
        $this->captured = [];
        $this->inner = new class($this->captured) extends AbstractLogger {
            public function __construct(private array &$sink)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->sink[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
        $this->logger = new TokenScrubbingLogger($this->inner);
    }

    public function testMasksBotTokenInUrlMessage(): void
    {
        $this->logger->info('Request: "POST https://api.telegram.org/bot8348144949:AAGDa1aonbzNrlZFMM-2JzH1KOfdYgyRUVw/sendMessage"');

        self::assertSame(
            'Request: "POST https://api.telegram.org/bot8348144949:***/sendMessage"',
            $this->captured[0]['message'],
        );
    }

    public function testMasksBotTokenInsideNestedContextArray(): void
    {
        $this->logger->info('http request', [
            'url' => 'https://api.telegram.org/bot1234:SECRET_TOKEN_xyz-AB/sendMessage',
            'nested' => ['next' => 'https://api.telegram.org/bot9:abcDEF_-/getMe'],
        ]);

        $ctx = $this->captured[0]['context'];
        self::assertSame('https://api.telegram.org/bot1234:***/sendMessage', $ctx['url']);
        self::assertSame('https://api.telegram.org/bot9:***/getMe', $ctx['nested']['next']);
    }
}
