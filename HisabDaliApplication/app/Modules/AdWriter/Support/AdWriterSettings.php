<?php

namespace App\Modules\AdWriter\Support;

use App\Models\User;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Privacy\Support\Age;
use Illuminate\Support\Facades\Lang;

/**
 * M80.17 Whether the AI may help with ads, and the small limits of it
 * (config hisabdali.ad_writer). The switches of the two features stand with
 * the other AI features (/admin/ai/settings: ad_writer, ad_reply, both off
 * at the start), what HisabDali itself pays with the rules of ads
 * (/admin/settings/ads, group "ai", off and without a number). Added by hand
 * (batch 48).
 */
final class AdWriterSettings
{
    public const WRITER = 'ad_writer';

    public const REPLY = 'ad_reply';

    /** Who may let a business pay: those who may make AI drafts there. */
    public const PERMISSION = 'ai.assistant.entry.create';

    private const DEFAULTS = [
        // Letters of the few words a person may add; of the texts the AI gives.
        'words_max' => 300,
        'description_max' => 1500,
        'reply_max' => 400,
        // The longest side of a picture on its way to the AI.
        'photo_side' => 1024,
        // Categories whose fields are named to the AI while the ad has none.
        'suggest' => 3,
        // The last messages of a talk that go along, masked.
        'messages' => 6,
        'keep_days' => 90,
        'job_time' => '03:55',
        'per_minute' => 10,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.ad_writer.'.$key) ?? self::DEFAULTS[$key];
    }

    /** Switched on, set up, and not the made-up AI on the real site. */
    public static function on(string $feature): bool
    {
        return AiSettings::enabled() && AiSettings::featureEnabled($feature)
            && ($feature !== self::WRITER || AiGateway::takesPictures())
            && (! self::isSample() || app()->environment(['local', 'testing']));
    }

    public static function isSample(): bool
    {
        return AiSettings::get('provider') === 'fake';
    }

    /** How many pictures go to the AI at most. */
    public static function photos(): int
    {
        return min((int) AiSettings::get('pictures.max'), (int) AdSettings::get('max_photos'));
    }

    /** What HisabDali pays for people without a business: [of one in a month, of all in a day]; zeros while that is off. @return array{0: int, 1: int} */
    public static function platformLimits(): array
    {
        return AdSettings::get('ai_free_on') ? [(int) AdSettings::get('ai_person_month'), (int) AdSettings::get('ai_all_day')] : [0, 0];
    }

    /** Only somebody who may post and is grown up is offered it at all. */
    public static function offered(User $user, string $feature): bool
    {
        return self::on($feature) && Age::grownUp($user);
    }

    /** The words for a reason; an error of the gateway without words of its own is "it did not work now". @param array<string, string> $values */
    public static function why(string $reason, array $values = []): string
    {
        return (string) __('ad_writer.no_ai.'.(Lang::has('ad_writer.no_ai.'.$reason) ? $reason : 'failed'), $values);
    }
}
