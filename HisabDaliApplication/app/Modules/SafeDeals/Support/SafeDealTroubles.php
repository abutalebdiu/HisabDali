<?php

namespace App\Modules\SafeDeals\Support;

use App\Models\User;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealTrouble;
use Closure;
use Illuminate\Http\UploadedFile;

/**
 * M80.18 The two do not agree. Each says what is wrong, with pictures; they
 * can settle it themselves (so much back, the thing back first or not), or an
 * admin decides and one of the two may ask once more within appeal_hours,
 * which another admin looks at. Money moves only when it is final. Nobody
 * decides about his own deal. When the thing goes back first, the buyer has
 * the money once the seller says that it is there; if somebody says otherwise,
 * an admin looks again. Added by hand (batch 48).
 */
final class SafeDealTroubles
{
    /** What this person can say is wrong now; empty = nothing. @return list<string> */
    public static function reasons(SafeDeal $deal, string $side): array
    {
        return match (true) {
            $side === SafeDeal::BUYER && $deal->state === SafeDeal::LOOKING => array_values(array_diff(SafeDealTrouble::BUYER_REASONS, ['not_come'])),
            $side === SafeDeal::BUYER && $deal->state === SafeDeal::SENT => ['not_come', 'other'],
            // He gave it back and the seller does not say so.
            $side === SafeDeal::BUYER && $deal->state === SafeDeal::RETURNING => ['other'],
            $side === SafeDeal::SELLER && $deal->state === SafeDeal::PAID && $deal->way === SafeDeal::PERSON => ['no_code'],
            $side === SafeDeal::SELLER && $deal->state === SafeDeal::SENT && $deal->sent_at->lte(now()->subDays((int) SafeDealSettings::get('arrive_days'))) => ['no_word', 'other'],
            $side === SafeDeal::SELLER && $deal->state === SafeDeal::RETURNING => ['not_back', 'other'],
            default => [],
        };
    }

    /** @param list<UploadedFile> $photos @throws SafeDealException */
    public static function open(SafeDeal $deal, User $user, string $reason, string $words, array $photos): SafeDeal
    {
        $side = $deal->sideOf($user);

        return SafeDealPhotos::with($photos, fn (array $paths) => SafeDeals::move($deal, $user, $side, SafeDeal::WITH_MONEY, function (SafeDeal $row) use ($user, $side, $reason, $words, $paths) {
            in_array($reason, self::reasons($row, $side), true) || throw new SafeDealException('moved');
            self::start($row, $side, $reason, $words, $user, $paths);
        }));
    }

    /** An admin takes a deal that stands still into his hands. @throws SafeDealException */
    public static function openByAdmin(SafeDeal $deal, string $words, User $admin): SafeDeal
    {
        return self::byAdmin($deal, $admin, function (SafeDeal $row) use ($words, $admin) {
            in_array($row->state, [SafeDeal::PAID, SafeDeal::SENT, SafeDeal::LOOKING, SafeDeal::RETURNING], true) || throw new SafeDealException('moved');
            self::start($row, 'admin', 'other', $words, $admin, []);
        });
    }

    /** The other one says how it was, once. @param list<UploadedFile> $photos @throws SafeDealException */
    public static function answer(SafeDeal $deal, User $user, string $words, array $photos): SafeDeal
    {
        $side = $deal->sideOf($user);

        return SafeDealPhotos::with($photos, fn (array $paths) => self::between($deal, $user, $side, [SafeDealTrouble::OPEN], function (SafeDealTrouble $t, SafeDeal $row) use ($user, $side, $words, $paths) {
            $t->side !== $side && $t->other_at === null || throw new SafeDealException('answered');
            $t->forceFill(['other_words' => $words, 'other_at' => now()])->save();
            SafeDealPhotos::attach((string) $row->getKey(), (string) $t->getKey(), $side, $paths);
            SafeDeals::step($row, 'answered', $side, $user);
            SafeDealNotices::tell($row, SafeDeal::other($side), 'answered', more: '.'.$t->getKey());
        }));
    }

    /** "So much back, and the thing back first or not"; a new one takes the place of the old. @throws SafeDealException */
    public static function offer(SafeDeal $deal, User $user, int $paisa, bool $goods): SafeDeal
    {
        $side = $deal->sideOf($user);

        return self::between($deal, $user, $side, [SafeDealTrouble::OPEN], function (SafeDealTrouble $t, SafeDeal $row) use ($user, $side, $paisa, $goods) {
            $paisa >= 0 && $paisa <= $row->price_paisa || throw new SafeDealException('over_price', field: 'back');
            $t->forceFill(['offer_side' => $side, 'offer_paisa' => $paisa, 'offer_goods' => $goods && $paisa > 0])->save();
            SafeDeals::step($row, 'offered', $side, $user, $paisa);
            SafeDealNotices::tell($row, SafeDeal::other($side), 'offered', more: '.'.$row->steps()->count());
        });
    }

    /** The other one takes exactly what was read on the page. @throws SafeDealException */
    public static function take(SafeDeal $deal, User $user, int $paisa, bool $goods): SafeDeal
    {
        $side = $deal->sideOf($user);

        return self::between($deal, $user, $side, [SafeDealTrouble::OPEN], function (SafeDealTrouble $t, SafeDeal $row) use ($user, $side, $paisa, $goods) {
            $t->offer_side === SafeDeal::other($side) && $t->offer_paisa === $paisa && $t->offer_goods === $goods || throw new SafeDealException('offer_moved');
            $t->forceFill(['state' => SafeDealTrouble::FINAL, 'settled_by' => 'agreed', 'back_paisa' => $paisa, 'goods_back' => $goods, 'final_at' => now()])->save();
            SafeDeals::step($row, 'taken', $side, $user, $paisa);
            self::follow($row, $t, $side, $user);
        });
    }

    /** One of the two asks for another look, once. @throws SafeDealException */
    public static function appeal(SafeDeal $deal, User $user, string $words): SafeDeal
    {
        $side = $deal->sideOf($user);

        return self::between($deal, $user, $side, [SafeDealTrouble::DECIDED], function (SafeDealTrouble $t, SafeDeal $row) use ($user, $side, $words) {
            $t->appeal_until->isPast() && throw new SafeDealException('late');
            $t->forceFill(['state' => SafeDealTrouble::APPEALED, 'appeal_side' => $side, 'appeal_words' => $words, 'appealed_at' => now()])->save();
            $row->forceFill(['stuck_at' => null])->save();
            SafeDeals::step($row, 'appealed', $side, $user);
            SafeDeals::audit($row, 'appealed');
            SafeDealNotices::tell($row, SafeDeal::other($side), 'appealed', more: '.'.$t->getKey());
            SafeDealNotices::admins($row, 'admin.safe_deal.decide', 'appeal', '.'.$t->getKey());
        });
    }

    /** The first decision, or the last one after an appeal by another admin. @throws SafeDealException */
    public static function decide(SafeDeal $deal, int $paisa, bool $goods, string $words, User $admin): SafeDeal
    {
        return self::byAdmin($deal, $admin, function (SafeDeal $row) use ($paisa, $goods, $words, $admin) {
            $t = self::current($row, [SafeDealTrouble::OPEN, SafeDealTrouble::APPEALED]);
            $paisa >= 0 && $paisa <= $row->price_paisa || throw new SafeDealException('over_price', field: 'back');
            $what = ['back_paisa' => $paisa, 'goods_back' => $goods && $paisa > 0];

            if ($t->state === SafeDealTrouble::APPEALED) {
                (string) $t->decided_by !== (string) $admin->getKey() || throw new SafeDealException('other_admin', words: 'safe_deals_admin');
                $t->forceFill($what + ['state' => SafeDealTrouble::FINAL, 'settled_by' => 'appeal', 'final_words' => $words, 'final_by' => $admin->getKey(), 'final_at' => now()])->save();
                SafeDeals::step($row, 'final', 'admin', $admin, $paisa);
                SafeDeals::audit($row, 'final');
                self::follow($row, $t, 'admin', $admin);

                return;
            }

            $t->forceFill($what + ['state' => SafeDealTrouble::DECIDED, 'settled_by' => 'decision', 'decision_words' => $words, 'decided_by' => $admin->getKey(), 'decided_at' => now(), 'appeal_until' => now()->addHours((int) SafeDealSettings::get('appeal_hours'))])->save();
            $row->forceFill(['stuck_at' => null])->save();
            SafeDeals::step($row, 'decided', 'admin', $admin, $paisa);
            SafeDeals::audit($row, 'decided');

            foreach ([SafeDeal::BUYER, SafeDeal::SELLER] as $side) {
                SafeDealNotices::tell($row, $side, 'decided', more: '.'.$t->getKey());
            }
        });
    }

    /** The seller has the thing back: now the buyer gets the money. @throws SafeDealException */
    public static function returned(SafeDeal $deal, User $user): SafeDeal
    {
        return SafeDeals::move($deal, $user, SafeDeal::SELLER, [SafeDeal::RETURNING], function (SafeDeal $row) use ($user) {
            $t = $row->troubles()->where('state', SafeDealTrouble::FINAL)->firstOrFail();
            SafeDeals::finish($row, (int) $t->back_paisa, true, SafeDeal::SELLER, $user, 'returned', 'returned');
        });
    }

    /** The job: decisions nobody asked about again become final. */
    public static function run(): int
    {
        return SafeDeals::each(SafeDeal::query()->where('safe_deals.state', SafeDeal::TROUBLE)->whereHas('troubles', fn ($q) => $q->where('state', SafeDealTrouble::DECIDED)->where('appeal_until', '<=', now())), function (SafeDeal $row) {
            $t = $row->troubles()->where('state', SafeDealTrouble::DECIDED)->where('appeal_until', '<=', now())->lockForUpdate()->first();

            if ($t === null || $row->state !== SafeDeal::TROUBLE) {
                return false;
            }

            $t->forceFill(['state' => SafeDealTrouble::FINAL, 'final_at' => now()])->save();
            self::follow($row, $t, 'system', null);

            return true;
        });
    }

    // -------------------------------------------------------------- inside

    /** @param list<string> $paths */
    private static function start(SafeDeal $row, string $side, string $reason, string $words, User $user, array $paths): void
    {
        $t = new SafeDealTrouble;
        $t->forceFill(['safe_deal_id' => $row->getKey(), 'side' => $side, 'reason' => $reason, 'words' => $words])->save();
        $row->forceFill(['state' => SafeDeal::TROUBLE, 'stuck_at' => null, 'code' => null])->save();
        SafeDealPhotos::attach((string) $row->getKey(), (string) $t->getKey(), $side, $paths);
        SafeDeals::step($row, 'trouble', $side, $user);
        SafeDeals::audit($row, 'trouble', ['reason' => $reason]);

        foreach ([SafeDeal::BUYER, SafeDeal::SELLER] as $one) {
            $one === $side || SafeDealNotices::tell($row, $one, 'trouble', more: '.'.$t->getKey());
        }

        if ($side !== 'admin') {
            SafeDeals::say($row, $side, 'deal_trouble');
            SafeDealNotices::admins($row, 'admin.safe_deal.decide', 'trouble', '.'.$t->getKey());
        }
    }

    /** It is final: the thing goes back first, or the money moves now. */
    private static function follow(SafeDeal $row, SafeDealTrouble $t, string $side, ?User $user): void
    {
        if ($t->goods_back) {
            $row->forceFill(['state' => SafeDeal::RETURNING, 'return_by' => now()->addDays((int) SafeDealSettings::get('return_days')), 'stuck_at' => null])->save();
            SafeDeals::step($row, 'returning', $side, $user);

            foreach ([SafeDeal::BUYER, SafeDeal::SELLER] as $one) {
                SafeDealNotices::tell($row, $one, 'returning.'.$one, more: '.'.$t->getKey());
            }

            return;
        }

        SafeDeals::finish($row, (int) $t->back_paisa, false, $side, $user, $t->settled_by === 'agreed' ? 'agreed' : 'decided', $t->settled_by === 'agreed' ? 'returned' : 'dispute');
    }

    /** @param list<string> $states @throws SafeDealException moved */
    private static function current(SafeDeal $row, array $states): SafeDealTrouble
    {
        $t = $row->state === SafeDeal::TROUBLE ? $row->troubles()->where('state', '!=', SafeDealTrouble::FINAL)->lockForUpdate()->first() : null;

        return $t !== null && in_array($t->state, $states, true) ? $t : throw new SafeDealException('moved');
    }

    /** @param list<string> $states @param Closure(SafeDealTrouble, SafeDeal): void $do */
    private static function between(SafeDeal $deal, User $user, string $side, array $states, Closure $do): SafeDeal
    {
        return SafeDeals::move($deal, $user, $side, [SafeDeal::TROUBLE], fn (SafeDeal $row) => $do(self::current($row, $states), $row));
    }

    /** @param Closure(SafeDeal): void $do @throws SafeDealException own_deal */
    private static function byAdmin(SafeDeal $deal, User $admin, Closure $do): SafeDeal
    {
        $deal->isOf((string) $admin->getKey()) && throw new SafeDealException('own_deal', words: 'safe_deals_admin');

        return SafeDeals::tries(function () use ($deal, $do) {
            $row = SafeDeals::lock((string) $deal->getKey());
            $do($row);

            return $row->refresh();
        });
    }
}
