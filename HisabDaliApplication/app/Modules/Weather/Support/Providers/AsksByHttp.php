<?php

namespace App\Modules\Weather\Support\Providers;

use App\Modules\Weather\Support\WeatherException;
use App\Modules\Weather\Support\WeatherSettings;
use Illuminate\Support\Facades\Http;
use Throwable;

/** M28.01 What the services on the net share: a short wait, no redirects, and faults that never carry the address (the key stands in it). Added by hand (batch 25). */
trait AsksByHttp
{
    public function __construct(private readonly string $apiKey = '') {}

    /** @param array<string, scalar> $query @return array<string, mixed> @throws WeatherException */
    private function ask(array $query): array
    {
        if ($this->apiKey === '') {
            throw new WeatherException('no_key', 'api_key');
        }

        try {
            $answer = Http::timeout((int) WeatherSettings::get('timeout'))->connectTimeout((int) WeatherSettings::get('connect_timeout'))
                ->withoutRedirecting()->acceptJson()->get((string) (WeatherSettings::get('urls')[self::key()] ?? ''), $query);
        } catch (Throwable) {
            // Nothing of the exception goes on: its message holds the whole address.
            throw new WeatherException('no_answer');
        }

        $status = $answer->status();

        if (in_array($status, [401, 403], true)) {
            throw new WeatherException('key_refused', 'api_key', $status);
        }

        if ($status === 429) {
            throw new WeatherException('too_many', status: $status);
        }

        $data = $answer->successful() ? $answer->json() : null;

        if (! is_array($data)) {
            throw new WeatherException($answer->serverError() ? 'no_answer' : 'odd_answer', status: $status);
        }

        return $data;
    }

    /** A figure between two bounds, or null: better nothing than nonsense. */
    private static function figure(mixed $value, float $least, float $most): ?float
    {
        return is_numeric($value) && (float) $value >= $least && (float) $value <= $most ? round((float) $value, 1) : null;
    }

    private static function percent(mixed $value): ?int
    {
        $figure = self::figure($value, 0, 100);

        return $figure === null ? null : (int) round($figure);
    }
}
