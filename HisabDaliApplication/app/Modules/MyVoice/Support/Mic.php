<?php

namespace App\Modules\MyVoice\Support;

use App\Models\Business;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M56.05, M36.02 The microphone button of the page. It uses what the browser itself
 * has for turning speech into text, and that sends the voice to the maker of
 * the browser; so it is off until the person switches it on after reading
 * so. Kept for each person as businesses.settings "my_voice": who and since
 * when. No sound ever comes to our server. Added by hand (batch 34). One
 * answer for all pages with the button: "বলে এন্ট্রি" (M36.02) too (batch 50).
 */
final class Mic
{
    /** Since when it is on for this person; null = off. */
    public static function since(Business $business, User $user): ?string
    {
        $at = ((array) (($business->settings ?? [])['my_voice'] ?? []))['mic'][(string) $user->getKey()] ?? null;

        return is_string($at) ? $at : null;
    }

    public static function set(Business $business, User $user, bool $on, string $audit = 'home.assistant.voice.mic'): void
    {
        DB::transaction(function () use ($business, $user, $on, $audit) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            if ((self::since($row, $user) !== null) === $on) {
                return;
            }

            $settings = (array) ($row->settings ?? []);
            $mic = (array) ($settings['my_voice']['mic'] ?? []);
            unset($mic[(string) $user->getKey()]);
            $on && $mic[(string) $user->getKey()] = now()->toIso8601String();
            $settings['my_voice'] = ['mic' => (object) $mic];
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            Audit::record($audit, $row, summary: __('my_voice.audit.'.($on ? 'mic_on' : 'mic_off'), [], 'bn'), business: $row);
        });
    }
}
