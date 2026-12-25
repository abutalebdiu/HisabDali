<?php

namespace App\Modules\MyVoice\Support;

use App\Support\Security\SensitiveData;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * M56.05 The one sentence that waits to be looked at. It stands encrypted in
 * the person's own session, at most an hour, and goes when it is saved, when
 * another takes its place or when it is thrown away. It is never written to
 * a table or a log. Added by hand (batch 34).
 */
final class Pending
{
    private const KEY = 'my_voice.pending';

    public static function put(Request $request, string $text): void
    {
        $request->session()->put(self::KEY, ['key' => (string) Str::uuid(), 'text' => SensitiveData::encrypt($text), 'at' => now()->timestamp]);
    }

    /** @return ?array{key: string, text: string} */
    public static function get(Request $request): ?array
    {
        $kept = $request->session()->get(self::KEY);

        if (! is_array($kept) || now()->timestamp - (int) $kept['at'] > 60 * (int) config('hisabdali.my_voice.keep_minutes', 60)) {
            self::forget($request);

            return null;
        }

        return ['key' => (string) $kept['key'], 'text' => (string) SensitiveData::decrypt((string) $kept['text'])];
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget('my_voice');
    }
}
