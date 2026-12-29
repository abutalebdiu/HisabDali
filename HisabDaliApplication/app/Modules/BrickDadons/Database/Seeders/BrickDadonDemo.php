<?php

namespace App\Modules\BrickDadons\Database\Seeders;

use App\Models\Business;
use App\Modules\BrickDadons\Models\BrickSardar;
use App\Modules\BrickDadons\Support\Dadons;
use App\Modules\BrickDadons\Support\Deals;
use App\Modules\BrickDadons\Support\Sardars;
use App\Modules\BrickDadons\Support\Settling;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\Trades;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M72.03 Money given ahead at the demo kiln: three sardars, what was agreed
 * for the running season, money ahead in the season before and in this one,
 * one settled and one with something carried over. Everything is invented and
 * marked নমুনা. Called by the demo seeder of the kiln; run twice it adds
 * nothing. Local only. Added by hand (batch 42).
 */
final class BrickDadonDemo
{
    /** name => work, people, taka for a thousand (invented) */
    private const SARDARS = [
        'নমুনা কালাম সর্দার' => [['raw'], 24, 800],
        'নমুনা জব্বার সর্দার' => [['load', 'fire'], 14, 200],
        'নমুনা হাসেম সর্দার' => [['unload'], 10, 250],
    ];

    /** The three sardars alone, for rows that come before the money. @return list<BrickSardar> */
    public static function sardars(Business $b): array
    {
        $out = [];

        foreach (self::SARDARS as $name => [$works, $people]) {
            $out[] = Sardars::query($b)->whereHas('party', fn ($q) => $q->where('name', $name))->first() ?? Sardars::save($b, null, ['who' => $name, 'works' => $works, 'people' => $people, 'from_where' => 'নমুনা গ্রাম', 'note' => 'নমুনা', 'is_active' => true]);
        }

        return $out;
    }

    public static function fill(Business $b, string $userId): void
    {
        $now = Seasons::running($b) ?? Seasons::open($b);
        $before = $now === null ? null : Seasons::before($now);

        if ($now === null || Dadons::query($b)->exists()) {
            return;
        }

        DB::transaction(function () use ($b, $userId, $now, $before) {
            [$kalam, $jobbar, $hasem] = self::sardars($b);
            $cash = (string) SalesBook::cashAccountId($b);
            $start = $now->starts_on->toDateString();
            $give = fn (BrickSardar $s, BrickSeason $season, string $day, int $taka) => Dadons::give($b, ['form_key' => (string) Str::uuid(), 'operation_id' => (string) $season->operation_id, 'party_id' => (string) $s->party_id, 'day' => $day, 'paisa' => $taka * 100, 'account_id' => $cash, 'words' => 'নমুনা'], $userId, true);

            foreach ([$kalam, $jobbar, $hasem] as $s) {
                $rate = self::SARDARS[$s->party->name][2];
                Deals::of($b, (string) $now->operation_id, $s)->isNotEmpty() || Deals::save($b, null, ['operation_id' => (string) $now->operation_id, 'sardar_id' => (string) $s->getKey(), 'work' => $s->works[0], 'rate_paisa' => $rate * 100, 'people' => $s->people, 'agreed_on' => $start, 'words' => 'নমুনা কথা: থাকার ঘর ভাটা দেবে।'], $userId);
            }

            if ($before !== null) {
                $first = $before->starts_on->toDateString();
                $last = min($before->closed_on?->toDateString() ?? $start, $before->ends_on?->toDateString() ?? $start, $now->starts_on->subDay()->toDateString());
                $give($kalam, $before, $first, 30000);
                $give($jobbar, $before, $first, 25000);
                // One paid back out of his work and got the rest; of the other something is carried over.
                self::worked($b, $before, $kalam, $last, 42000, $userId);
                self::settle($b, $before, $kalam, $last, 30000, 12000, $cash, $userId);
                self::worked($b, $before, $jobbar, $last, 18000, $userId);
                self::settle($b, $before, $jobbar, $last, 18000, 0, $cash, $userId);
            }

            $give($kalam, $now, $start, 20000);
            $give($hasem, $now, $start, 15000);
        });
    }

    private static function worked(Business $b, BrickSeason $season, BrickSardar $s, string $day, int $taka, string $userId): void
    {
        $id = (string) $s->party_id;
        Entries::write($b, Trades::BRICK, ['party_id' => $id, 'contract' => true, 'day' => $day, 'kind' => 'job', 'source_type' => 'hand', 'source_id' => (string) Str::uuid(), 'operation_id' => (string) $season->operation_id, 'step' => $s->works[0], 'amount_paisa' => $taka * 100, 'words' => 'নমুনা, পুরো মৌসুম'], $userId);
        $plan = Reckon::plan($b, Trades::BRICK, $day, $id);
        Reckon::save($b, Trades::BRICK, $day, [$id => ['seen' => $plan['people'][$id]['sum'] ?? 0, 'add' => 0, 'add_words' => null, 'less' => 0, 'less_words' => null]], (string) Str::uuid(), $userId);
    }

    private static function settle(Business $b, BrickSeason $season, BrickSardar $s, string $day, int $off, int $pay, string $cash, string $userId): void
    {
        Settling::save($b, $s->party, $season, ['form_key' => (string) Str::uuid(), 'day' => $day, 'seen' => Settling::plan($b, (string) $s->party_id, $season)['seen'], 'off_paisa' => $off * 100, 'pay_paisa' => $pay * 100, 'account_id' => $cash, 'rest' => Settling::STAY, 'words' => 'নমুনা'], $userId);
    }
}
