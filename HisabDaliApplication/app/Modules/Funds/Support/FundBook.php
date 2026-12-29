<?php

namespace App\Modules\Funds\Support;

use App\Models\Business;
use App\Modules\ClubGifts\Support\Foreign;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Funds\Models\Fund;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M48.05 The only writer of funds: add, change, order, put away and take out
 * again, and the switch "closed" (nothing may be moved out of it to another
 * fund). A fund of zakat, for orphans or the
 * reserve of a building (batch 31) and one for a purpose (M51.04, batch 32), and the one of a lillah boarding (M73.05, batch 43) starts closed. Added by hand (batch 30).
 */
final class FundBook
{
    /** Kinds that start closed. */
    public const CLOSED = [Fund::ZAKAT, Fund::ORPHAN, Fund::RESERVE, Fund::PURPOSE, Fund::LILLAH];

    /**
     * @param  array<string, mixed>  $data  name, kind, target_paisa, note, form_key; of a purpose fund also what_for, donor_id, until_on (batch 32)
     *
     * @throws VoucherException off, name_taken, too_many, donor, donor_abroad
     */
    public static function add(Business $business, array $data, string $userId): Fund
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $business = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

            if (! Funds::on($business)) {
                self::refuse('off', [], 'name');
            }

            if (filled($data['form_key'] ?? null) && ($old = self::all($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            self::free($business, (string) $data['name']);

            if (self::all($business)->count() >= ($max = (int) config('hisabdali.funds.max', 30))) {
                self::refuse('too_many', ['max' => Display::number($max)], 'name');
            }

            $fund = (new Fund)->forceFill(self::purpose($business, (string) $data['kind'], $data) + self::columns($data) + [
                'business_id' => $business->getKey(), 'kind' => $data['kind'], 'closed' => in_array($data['kind'], self::CLOSED, true), 'sort' => (int) self::all($business)->max('sort') + 1, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId,
            ]);
            $fund->save();
            Audit::record(Funds::area($business).'.fund.created', $fund, summary: __('funds.audit.created', ['name' => $fund->name], 'bn'), changes: Audit::compare([], self::facts($fund)), business: $business);

            return $fund;
        });
    }

    /**
     * M50.04 The reserve fund of a building: the first one in use; one put away is
     * taken out again, and without any it is made now.
     *
     * @throws VoucherException off, too_many
     */
    public static function reserve(Business $business, string $userId): Fund
    {
        return DB::transaction(function () use ($business, $userId) {
            // Not the row of the business: a fund is locked before it (see lock()).
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['funds.reserve:'.$business->getKey()]);
            $fund = self::all($business)->where('kind', Fund::RESERVE)->orderByDesc('active')->orderBy('sort')->orderBy('created_at')->first();

            if ($fund !== null) {
                return $fund->active ? $fund : self::use($fund, true);
            }

            $name = (string) __('funds.kinds.reserve', [], 'bn');
            $taken = self::all($business)->pluck('name')->all();

            for ($i = 2; in_array($name, $taken, true); $i++) {
                $name = __('funds.kinds.reserve', [], 'bn').' '.mb_substr('০১২৩৪৫৬৭৮৯', $i % 10, 1);
            }

            return self::add($business, ['name' => $name, 'kind' => Fund::RESERVE], $userId);
        });
    }

    /** Name, target and note; the kind stays. @param array<string, mixed> $data @throws VoucherException name_taken */
    public static function change(Fund $fund, array $data): Fund
    {
        return DB::transaction(function () use ($fund, $data) {
            [$row, $business] = self::lock($fund);
            self::free($business, (string) $data['name'], (string) $row->getKey());

            return self::write($row, self::purpose($business, (string) $row->kind, $data, $row) + self::columns($data), 'updated', $business);
        });
    }

    /** May money be moved out of it to another fund? Opening it says why. @throws VoucherException reason */
    public static function close(Fund $fund, bool $closed, ?string $why = null): Fund
    {
        return DB::transaction(function () use ($fund, $closed, $why) {
            [$row, $business] = self::lock($fund);
            $why = trim((string) $why);

            if (! $closed && $row->closed && mb_strlen($why) < 5) {
                self::refuse('reason', [], 'why');
            }

            return self::write($row, ['closed' => $closed], $closed ? 'closed' : 'opened', $business, array_filter(['reason' => mb_substr($why, 0, 250)]));
        });
    }

    /** Put away, only when nothing stands in it; or into use again. @throws VoucherException not_empty */
    public static function use(Fund $fund, bool $active): Fund
    {
        return DB::transaction(function () use ($fund, $active) {
            [$row, $business] = self::lock($fund);

            if (! $active && ($has = Funds::money((string) $row->business_id, (string) $row->getKey())) !== 0) {
                self::refuse('not_empty', ['fund' => $row->name, 'sum' => Money::show($has)], 'fund');
            }

            return self::write($row, ['active' => $active], $active ? 'taken_out' : 'put_away', $business);
        });
    }

    /** A name nobody has yet: the wished one, or with a number behind it. For a fund that is made in one press (batch 32). */
    public static function freeName(Business $business, string $wish): string
    {
        $wish = mb_substr(trim($wish), 0, 74);
        $taken = self::all($business)->pluck('name')->map(fn (string $n) => mb_strtolower(trim($n)))->all();

        for ($name = $wish, $i = 2; in_array(mb_strtolower($name), $taken, true); $i++) {
            $name = $wish.' '.strtr((string) $i, array_combine(range('0', '9'), mb_str_split('০১২৩৪৫৬৭৮৯')));
        }

        return $name;
    }

    /** One place up in the list. */
    public static function up(Fund $fund): void
    {
        DB::transaction(function () use ($fund) {
            [$row, $business] = self::lock($fund);
            $rows = self::all($business)->where('active', $row->active)->orderBy('sort')->orderBy('name')->get()->values();
            $at = $rows->search(fn (Fund $f) => $f->is($row));

            if ($at === false || $at === 0) {
                return;
            }

            $rows->splice($at, 1);
            $rows->splice($at - 1, 0, [$row]);
            $rows->each(fn (Fund $f, int $i) => $f->sort === $i + 1 || $f->forceFill(['sort' => $i + 1])->save());
        });
    }

    /** @return array{0: Fund, 1: Business} */
    private static function lock(Fund $fund): array
    {
        // In the order of a voucher: first the fund, then the business.
        $row = Fund::query()->withoutGlobalScope('business')->whereKey($fund->getKey())->lock(Funds::LOCK)->firstOrFail();

        return [$row, Business::query()->whereKey($fund->business_id)->lockForUpdate()->firstOrFail()];
    }

    /** @param array<string, mixed> $values @param array<string, mixed> $meta */
    private static function write(Fund $row, array $values, string $event, Business $business, array $meta = []): Fund
    {
        $before = self::facts($row);
        $row->forceFill($values)->save();
        $changes = Audit::compare($before, self::facts($row));

        if ($changes !== []) {
            Audit::record(Funds::area($business).'.fund.'.$event, $row, summary: __('funds.audit.'.$event, ['name' => $row->name], 'bn'), changes: $changes, meta: $meta, business: $business);
        }

        return $row;
    }

    private static function free(Business $business, string $name, ?string $but = null): void
    {
        $same = fn (string $a, string $b): bool => mb_strtolower(trim($a)) === mb_strtolower(trim($b));

        if (self::all($business)->when($but, fn ($q) => $q->whereKeyNot($but))->pluck('name')->contains(fn (string $n) => $same($n, $name)) || $same($name, __('funds.general', [], 'bn')) || $same($name, __('funds.general', [], 'en'))) {
            self::refuse('name_taken', ['name' => $name], 'name');
        }
    }

    private static function all(Business $business): Builder
    {
        return Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function columns(array $data): array
    {
        return ['name' => trim((string) $data['name']), 'target_paisa' => filled($data['target_paisa'] ?? null) ? (int) $data['target_paisa'] : null, 'note' => filled($data['note'] ?? null) ? $data['note'] : null];
    }

    /**
     * M51.04 What the money of a purpose fund is for, who gave it and until
     * when. A donor from abroad stands on no fund while money from abroad is
     * shut (ClubGifts\Support\Foreign). Batch 32.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws VoucherException donor, donor_abroad
     */
    private static function purpose(Business $business, string $kind, array $data, ?Fund $old = null): array
    {
        if ($kind !== Fund::PURPOSE) {
            return [];
        }

        $out = [];

        foreach (['what_for', 'donor_id', 'until_on'] as $key) {
            array_key_exists($key, $data) && $out[$key] = filled($data[$key]) ? $data[$key] : null;
        }

        if (($id = $out['donor_id'] ?? null) !== null && $id !== $old?->donor_id) {
            $party = Gifts::known($business, (string) $id, [People::DONOR]) ?? self::refuse('donor', [], 'donor_id');
            Foreign::isFrom($party) && Foreign::closed($business) !== null && self::refuse('donor_abroad', [], 'donor_id');
        }

        return $out;
    }

    /** The donor is never named here: only that one is written. @return array<string, mixed> */
    private static function facts(Fund $f): array
    {
        return ($f->kind === Fund::PURPOSE ? ['what_for' => $f->what_for, 'has_donor' => $f->donor_id !== null, 'until_on' => $f->until_on?->toDateString()] : []) + ['name' => $f->name, 'kind' => $f->kind, 'target_taka' => $f->target_paisa === null ? null : Money::toTaka($f->target_paisa), 'note' => $f->note, 'closed' => (bool) $f->closed, 'active' => (bool) $f->active];
    }

    /** @param array<string, string|int> $values */
    private static function refuse(string $reason, array $values, string $field): never
    {
        throw new VoucherException('fund_'.$reason, (string) Funds::say('errors.'.$reason, $values), ['field' => $field]);
    }
}
