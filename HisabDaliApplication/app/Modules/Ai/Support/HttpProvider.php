<?php

namespace App\Modules\Ai\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A neutral HTTP adapter for a real AI model (THE AI CONTRACT; BR-M36.01-07).
 * Added by hand. Everything comes from the environment, through
 * config('hisabdali.ai.http.*') when the lead adds the CONFIG block
 * ('url' => env('HISAB_AI_URL'), 'key' => env('HISAB_AI_KEY'),
 * 'model' => env('HISAB_AI_MODEL')), else env() directly. No URL, key or
 * model name is written in code, config defaults or seeders
 * (FR-M36.01-10, FR-M36.01-23); the vendor is chosen by DISC-11 (OI-147).
 *
 * Request: POST {url} with a bearer key and JSON
 *     {"model": …, "messages": [{"role": "system"|"user", "content": …}], "response_format": "json"|"text"}
 * Answer, either shape:
 *     {"text": …, "input_tokens": n, "output_tokens": n}
 *     {"choices": [{"message": {"content": …}}], "usage": {"prompt_tokens": n, "completion_tokens": n}}
 * A gateway service in front of the vendor can map other shapes to these.
 *
 * Pictures (M36.03, batch 11): only when HISAB_AI_PICTURES=true says that the
 * chosen model reads them (and that sending them was cleared, gate G2). The
 * content of the last message is then a list:
 *     [{"type": "text", "text": …}, {"type": "image_url", "image_url": {"url": "data:image/jpeg;base64,…"}}, …]
 * HISAB_AI_PICTURE_MODEL names another model for pictures; empty = the same one.
 *
 * Throws on a missing setting, a connection error, a non-2xx answer or an
 * answer without text; the gateway turns that into provider_error or timeout.
 * Tests never call it without Http::fake().
 */
final class HttpProvider implements PictureProvider
{
    public function complete(array $messages, array $opts): array
    {
        $url = self::setting('url', 'HISAB_AI_URL');
        $key = self::setting('key', 'HISAB_AI_KEY');
        $pictures = (array) ($opts['pictures'] ?? []);
        $model = $pictures === [] ? self::model() : self::pictureModel();

        if ($url === null || $model === null) {
            throw new RuntimeException('ai_http_not_configured');
        }

        $request = Http::acceptJson()->timeout((int) ($opts['timeout'] ?? AiSettings::get('llm_timeout_seconds')));
        if ($key !== null) {
            $request = $request->withToken($key);
        }

        $response = $request->post($url, [
            'model' => $model,
            'messages' => self::withPictures(array_values($messages), $pictures),
            'response_format' => ! empty($opts['json']) ? 'json' : 'text',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('ai_http_status_'.$response->status());
        }

        $body = (array) $response->json();
        $text = $body['text'] ?? data_get($body, 'choices.0.message.content');

        if (! is_string($text)) {
            throw new RuntimeException('ai_http_no_text');
        }

        return [
            'text' => $text,
            'input_tokens' => (int) ($body['input_tokens'] ?? data_get($body, 'usage.prompt_tokens', 0)),
            'output_tokens' => (int) ($body['output_tokens'] ?? data_get($body, 'usage.completion_tokens', 0)),
        ];
    }

    /** The model name for the call log, or null when not set. */
    public static function model(): ?string
    {
        return self::setting('model', 'HISAB_AI_MODEL');
    }

    /** The model that reads pictures, or null when none is set. */
    public static function pictureModel(): ?string
    {
        return self::setting('picture_model', 'HISAB_AI_PICTURE_MODEL') ?? self::model();
    }

    public function takesPictures(): bool
    {
        return self::configured() && filter_var(AiSettings::get('http.pictures') ?? env('HISAB_AI_PICTURES', false), FILTER_VALIDATE_BOOL);
    }

    /** The pictures added to the last message. */
    private static function withPictures(array $messages, array $pictures): array
    {
        if ($pictures === [] || $messages === []) {
            return $messages;
        }

        $last = array_key_last($messages);
        $parts = [['type' => 'text', 'text' => (string) $messages[$last]['content']]];
        foreach ($pictures as $p) {
            $parts[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$p['mime'].';base64,'.base64_encode((string) $p['bytes'])]];
        }
        $messages[$last]['content'] = $parts;

        return $messages;
    }

    public static function configured(): bool
    {
        return self::setting('url', 'HISAB_AI_URL') !== null && self::model() !== null;
    }

    private static function setting(string $key, string $env): ?string
    {
        $value = AiSettings::get('http.'.$key) ?? env($env);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
