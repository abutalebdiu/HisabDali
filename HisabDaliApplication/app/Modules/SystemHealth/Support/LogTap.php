<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Log\Logger;
use Monolog\Formatter\JsonFormatter;

/**
 * M26.03 Tap for config/logging.php channels (SHARED CHANGES): pushes the
 * LogContext processor (trace id, masking) and, for the "monitor" and
 * "alerts" channels, writes one JSON object per line (BR-M26.03-01) so the
 * log store can read the fields. Added by hand.
 *
 *     'tap' => [\App\Modules\SystemHealth\Support\LogTap::class],              // masking only
 *     'tap' => [\App\Modules\SystemHealth\Support\LogTap::class.':json'],      // masking + JSON lines
 */
final class LogTap
{
    public function __invoke(Logger $logger, string $format = 'text'): void
    {
        $monolog = $logger->getLogger();

        if (method_exists($monolog, 'pushProcessor')) {
            $monolog->pushProcessor(new LogContext);
        }

        if ($format === 'json' && method_exists($monolog, 'getHandlers')) {
            foreach ($monolog->getHandlers() as $handler) {
                if (method_exists($handler, 'setFormatter')) {
                    $handler->setFormatter(new JsonFormatter(JsonFormatter::BATCH_MODE_NEWLINES, true));
                }
            }
        }
    }
}
