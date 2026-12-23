<?php

namespace App\Modules\Zakat\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Zakat\Models\ZakatPayment;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M13.19 The sheets of zakat: the only writer of zakat_sheets, and the only
 * way to read one, because it asks whose it is. A sheet of a business is for
 * the members of that business who hold the right; a person's sheet is for
 * that person alone, in whatever business is open.
 *
 * The content (encrypted as a whole) is choices, prices (gold: paisa of a
 * bhori, carat; silver: paisa; each with the day it was written), metals
 * (weights as typed) and lines (Lines); when it is finished also result and
 * checked: the sum and the scholar as they were that day.
 *
 * draft → final. A final sheet never changes; reopen() makes the next
 * version of the same series as a draft, and only when that one is finished
 * the older one becomes "replaced". What was given belongs to the series.
 *
 * The audit log says that a sheet of a business was made, finished or
 * opened again, never a figure; of a person's own sheet it says nothing.
 * Added by hand (batch 26).
 */
final class Sheets
{
    /** One this person may see here, or null. */
    public static function find(Business $business, User $user, string $id): ?ZakatSheet
    {
        return Str::isUuid($id) ? self::seen($business, $user)->whereKey($id)->first() : null;
    }

    /** The newest version of every sheet of one kind, the latest day first. @return list<ZakatSheet> */
    public static function list(Business $business, User $user, string $kind): array
    {
        return self::seen($business, $user)->where('kind', $kind)->where('state', '!=', ZakatSheet::REPLACED)
            ->orderByDesc('on_day')->orderByDesc('version_no')->limit((int) ZakatSettings::get('per_page') * 2)->get()
            ->unique('series_id')->take((int) ZakatSettings::get('per_page'))->values()->all();
    }

    private static function seen(Business $business, User $user): Builder
    {
        return ZakatSheet::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $b) => $b->where('kind', ZakatSheet::BUSINESS)->where('business_id', $business->getKey()))
            ->orWhere(fn (Builder $p) => $p->where('kind', ZakatSheet::PERSONAL)->where('user_id', $user->getKey())));
    }

    /** Every version of a series, the newest first. @return list<ZakatSheet> */
    public static function versions(ZakatSheet $sheet): array
    {
        return ZakatSheet::query()->where('series_id', $sheet->series_id)->orderByDesc('version_no')->get()->all();
    }

    /** Begin a sheet, or open the one that is being worked on. @return array{sheet: ZakatSheet, new: bool} */
    public static function start(Business $business, User $user, string $kind, string $day): array
    {
        return DB::transaction(function () use ($business, $user, $kind, $day) {
            // Two presses at once: the owner of the sheet first.
            $kind === ZakatSheet::BUSINESS ? Business::query()->whereKey($business->getKey())->lockForUpdate()->first() : User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $mine = fn () => self::seen($business, $user)->where('kind', $kind);

            if (($open = $mine()->where('state', ZakatSheet::DRAFT)->first()) !== null) {
                return ['sheet' => $open, 'new' => false];
            }

            // The choices of last time, else those of the admin.
            $last = $mine()->where('state', ZakatSheet::FINAL)->orderByDesc('on_day')->orderByDesc('finished_at')->first();
            $content = ['choices' => ZakatSettings::choices((array) ($last?->content()['choices'] ?? []), ZakatSettings::start()), 'prices' => [], 'metals' => [], 'lines' => []];
            $sheet = new ZakatSheet;
            $sheet->forceFill([
                'series_id' => (string) Str::uuid7(), 'version_no' => 1, 'kind' => $kind, 'state' => ZakatSheet::DRAFT, 'on_day' => $day,
                'business_id' => $kind === ZakatSheet::BUSINESS ? $business->getKey() : null, 'user_id' => $kind === ZakatSheet::PERSONAL ? $user->getKey() : null,
                'created_by' => $user->getKey(),
            ]);
            $content['lines'] = self::found($sheet, $content);
            self::put($sheet, $content);
            self::log($sheet, 'started');

            return ['sheet' => $sheet, 'new' => true];
        });
    }

    /**
     * Keep what was typed, look at the books again and, when asked, finish.
     *
     * @param  array{on_day: string, choices: array<string, string>, prices: array<string, array{paisa: ?int, carat?: ?int}>, metals: array<string, list<array<string, ?string>>>,
     *     lines: array<string, array{paisa: ?int, used: bool, why: ?string, name: ?string}>, new: list<array{side: string, name: string, paisa: int}>}  $input
     */
    public static function save(ZakatSheet $sheet, array $input, User $user, bool $finish = false): ZakatSheet
    {
        return DB::transaction(function () use ($sheet, $input, $user, $finish) {
            $row = self::lock($sheet, ZakatSheet::DRAFT);
            $content = $row->content();
            $lines = self::typed((array) $content['lines'], $input['lines'], $row);
            $content['choices'] = ZakatSettings::choices($input['choices'], $content['choices']);
            $content['metals'] = $row->isPersonal() ? $input['metals'] : [];

            if (($prices = self::prices((array) $content['prices'], $input['prices'])) !== $content['prices']) {
                $content['prices'] = $prices;
                $row->forceFill(['priced_by' => $user->getKey(), 'priced_at' => now()]);
            }

            $row->on_day = $input['on_day'];

            foreach ($input['new'] as $new) {
                $lines[] = ['paisa' => $new['paisa'], 'used' => true] + Lines::make('own:'.Str::uuid7(), $new['side'], $new['side'] === 'asset' ? 'own' : 'now', null, true, ['name' => $new['name'], 'own' => true]);
            }

            if (count(array_filter($lines, fn (array $l) => $l['own'])) > (int) ZakatSettings::get('own_lines')) {
                throw new ZakatException('too_many', ['max' => Display::number(ZakatSettings::get('own_lines'))], 'new');
            }

            $content['lines'] = Lines::meet($lines, self::found($row, $content));

            if ($finish) {
                $result = ZakatMath::of($content);

                if ($result['nisab'] === null) {
                    throw new ZakatException('no_price', ['metal' => __('zakat.metals_of.'.$content['choices']['nisab'])], 'prices.'.$content['choices']['nisab']);
                }

                $content['result'] = $result;
                $content['checked'] = ZakatSettings::checked();
                ZakatSheet::query()->where('series_id', $row->series_id)->where('state', ZakatSheet::FINAL)->update(['state' => ZakatSheet::REPLACED, 'updated_at' => now()]);
                $row->forceFill(['state' => ZakatSheet::FINAL, 'finished_by' => $user->getKey(), 'finished_at' => now()]);
            }

            self::put($row, $content);
            $finish && self::log($row, 'finished');

            return $sheet->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** A finished sheet is worked on again as its next version; what was finished stays until that one is. */
    public static function reopen(ZakatSheet $sheet, User $user): ZakatSheet
    {
        return DB::transaction(function () use ($sheet, $user) {
            $row = self::lock($sheet, ZakatSheet::FINAL);

            if (ZakatSheet::query()->where('state', ZakatSheet::DRAFT)->where('business_id', $row->business_id)->where('user_id', $row->user_id)->exists()) {
                throw new ZakatException('draft_open');
            }

            $new = new ZakatSheet;
            $new->forceFill([
                'series_id' => $row->series_id, 'version_no' => (int) ZakatSheet::query()->where('series_id', $row->series_id)->max('version_no') + 1, 'kind' => $row->kind, 'state' => ZakatSheet::DRAFT,
                'on_day' => $row->on_day->toDateString(), 'business_id' => $row->business_id, 'user_id' => $row->user_id, 'priced_by' => $row->priced_by, 'priced_at' => $row->priced_at, 'created_by' => $user->getKey(),
            ]);
            self::put($new, array_diff_key($row->content(), ['result' => 1, 'checked' => 1]));
            self::log($new, 'reopened');

            return $new;
        });
    }

    /** A draft is thrown away; not the first one while something given is written on it. */
    public static function discard(ZakatSheet $sheet): void
    {
        DB::transaction(function () use ($sheet) {
            $row = self::lock($sheet, ZakatSheet::DRAFT);
            $alone = ! ZakatSheet::query()->where('series_id', $row->series_id)->whereKeyNot($row->getKey())->exists();
            $given = ZakatPayment::query()->with('voucher')->where('series_id', $row->series_id)->get();

            if ($alone && $given->contains(fn (ZakatPayment $p) => $p->stands())) {
                throw new ZakatException('given_first');
            }

            self::log($row, 'discarded');
            $row->delete();
            // What was taken back already keeps its voucher in the books; its row here has nothing left to belong to.
            $alone && ZakatPayment::query()->whereKey($given->modelKeys())->delete();
        });
    }

    /** The price this person wrote last, on whatever sheet. @return array{paisa: int, carat: ?int, day: string}|null */
    public static function lastPrice(User $user, string $metal, ?ZakatSheet $not = null): ?array
    {
        $rows = ZakatSheet::query()->where('priced_by', $user->getKey())->when($not, fn (Builder $q) => $q->whereKeyNot($not->getKey()))->orderByDesc('priced_at')->limit(6)->get();

        foreach ($rows as $row) {
            if (($price = $row->content()['prices'][$metal] ?? null) !== null && (int) $price['paisa'] > 0) {
                return ['paisa' => (int) $price['paisa'], 'carat' => $price['carat'] ?? null, 'day' => (string) $price['day']];
            }
        }

        return null;
    }

    /** The account goes: the person's own sheets with it, and to whom zakat of the closed businesses was given. */
    public static function forget(string $userId): void
    {
        // A voucher stays in the books of its business, without a word of what it was for.
        ZakatPayment::query()->whereIn('series_id', ZakatSheet::query()->where('user_id', $userId)->select('series_id'))->delete();
        ZakatSheet::query()->where('user_id', $userId)->delete();
        $closed = ZakatSheet::query()->whereIn('business_id', Business::query()->where('owner_id', $userId)->select('id'))->select('series_id');

        foreach (ZakatPayment::query()->whereIn('series_id', $closed)->whereNotNull('data_enc')->lazyById() as $payment) {
            $payment->forceFill(['data' => $payment->voucher_id === null ? json_encode(['paisa' => $payment->paisa()]) : null])->save();
        }

        Reminders::forget($userId);
    }

    // ------------------------------------------------------------------ inside

    /** @return list<array<string, mixed>> */
    private static function found(ZakatSheet $sheet, array $content): array
    {
        return $sheet->isPersonal()
            ? OwnThings::lines(User::query()->findOrFail($sheet->user_id), $content)
            : BusinessBooks::lines(Business::query()->findOrFail($sheet->business_id), $sheet->on_day->toDateString(), $content['choices']);
    }

    /** What the form says of the lines the person saw. @return list<array<string, mixed>> */
    private static function typed(array $lines, array $input, ZakatSheet $sheet): array
    {
        $out = [];

        foreach ($lines as $line) {
            $in = $input[$line['id']] ?? null;

            // A line that was not on the form that was sent stays as it was.
            if ($in === null) {
                $out[] = $line;

                continue;
            }

            if ($line['own']) {
                if (blank($in['name'])) {
                    continue;
                }

                $line['name'] = $in['name'];
            }

            $line['paisa'] = $in['paisa'] ?? (int) $line['software'];
            $line['used'] = $in['used'];
            $line['why'] = Lines::changed($line) ? $in['why'] : null;

            // Figures out of the books are only changed with a reason; one's own gold needs none.
            if (Lines::changed($line) && blank($line['why']) && ! $sheet->isPersonal()) {
                throw new ZakatException('why', ['name' => Lines::label($line)], 'lines.'.$line['id'].'.why');
            }

            $out[] = $line;
        }

        return $out;
    }

    /** @return array<string, array{paisa: int, carat: ?int, day: string}> */
    private static function prices(array $old, array $new): array
    {
        $out = [];

        foreach (['gold', 'silver'] as $metal) {
            $paisa = (int) ($new[$metal]['paisa'] ?? 0);

            if ($paisa <= 0) {
                continue;
            }

            $row = ['paisa' => $paisa, 'carat' => $metal === 'gold' ? ($new[$metal]['carat'] ?? null) : null];
            $was = $old[$metal] ?? null;
            $same = $was !== null && (int) $was['paisa'] === $row['paisa'] && ($was['carat'] ?? null) === $row['carat'];
            $out[$metal] = $row + ['day' => $same ? $was['day'] : ZakatSettings::today()];
        }

        return $out;
    }

    private static function put(ZakatSheet $sheet, array $content): void
    {
        $sheet->forceFill(['data' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)])->save();
    }

    private static function lock(ZakatSheet $sheet, string $state): ZakatSheet
    {
        // Every version, so that finishing, opening again and giving stand in line.
        $rows = ZakatSheet::query()->where('series_id', $sheet->series_id)->orderBy('version_no')->lockForUpdate()->get();
        $row = $rows->first(fn (ZakatSheet $s) => $s->is($sheet)) ?? throw new ZakatException('gone');

        return $row->state === $state ? $row : throw new ZakatException($state === ZakatSheet::DRAFT ? 'not_draft' : 'not_final');
    }

    private static function log(ZakatSheet $sheet, string $what): void
    {
        if (! $sheet->isPersonal()) {
            Audit::record('core.ledger.zakat.'.$what, $sheet, summary: __('zakat.audit.'.$what, ['day' => Carbon::parse($sheet->on_day)->format('d-m-Y'), 'no' => $sheet->version_no], 'bn'), business: (string) $sheet->business_id);
        }
    }
}
