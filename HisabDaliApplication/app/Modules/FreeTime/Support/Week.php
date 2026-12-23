<?php

namespace App\Modules\FreeTime\Support;

use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeTime\Models\FreeTime;
use Carbon\CarbonImmutable;

/** M47.01 A week of work, Saturday to Friday as offices in Bangladesh count it. Added by hand (batch 29). */
final class Week
{
    private function __construct(public readonly string $from, public readonly string $until, public readonly string $before, public readonly ?string $after, public readonly bool $isNow) {}

    /** The week a day stands in ("2026-12-23"); this week for anything else. */
    public static function of(mixed $day): self
    {
        $today = FreeSettings::today();
        $day = is_string($day) && preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $day, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? min($day, $today) : $today;
        $from = CarbonImmutable::parse($day)->startOfWeek(CarbonImmutable::SATURDAY);
        $now = $from->addDays(6)->toDateString() >= $today;

        return new self($from->toDateString(), $from->addDays(6)->toDateString(), $from->subDays(7)->toDateString(), $now ? null : $from->addDays(7)->toDateString(), $now);
    }

    /** Whose hours, as one word: "m:…", "p:…", or the name of one who is gone. */
    public static function who(FreeTime $time): string
    {
        return $time->membership_id !== null ? 'm:'.$time->membership_id : ($time->party_id !== null ? 'p:'.$time->party_id : 'n:'.md5((string) $time->person_name));
    }
}
