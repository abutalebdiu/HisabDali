<?php

namespace App\Modules\SystemHealth\Tests;

use App\Modules\SystemHealth\Support\LogContext;
use App\Modules\SystemHealth\Support\LogTap;
use App\Modules\SystemHealth\Support\TraceId;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Tests\TestCase;

/**
 * M26.03 structured logging rules (FR-M26.03-05/06, AC-M26.03-04): every line
 * carries the trace id; mobile numbers (ASCII or Bangla digits, with or
 * without +88) show only the last 4 digits; passwords, tokens, OTPs and PINs
 * never reach a log, as keys or inside text. Hand-written.
 */
class LogContextTest extends TestCase
{
    private function logger(string $format = 'text'): array
    {
        $handler = new TestHandler;
        $logger = new Logger('test', [$handler]);
        // The tap gets Laravel's logger, as config/logging.php gives it.
        (new LogTap)(new \Illuminate\Log\Logger($logger), $format);

        return [$logger, $handler];
    }

    public function test_mobile_numbers_are_masked_in_text_and_in_context(): void
    {
        [$logger, $handler] = $this->logger();

        $logger->info('OTP sent to 01712340001 and +8801812340002 and ০১৯১২৩৪০০০৩', [
            'mobile' => '01712340001',
            'nested' => ['note' => 'call 01712340001 back'],
            'amount' => 1500,
        ]);

        $record = $handler->getRecords()[0];
        $this->assertSame('OTP sent to •••••••0001 and •••••••0002 and •••••••0003', $record->message);
        $this->assertSame('•••••••0001', $record->context['mobile']);
        $this->assertSame('call •••••••0001 back', $record->context['nested']['note']);
        $this->assertSame(1500, $record->context['amount']);
    }

    public function test_secrets_never_reach_a_log(): void
    {
        [$logger, $handler] = $this->logger();

        $logger->warning('login failed password=hunter2 token: abc.def otp=123456', [
            'password' => 'hunter2',
            'api_key' => 'sk-live-1',
            'otp' => '123456',
            'user_id' => 'u-1',
        ]);

        $record = $handler->getRecords()[0];
        $text = json_encode([$record->message, $record->context]);
        foreach (['hunter2', 'abc.def', '123456', 'sk-live-1'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
        $this->assertSame('login failed password=[hidden] token: [hidden] otp=[hidden]', $record->message);
        $this->assertSame(['user_id' => 'u-1'], $record->context);
    }

    public function test_every_line_carries_the_trace_id_and_json_lines_are_available(): void
    {
        TraceId::reset();
        $id = TraceId::start();
        [$logger, $handler] = $this->logger('json');

        $logger->error('request.failed', ['status' => 500, 'error' => new \RuntimeException('db down for 01712340001')]);

        $record = $handler->getRecords()[0];
        $this->assertSame($id, $record->extra['trace_id']);
        $this->assertSame(\RuntimeException::class, $record->context['error']['class']);
        $this->assertStringContainsString('•••••••0001', $record->context['error']['message']);
        $this->assertInstanceOf(JsonFormatter::class, $handler->getFormatter());
        $this->assertSame(Level::Error, $record->level);
    }

    public function test_scrub_leaves_ordinary_numbers_alone(): void
    {
        $this->assertSame('voucher 1712340001 total 01712', LogContext::scrub('voucher 1712340001 total 01712'));
    }
}
