<?php

namespace App\Modules\Couriers\Drivers;

use App\Modules\Couriers\Models\SellerCourier;
use App\Modules\Couriers\Support\CourierException;
use App\Modules\Couriers\Support\CourierSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** M19.04 What the drivers share: the address, the waiting time, and what counts as a clear no. Added by hand (batch 17). */
trait CallsCourier
{
    public function __construct(private readonly SellerCourier $account) {}

    private function base(): string
    {
        return rtrim((string) CourierSettings::get('urls.'.self::KEY.'.'.($this->account->sandbox && self::hasSandbox() ? 'sandbox' : 'live')), '/');
    }

    private function http(): PendingRequest
    {
        return Http::timeout((int) CourierSettings::get('timeout'))->connectTimeout(10)->withoutRedirecting()->acceptJson()->asJson();
    }

    /**
     * @param  callable(): Response  $call
     * @return array<string, mixed>
     *
     * @throws CourierException down: nothing is known; keys: not let in; refused: a clear no, with the courier's words
     */
    private function said(string $what, callable $call): array
    {
        try {
            $answer = $call();
        } catch (ConnectionException) {
            Log::warning('couriers no answer', ['courier' => self::KEY, 'call' => $what]);

            throw new CourierException(CourierException::DOWN);
        }

        $data = $answer->json();

        if (in_array($answer->status(), [401, 403], true)) {
            throw new CourierException(CourierException::KEYS);
        }

        if ($answer->clientError() && ! in_array($answer->status(), [408, 429], true)) {
            throw new CourierException(CourierException::REFUSED, ['why' => is_array($data) ? self::why($data) : (string) $answer->status()]);
        }

        if (! is_array($data) || ! $answer->successful()) {
            Log::warning('couriers odd answer', ['courier' => self::KEY, 'call' => $what, 'status' => $answer->status()]);

            throw new CourierException(CourierException::DOWN);
        }

        return $data;
    }

    /** The courier's own words about what is wrong, short and flat. @param array<string, mixed> $data */
    private static function why(array $data): string
    {
        $out = [];
        array_walk_recursive($data, function ($v, $k) use (&$out) {
            if (is_string($v) && ! in_array($k, ['type', 'status', 'code'], true)) {
                $out[] = trim($v);
            }
        });

        return mb_substr(implode(' ', array_unique(array_filter($out))), 0, 200);
    }

    private static function text(mixed $value, int $max = 60): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, $max) : null;
    }

    /** Names and addresses as a courier takes them: one line, without signs that break a form. */
    private static function plain(?string $text, int $max): string
    {
        return mb_substr(trim((string) preg_replace(['/[{};<>$]/u', '/\s+/u'], ' ', (string) $text)), 0, $max);
    }

    /** 01712345678 */
    private static function mobile(string $mobile): string
    {
        return (string) preg_replace('/^\+?88/', '', $mobile);
    }

    private static function word(string $theirs): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($theirs)), '_');
    }
}
