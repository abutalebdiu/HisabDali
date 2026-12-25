<?php

namespace App\Modules\FamilyRemits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\FamilyRemits\Models\FamilyRemit;
use App\Modules\FamilyRemits\Models\FamilyRemitUse;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M53.04 The only writer of family_remit_uses: "this was paid from the money
 * from abroad". Any entry by which money left the family's places can be
 * ticked: a cost, savings put in, a loan given back. The oldest money with
 * something left is used first, only money that had come by that day, and one
 * entry may take from several. Never more than the entry, never more than
 * what is left of the money: the vouchers first, then one lock for the whole
 * family.
 *
 * Added by hand (batch 33).
 */
final class RemitUses
{
    /** Ticks an entry as far as the money goes. @return int paisa now paid from money from abroad */
    public static function tick(Business $business, string $voucherId, string $userId): int
    {
        return DB::transaction(function () use ($business, $voucherId, $userId) {
            $voucher = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($voucherId)->lockForUpdate()->first();

            if ($voucher === null || ! $voucher->isPosted()) {
                return 0;
            }

            self::lock($business);
            $done = (int) self::rows($business)->where('voucher_id', $voucherId)->whereIn('remit_id', Remits::query($business)->select('family_remits.id'))->sum('paisa');
            $open = (RemitBook::outOf([$voucherId])[$voucherId] ?? 0) - $done;
            $day = $voucher->voucher_date->format('Y-m-d');

            foreach ($open <= 0 ? [] : RemitBook::all($business) as $r) {
                if ($open === 0) {
                    break;
                }
                if ($r['left'] <= 0 || $r['day'] > $day) {
                    continue;
                }

                $part = min($open, $r['left']);
                $row = self::rows($business)->where('remit_id', $r['id'])->where('voucher_id', $voucherId)->first() ?? new FamilyRemitUse;
                $row->forceFill(['business_id' => $business->getKey(), 'remit_id' => $r['id'], 'voucher_id' => $voucherId, 'paisa' => (int) $row->paisa + $part, 'created_by' => $row->created_by ?? $userId])->save();
                $open -= $part;
                $done += $part;
            }

            return $done;
        });
    }

    /** Many at once, the oldest entry first. @param list<string> $voucherIds @return array{ticked: int, left_out: int} */
    public static function tickMany(Business $business, array $voucherIds, string $userId): array
    {
        return DB::transaction(function () use ($business, $voucherIds, $userId) {
            $ids = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_filter($voucherIds, Str::isUuid(...)))->where('status', Voucher::POSTED)->orderBy('id')->lockForUpdate()->get(['id', 'voucher_date', 'created_at']);
            $ticked = 0;

            foreach ($ids->sortBy(fn (Voucher $v) => [$v->voucher_date->format('Y-m-d'), (string) $v->created_at]) as $v) {
                $ticked += self::tick($business, (string) $v->getKey(), $userId) > 0 ? 1 : 0;
            }

            $ticked === 0 || Audit::record('home.family.remit.ticked', summary: __('family_remits.audit.ticked', ['n' => $ticked], 'bn'), meta: ['vouchers' => $ids->modelKeys()], business: $business);

            return ['ticked' => $ticked, 'left_out' => $ids->count() - $ticked];
        });
    }

    public static function untick(Business $business, string $voucherId): int
    {
        return DB::transaction(function () use ($business, $voucherId) {
            self::lock($business);
            $n = self::rows($business)->where('voucher_id', $voucherId)->delete();
            $n === 0 || Audit::record('home.family.remit.unticked', summary: __('family_remits.audit.unticked', [], 'bn'), meta: ['vouchers' => [$voucherId]], business: $business);

            return $n;
        });
    }

    /** After an entry was corrected: its ticks move to the new one and never say more than it. */
    public static function follow(Voucher $old, Voucher $new): void
    {
        if (! DB::table('family_remit_uses')->where('voucher_id', $old->getKey())->exists()) {
            return;
        }

        DB::transaction(function () use ($old, $new) {
            self::lock((string) $old->business_id);
            DB::table('family_remit_uses')->where('voucher_id', $old->getKey())->whereNotIn('remit_id', DB::table('family_remit_uses')->where('voucher_id', $new->getKey())->select('remit_id'))->update(['voucher_id' => $new->getKey(), 'updated_at' => now()]);
            $days = self::days(DB::table('family_remit_uses')->where('voucher_id', $new->getKey())->pluck('remit_id')->all());
            $day = $new->voucher_date->format('Y-m-d');
            $uses = FamilyRemitUse::query()->withoutGlobalScope('business')->where('voucher_id', $new->getKey())->get()->sortBy(fn ($u) => $days[(string) $u->remit_id] ?? '');
            self::fit($uses, RemitBook::outOf([(string) $new->getKey()])[(string) $new->getKey()] ?? 0, fn (FamilyRemitUse $u) => ($days[(string) $u->remit_id] ?? '9') <= $day);
        });
    }

    /** After money from abroad was corrected: the first entries keep their tick, as far as the new sum goes. */
    public static function fitRemit(FamilyRemit $remit): void
    {
        DB::transaction(function () use ($remit) {
            self::lock((string) $remit->business_id);
            $day = self::days([(string) $remit->getKey()])[(string) $remit->getKey()] ?? '9';
            $came = RemitBook::cameOf([(string) $remit->voucher_id])[(string) $remit->voucher_id] ?? 0;
            // A use of an entry that was taken back holds nothing.
            $of = Voucher::query()->withoutGlobalScope('business')->whereIn('id', FamilyRemitUse::query()->withoutGlobalScope('business')->where('remit_id', $remit->getKey())->select('voucher_id'))->where('status', Voucher::POSTED)->get(['id', 'voucher_date'])->mapWithKeys(fn (Voucher $v) => [(string) $v->getKey() => $v->voucher_date->format('Y-m-d')])->all();
            $uses = FamilyRemitUse::query()->withoutGlobalScope('business')->where('remit_id', $remit->getKey())->whereIn('voucher_id', array_keys($of))->orderBy('created_at')->get()->sortBy(fn ($u) => $of[(string) $u->voucher_id]);
            self::fit($uses, $came, fn (FamilyRemitUse $u) => $day <= $of[(string) $u->voucher_id]);
        });
    }

    /**
     * The tick on a form that writes a cost (partial family_remits::partials.tick): put on, taken off, or, when the form had no tick, left as
     * it is. Only for who may write about this money and sees all of the family.
     */
    public static function fromForm(Request $request, Voucher $voucher): void
    {
        $business = CurrentBusiness::get();

        if (! $request->boolean('from_abroad_asked') || ! Family::on($business) || ! self::mayTick()) {
            return;
        }

        if ($request->boolean('from_abroad')) {
            self::tick($business, (string) $voucher->getKey(), (string) $request->user()->getKey());
        } else {
            self::untick($business, (string) $voucher->getKey());
        }
    }

    public static function mayTick(): bool
    {
        return Access::allows('home.family.remit.record') && FamilyRights::mine()->seesAll();
    }

    // ------------------------------------------------------------- inside

    /** @param iterable<FamilyRemitUse> $uses in the order they keep their part @param callable(FamilyRemitUse): bool $stays */
    private static function fit(iterable $uses, int $room, callable $stays): void
    {
        foreach ($uses as $use) {
            $part = $stays($use) ? min($room, (int) $use->paisa) : 0;
            $room -= $part;
            $part <= 0 ? $use->delete() : ($part === (int) $use->paisa || $use->forceFill(['paisa' => $part])->save());
        }
    }

    /** @param list<string> $remitIds @return array<string, string> the day each came */
    private static function days(array $remitIds): array
    {
        return DB::table('family_remits as r')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')->whereIn('r.id', $remitIds)->pluck('v.voucher_date', 'r.id')->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }

    private static function rows(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return FamilyRemitUse::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    private static function lock(Business|string $business): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['family.remits.'.($business instanceof Business ? $business->getKey() : $business)]);
    }
}
