<?php

namespace App\Modules\BrickSeasons\Support;

use App\Models\Business;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickSeasons\Models\BrickLot;
use App\Modules\BrickSeasons\Models\BrickOut;
use App\Modules\BrickSeasons\Models\BrickRaw;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Models\BrickStep;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M72.01 The only writer of brick_raws, brick_lots and brick_outs: raw bricks
 * made, lost or counted, rounds loaded and burnt, what was taken out. Never
 * more is loaded than lies in the field, never more taken out than was loaded.
 * When somebody is named for the work, his entry in WorkWages is written and
 * taken back together with the row. Bricks are written only while the season
 * runs. Locks: the wages, the business, then the season; so two people at once stand in
 * a row. Added by hand (batch 42).
 */
final class KilnWork
{
    /** @param array<string, mixed> $data form_key, day, qty, party_id, words @throws BrickException */
    public static function made(BrickSeason $season, array $data, string $userId): BrickRaw
    {
        return self::raw($season, $data, $userId, function (BrickSeason $s, Business $b) use ($data) {
            return ['kind' => BrickRaw::MADE, 'qty' => self::qty($data['qty'])] + Hands::pick($b, $data['party_id'] ?? null);
        });
    }

    /** Raw bricks that were lost in the field: rain, broken, other. @param array<string, mixed> $data form_key, day, qty, why, words @throws BrickException */
    public static function lost(BrickSeason $season, array $data, string $userId): BrickRaw
    {
        return self::raw($season, $data, $userId, function (BrickSeason $s) use ($data) {
            $qty = self::qty($data['qty']);
            $qty <= Kiln::now($s)['field'] || throw self::less($s, 'lost_more');

            return ['kind' => BrickRaw::LOST, 'qty' => -$qty, 'why' => in_array($data['why'] ?? null, BrickRaw::WHY, true) ? $data['why'] : throw Seasons::no('why_lost', [], 'why')];
        });
    }

    /** Somebody counted the field: the difference is written, with a word. @param array<string, mixed> $data form_key, day, counted, words @throws BrickException */
    public static function counted(BrickSeason $season, array $data, string $userId): BrickRaw
    {
        return self::raw($season, $data, $userId, function (BrickSeason $s) use ($data) {
            Seasons::word($data['words'] ?? null) ?? throw Seasons::no('count_word', [], 'words');
            $found = (int) $data['counted'];
            $found >= 0 && $found <= (int) BrickSettings::get('qty_max') || throw Seasons::no('qty', [], 'counted');
            $diff = $found - Kiln::now($s)['field'];
            $diff !== 0 || throw Seasons::no('count_same', [], 'counted');

            return ['kind' => BrickRaw::COUNT, 'qty' => $diff, 'counted' => $found];
        });
    }

    /** A round is loaded. @param array<string, mixed> $data form_key, number (null = the next), day, qty, party_id, fire_on, out_on, words @throws BrickException */
    public static function load(BrickSeason $season, array $data, string $userId): BrickLot
    {
        return DB::transaction(function () use ($season, $data, $userId) {
            [$s, $b] = self::begin($season);

            if (($again = self::sent(BrickLot::class, $b, $data['form_key'])) !== null) {
                return $again;
            }

            self::day($s, $data['day']);
            $qty = self::qty($data['qty']);
            $qty <= Kiln::now($s)['field'] || throw self::less($s, 'load_more');
            $rounds = fn () => BrickLot::query()->withoutGlobalScope('business')->where('season_id', $s->getKey())->standing();
            $number = blank($data['number'] ?? null) ? (int) $rounds()->max('number') + 1 : (int) $data['number'];
            $rounds()->where('number', $number)->exists() && throw Seasons::no('round_taken', ['number' => Display::quantity($number)], 'number');
            [$fire, $out] = self::fireDays($data['day'], $data['fire_on'] ?? null, $data['out_on'] ?? null);

            return self::keep(new BrickLot, $s, $data, ['number' => $number, 'qty' => $qty, 'fire_on' => $fire, 'out_on' => $out] + Hands::pick($b, $data['party_id'] ?? null), 'load', $qty, $userId);
        });
    }

    /** When the fire was lit and when it went out. @throws BrickException */
    public static function fire(BrickLot $given, ?string $fireOn, ?string $outOn): BrickLot
    {
        return DB::transaction(function () use ($given, $fireOn, $outOn) {
            [$lot] = self::lot($given);
            [$fire, $out] = self::fireDays($lot->day->toDateString(), $fireOn, $outOn);
            $first = BrickOut::query()->withoutGlobalScope('business')->where('lot_id', $lot->getKey())->standing()->min('day');
            $fire !== null && $first !== null && $fire > substr((string) $first, 0, 10) && throw Seasons::no('fire_after_out', [], 'fire_on');
            $lot->forceFill(['fire_on' => $fire, 'out_on' => $out])->save();
            self::audit('fire', $lot, ['n' => Display::quantity($lot->number)]);

            return $lot;
        });
    }

    /** Ready bricks out of a round; when classes are given (batch 43, M72.04) they go into the stock in the same go. @param array<string, mixed> $data form_key, day, good, broken, party_id, words, classes (class id => bricks), store @throws BrickException */
    public static function out(BrickLot $given, array $data, string $userId): BrickOut
    {
        return DB::transaction(function () use ($given, $data, $userId) {
            [$lot, $s, $b] = self::lot($given, false);

            if (($again = self::sent(BrickOut::class, $b, $data['form_key'])) !== null) {
                return $again;
            }

            $lot->closed_on === null || throw Seasons::no('round_closed');
            self::day($s, $data['day']);
            $from = ($lot->fire_on ?? $lot->day)->toDateString();
            $data['day'] >= $from || throw Seasons::no($lot->fire_on ? 'out_before_fire' : 'out_before_load', ['date' => Display::date($lot->fire_on ?? $lot->day)], 'day');
            [$good, $broken] = [(int) ($data['good'] ?? 0), (int) ($data['broken'] ?? 0)];
            $good >= 0 && $broken >= 0 && $good + $broken > 0 || throw Seasons::no('qty', [], 'good');
            $left = Kiln::inLot($lot);
            $good + $broken <= $left || throw Seasons::no('out_more', ['left' => Display::quantity($left)], 'good');

            $out = self::keep(new BrickOut, $s, $data, ['lot_id' => $lot->getKey(), 'good' => $good, 'broken' => $broken] + Hands::pick($b, $data['party_id'] ?? null), 'unload', $good + $broken, $userId);
            array_filter((array) ($data['classes'] ?? [])) === [] || Sortings::write($b, $s, ['form_key' => $data['form_key'], 'day' => $data['day'], 'classes' => $data['classes'], 'store' => $data['store'] ?? null], $userId, $out);

            return $out;
        });
    }

    /** Nothing more comes out of this round, though fewer came out than went in. @throws BrickException round_closed, round_empty, why */
    public static function closeLot(BrickLot $given, ?string $reason): BrickLot
    {
        return DB::transaction(function () use ($given, $reason) {
            [$lot] = self::lot($given);
            $left = Kiln::inLot($lot);
            $left > 0 || throw Seasons::no('round_empty');
            $lot->forceFill(['closed_on' => Seasons::today(), 'close_reason' => Seasons::word($reason) ?? throw Seasons::no('why', [], 'reason')])->save();
            self::audit('lot_closed', $lot, ['n' => Display::quantity($lot->number), 'left' => Display::quantity($left)]);

            return $lot;
        });
    }

    /** More came out after all. @throws BrickException round_open */
    public static function openLot(BrickLot $given): BrickLot
    {
        return DB::transaction(function () use ($given) {
            [$lot] = self::lot($given, false);
            $lot->closed_on !== null || throw Seasons::no('round_open');
            $lot->forceFill(['closed_on' => null, 'close_reason' => null])->save();
            self::audit('lot_opened', $lot, ['n' => Display::quantity($lot->number)]);

            return $lot;
        });
    }

    /** Written by mistake: the row and the work of who was named. What came after must still hold. @throws BrickException gone, was_loaded, was_taken_out, round_closed|\App\Modules\WorkWages\Support\WageException */
    public static function undo(BrickStep $given, string $reason, string $userId): BrickStep
    {
        return DB::transaction(function () use ($given, $reason, $userId) {
            [$s, $b] = self::begin($given->season);
            $row = $given->newQueryWithoutScopes()->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $row->stands() || throw Seasons::no('gone');

            if ($row instanceof BrickRaw && $row->qty > 0) {
                Kiln::now($s)['field'] >= $row->qty || throw Seasons::no('was_loaded');
            } elseif ($row instanceof BrickLot) {
                $row->closed_on === null || throw Seasons::no('round_closed');
                array_sum(Kiln::outOf($row)) === 0 || throw Seasons::no('was_taken_out');
            } elseif ($row instanceof BrickOut) {
                $row->lot->closed_on === null || throw Seasons::no('round_closed');
                Sortings::mayLose($row);
            }

            $row->party_id === null || Entries::drop($b, $row::source(), (string) $row->getKey());
            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => Seasons::word($reason) ?? throw Seasons::no('why', [], 'reason')])->save();
            self::audit('undone', $row, ['what' => self::what($row)]);

            return $row;
        });
    }

    /** "কাঁচা ইট ১২,০০০", for the audit log and lists. */
    public static function what(BrickStep $row, string $locale = 'bn'): string
    {
        return (string) match (true) {
            $row instanceof BrickRaw => __('brick_seasons.kinds.'.$row->kind, [], $locale).' '.($row->qty < 0 && $row->kind === BrickRaw::COUNT ? '−' : '').Display::quantity(abs($row->qty)),
            $row instanceof BrickLot => __('brick_seasons.round_n', ['n' => Display::quantity($row->number)], $locale).', '.__('brick_seasons.kinds.load', [], $locale).' '.Display::quantity($row->qty),
            $row instanceof BrickOut => __('brick_seasons.kinds.out', [], $locale).' '.Display::quantity($row->good + $row->broken),
            default => '',
        };
    }

    // ------------------------------------------------------------------ steps

    /** The wages of the kiln (WageBook wants to be first), the business, then the season, and only while it runs. @return array{0: BrickSeason, 1: Business} @throws BrickException not_running */
    private static function begin(BrickSeason $given): array
    {
        WageBook::lock((string) $given->business_id, Trades::BRICK);
        $season = Seasons::lock($given);
        $season->isRunning() || throw Seasons::no('not_running');

        return [$season, Business::query()->findOrFail($season->business_id)];
    }

    /** @return array{0: BrickLot, 1: BrickSeason, 2: Business} @throws BrickException */
    private static function lot(BrickLot $given, bool $open = true): array
    {
        [$season, $b] = self::begin($given->season);
        $lot = BrickLot::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
        $lot->stands() || throw Seasons::no('gone');
        $open && $lot->closed_on !== null && throw Seasons::no('round_closed');

        return [$lot, $season, $b];
    }

    /** @param array<string, mixed> $data @param Closure(BrickSeason, Business): array<string, mixed> $fill */
    private static function raw(BrickSeason $season, array $data, string $userId, Closure $fill): BrickRaw
    {
        return DB::transaction(function () use ($season, $data, $userId, $fill) {
            [$s, $b] = self::begin($season);

            if (($again = self::sent(BrickRaw::class, $b, $data['form_key'])) !== null) {
                return $again;
            }

            self::day($s, $data['day']);
            $row = $fill($s, $b);

            return self::keep(new BrickRaw, $s, $data, $row, $row['kind'] === BrickRaw::MADE ? 'raw' : null, (int) $row['qty'], $userId);
        });
    }

    /**
     * @template T of BrickStep
     *
     * @param  T  $row
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $fill
     * @return T
     */
    private static function keep(BrickStep $row, BrickSeason $s, array $data, array $fill, ?string $step, int $qty, string $userId): BrickStep
    {
        $row->forceFill(['business_id' => $s->business_id, 'season_id' => $s->getKey(), 'day' => $data['day'], 'words' => blank($data['words'] ?? null) ? null : mb_substr(Str::squish((string) $data['words']), 0, 200), 'form_key' => strtolower((string) $data['form_key']), 'created_by' => $userId] + $fill)->save();
        self::audit('written', $row, ['what' => self::what($row)]);

        if ($step !== null && ($fill['party_id'] ?? null) !== null) {
            Entries::write(Business::query()->findOrFail($s->business_id), Trades::BRICK, ['party_id' => $fill['party_id'], 'contract' => $fill['contract'], 'day' => $data['day'], 'kind' => 'piece', 'source_type' => $row::source(), 'source_id' => (string) $row->getKey(), 'operation_id' => (string) $s->operation_id, 'step' => $step, 'qty' => $qty], $userId);
        }

        return $row->setRelation('season', $s);
    }

    /** The same form once more. @param class-string<BrickStep> $class */
    private static function sent(string $class, Business $b, string $formKey): ?BrickStep
    {
        return $class::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', strtolower($formKey))->with('season')->first();
    }

    /** @throws BrickException qty */
    private static function qty(mixed $qty): int
    {
        $qty = (int) $qty;

        return $qty > 0 && $qty <= (int) BrickSettings::get('qty_max') ? $qty : throw Seasons::no('qty', [], 'qty');
    }

    /** In the season, and not ahead. @throws BrickException day_before, day_ahead */
    private static function day(BrickSeason $s, string $day): void
    {
        $day >= $s->starts_on->toDateString() || throw Seasons::no('day_before', ['date' => Display::date($s->starts_on)], 'day');
        $day <= Seasons::today() || throw Seasons::no('day_ahead', [], 'day');
    }

    /** @return array{0: ?string, 1: ?string} @throws BrickException fire_before, fire_needed, fire_out_before, day_ahead */
    private static function fireDays(string $loaded, ?string $fire, ?string $out): array
    {
        [$fire, $out] = [blank($fire) ? null : $fire, blank($out) ? null : $out];
        $fire !== null && $fire < $loaded && throw Seasons::no('fire_before', [], 'fire_on');
        $out !== null && $fire === null && throw Seasons::no('fire_needed', [], 'fire_on');
        $out !== null && $out < $fire && throw Seasons::no('fire_out_before', [], 'out_on');
        max($fire, $out) > Seasons::today() && throw Seasons::no('day_ahead', [], $out !== null && $out > Seasons::today() ? 'out_on' : 'fire_on');

        return [$fire, $out];
    }

    private static function less(BrickSeason $s, string $reason): BrickException
    {
        return Seasons::no($reason, ['field' => Display::quantity(Kiln::now($s)['field'])], 'qty');
    }

    /** @param array<string, mixed> $words */
    private static function audit(string $event, BrickStep $row, array $words): void
    {
        Audit::record('commerce.brick.season.'.$event, $row, summary: (string) __('brick_seasons.audit.'.$event, $words, 'bn'), meta: ['season_id' => (string) $row->season_id], business: (string) $row->business_id);
    }
}
