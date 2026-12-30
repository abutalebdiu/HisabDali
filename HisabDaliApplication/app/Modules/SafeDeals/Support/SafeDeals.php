<?php

namespace App\Modules\SafeDeals\Support;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Support\AdChatException;
use App\Modules\AdChats\Support\AdChats;
use App\Modules\AdChats\Support\AdContacts;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealPhoto;
use App\Modules\SafeDeals\Models\SafeDealStep;
use App\Modules\SafeDeals\Models\SafeDealTrouble;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M80.18 The way of a safe deal: asked, agreed, paid, handed over, looked at,
 * done, or called off. A disagreement is SafeDealTroubles, the money itself
 * SafeDealMoney. HisabDali holds nothing: the licensed payment company does.
 *
 *  - asking and saying yes need the gate (SafeDealGate); a deal with money is
 *    finished also when the gate is shut meanwhile, one without ends;
 *  - before the thing was handed over either of the two can call it off, and
 *    all the money goes back;
 *  - run() is the job: days that are over, a word before they are, and deals
 *    that stand still for the admins.
 *
 * Locks: the person (AdContacts::lockPerson), the ad, the deal, then the rest.
 * Added by hand (batch 48).
 */
final class SafeDeals
{
    public const PURPOSE = 'safe_deal';

    /** This person's deal, or 404. */
    public static function mine(User $user, string $number): SafeDeal
    {
        return SafeDeal::query()->ofPerson($user)->where('number', $number)->with(['ad.photos', 'buyer:id,name', 'seller:id,name', 'steps', 'troubles.photos', 'photos', 'hold.payment', 'payout.account'])->firstOrFail();
    }

    /** The buyer wants a safe deal for the price of the ad, or the one they agreed on. @throws SafeDealException */
    public static function ask(User $user, string $adId, ?string $words, string $formKey): SafeDeal
    {
        try {
            return self::tries(function () use ($user, $adId, $words, $formKey) {
                AdContacts::lockPerson((string) $user->getKey());
                $sent = SafeDeal::query()->where('buyer_id', $user->getKey())->where('form_key', $formKey)->first();

                if ($sent !== null) {
                    return $sent;
                }

                SafeDealGate::assertOpen();
                $ad = Ad::query()->with(['category.parent', 'user'])->lockForUpdate()->findOrFail($adId);
                AdContacts::check($user, $ad);
                ($why = SafeDealAds::whyNotAd($ad)) === null || throw new SafeDealException($why);
                SafeDealAds::isTaken($adId) && throw new SafeDealException('taken');
                SafeDeal::query()->running()->where('ad_id', $adId)->where('buyer_id', $user->getKey())->exists() && throw new SafeDealException('asked_already');
                ['paisa' => $price, 'offer' => $offer] = SafeDealAds::price($user, $ad);
                $price !== null || throw new SafeDealException('price');
                ($why = SafeDealAds::whyNotPrice($price)) === null || throw new SafeDealException($why);
                $fee = SafeDealSettings::fee($price);
                $by = $fee > 0 ? (string) SafeDealSettings::get('fee_by') : null;
                $deal = new SafeDeal;
                $deal->forceFill([
                    'number' => self::nextNumber(), 'form_key' => $formKey, 'ad_id' => $ad->getKey(), 'ad_number' => (string) $ad->number, 'ad_title' => mb_substr((string) $ad->title, 0, 200), 'ad_offer_id' => $offer?->getKey(),
                    'buyer_id' => $user->getKey(), 'seller_id' => $ad->user_id, 'price_paisa' => $price, 'fee_bp' => $fee > 0 ? (int) SafeDealSettings::get('fee_bp') : 0, 'fee_by' => $by, 'fee_paisa' => $fee,
                    'pay_paisa' => $price + ($by === SafeDeal::BUYER ? $fee : 0), 'buyer_words' => blank($words) ? null : $words, 'answer_by' => now()->addHours((int) SafeDealSettings::get('answer_hours')),
                ]);
                $chat = AdChats::open($user, $adId, function (AdChat $chat) use ($deal, $user) {
                    $deal->forceFill(['ad_chat_id' => $chat->getKey()])->save();
                    AdChats::step($chat, AdChat::BUYER, $user, 'deal_asked', $deal->price_paisa);
                });
                self::step($deal->setRelation('chat', $chat), 'asked', SafeDeal::BUYER, $user, $price);
                self::audit($deal, 'asked');
                SafeDealNotices::tell($deal, SafeDeal::SELLER, 'asked');

                return $deal;
            });
        } catch (AdChatException $e) {
            throw new SafeDealException($e->reason, $e->values, 'deal', 'ad_chat');
        }
    }

    /** The seller agrees and says how the thing is given; the ad is reserved. @throws SafeDealException */
    public static function agree(SafeDeal $deal, User $user, string $way, ?string $words): SafeDeal
    {
        return self::move($deal, $user, SafeDeal::SELLER, [SafeDeal::ASKED], function (SafeDeal $row) use ($user, $way, $words) {
            SafeDealGate::assertOpen();
            in_array($way, SafeDeal::WAYS, true) || throw new SafeDealException('way', field: 'way');
            $row->answer_by->isPast() && throw new SafeDealException('late');
            $ad = $row->ad;
            ($ad !== null && $ad->isShown()) || throw new SafeDealException('ad_gone');
            ($why = SafeDealAds::whyNotAd($ad)) === null || throw new SafeDealException($why);
            SafeDealAds::isTaken((string) $ad->getKey()) && throw new SafeDealException('taken');
            $row->forceFill(['state' => SafeDeal::AGREED, 'way' => $way, 'way_words' => blank($words) ? null : $words, 'agreed_at' => now(), 'pay_by' => now()->addHours((int) SafeDealSettings::get('pay_hours'))])->save();
            SafeDealAds::reserve($ad);
            self::step($row, 'agreed', SafeDeal::SELLER, $user);
            self::say($row, SafeDeal::SELLER, 'deal_yes');
            self::audit($row, 'agreed', ['way' => $way]);
            SafeDealNotices::tell($row, SafeDeal::BUYER, 'agreed');

            // One deal has the ad: the others who asked are told at once.
            foreach (SafeDeal::query()->where('ad_id', $row->ad_id)->where('state', SafeDeal::ASKED)->orderBy('id')->lockForUpdate()->get() as $other) {
                self::off($other, 'taken', 'system', null);
            }
        });
    }

    /**
     * To the payment company; a try that is still open is asked about first, one begun a moment ago goes on.
     *
     * @return string|null the company's page; null when it turned out to be paid
     *
     * @throws SafeDealException|OnlinePaymentException
     */
    public static function pay(SafeDeal $deal, User $user, string $gateway): ?string
    {
        (string) $deal->buyer_id === (string) $user->getKey() || throw new SafeDealException('not_yours');
        self::askCompany($deal);
        $deal->refresh();

        if (in_array($deal->state, SafeDeal::WITH_MONEY, true)) {
            return null;
        }

        $deal->state === SafeDeal::AGREED || throw new SafeDealException('moved');
        $deal->pay_by->isPast() && throw new SafeDealException('late');
        SafeDealGate::assertOpen();
        // Held for an admin's look, deleted, or one of the two was shut out meanwhile: no new money goes there.
        $deal->ad !== null && $deal->ad->held_at === null && $deal->ad->state !== Ad::REJECTED && AdSanction::banOf((string) $deal->seller_id) === null && $deal->seller?->isActive() || throw new SafeDealException('ad_gone');
        ($why = SafeDealAds::whyNotAd($deal->ad) ?? SafeDealAds::whyNotBuyer($user)) === null || throw new SafeDealException($why);
        OwnPayments::inReview(self::PURPOSE, (string) $deal->getKey()) && throw new OnlinePaymentException('in_review');
        $same = self::payments($deal)->first(fn (OnlinePayment $p) => $p->state === OnlinePayment::WAITING && $p->gateway === $gateway && filled($p->pay_url) && $p->created_at->gt(now()->subMinutes(2)));

        return $same?->pay_url ?? OnlinePayments::beginSafeDeal((string) $deal->getKey(), $deal->pay_paisa, $gateway, (string) $user->getKey())[1];
    }

    /** Every try to pay, the newest first. @return Collection<int, OnlinePayment> */
    public static function payments(SafeDeal $deal): Collection
    {
        return OwnPayments::of(self::PURPOSE, (string) $deal->getKey());
    }

    /** The seller types the four digits the buyer said with the thing in the hand. @throws SafeDealException */
    public static function handOver(SafeDeal $deal, User $user, string $typed): SafeDeal
    {
        $code = SafeDealCodes::check($deal->fresh() ?? $deal, $user, $typed);

        return self::move($deal, $user, SafeDeal::SELLER, [SafeDeal::PAID], function (SafeDeal $row) use ($user, $code) {
            // A new one was made between the check and here.
            hash_equals((string) $row->code, $code) || throw new SafeDealException('code_wrong', field: 'code');
            self::looking($row, SafeDeal::SELLER, $user, 'handed');
        });
    }

    /** The buyer takes another code. @throws SafeDealException */
    public static function newCode(SafeDeal $deal, User $user): SafeDeal
    {
        return self::move($deal, $user, SafeDeal::BUYER, [SafeDeal::PAID], function (SafeDeal $row) {
            $row->way === SafeDeal::PERSON || throw new SafeDealException('moved');
            $row->forceFill(['code' => SafeDealCodes::fresh($row->code), 'code_tries' => 0])->save();
        });
    }

    /** The seller gave it to a courier. @param list<UploadedFile> $photos @throws SafeDealException */
    public static function send(SafeDeal $deal, User $user, string $courier, string $parcel, array $photos): SafeDeal
    {
        return SafeDealPhotos::with($photos, fn (array $paths) => self::move($deal, $user, SafeDeal::SELLER, [SafeDeal::PAID], function (SafeDeal $row) use ($user, $courier, $parcel, $paths) {
            $row->way === SafeDeal::COURIER || throw new SafeDealException('moved');
            $row->forceFill(['state' => SafeDeal::SENT, 'courier_name' => $courier, 'courier_no' => $parcel, 'sent_at' => now(), 'stuck_at' => null])->save();
            SafeDealPhotos::attach((string) $row->getKey(), null, SafeDeal::SELLER, $paths);
            self::step($row, 'sent', SafeDeal::SELLER, $user);
            self::say($row, SafeDeal::SELLER, 'deal_handed');
            self::audit($row, 'sent');
            SafeDealNotices::tell($row, SafeDeal::BUYER, 'sent');
        }));
    }

    /** The buyer has the parcel: now the hours to look at it begin. @throws SafeDealException */
    public static function got(SafeDeal $deal, User $user): SafeDeal
    {
        return self::move($deal, $user, SafeDeal::BUYER, [SafeDeal::SENT], fn (SafeDeal $row) => self::looking($row, SafeDeal::BUYER, $user, 'got'));
    }

    /** "It is all right": the money may go to the seller. @throws SafeDealException */
    public static function good(SafeDeal $deal, User $user): SafeDeal
    {
        return self::move($deal, $user, SafeDeal::BUYER, [SafeDeal::LOOKING], fn (SafeDeal $row) => self::finish($row, 0, false, SafeDeal::BUYER, $user, 'good'));
    }

    /** One of the two does not want it any more, before the thing was given: all the money goes back. @throws SafeDealException */
    public static function callOff(SafeDeal $deal, User $user): SafeDeal
    {
        $side = $deal->sideOf($user);

        return self::move($deal, $user, $side, [SafeDeal::ASKED, SafeDeal::AGREED, SafeDeal::PAID], fn (SafeDeal $row) => self::off($row, match (true) {
            $side === SafeDeal::BUYER => 'buyer_off', $row->state === SafeDeal::ASKED => 'refused', default => 'seller_off'
        }, $side, $user));
    }

    // ---------------------------------------------- the ad, the gate, the job

    /** The ad is gone, its row is locked by the caller: deals about it that have no money yet end. */
    public static function endOfAd(string $adId): void
    {
        foreach (SafeDeal::query()->where('ad_id', $adId)->whereIn('state', SafeDeal::NO_MONEY)->orderBy('id')->lockForUpdate()->get() as $row) {
            self::off($row, 'ad_gone', 'system', null);
        }
    }

    /** The gate was shut or the switch put off: what has no money yet ends. @return int how many */
    public static function endUnpaid(): int
    {
        return self::each(SafeDeal::query()->whereIn('state', SafeDeal::NO_MONEY), function (SafeDeal $row) {
            if (! in_array($row->state, SafeDeal::NO_MONEY, true) || ! SafeDealGate::stopped() || OwnPayments::inReview(self::PURPOSE, (string) $row->getKey())) {
                return false;
            }

            self::off($row, 'shut', 'system', null);

            return true;
        });
    }

    /**
     * The job, every ten minutes.
     *
     * @return array<string, int>
     */
    public static function run(): array
    {
        $done = ['shut' => SafeDealGate::stopped() ? self::endUnpaid() : 0];
        $in = fn (string $state) => SafeDeal::query()->where('state', $state);
        $soon = now()->addHours((int) SafeDealSettings::get('remind_hours'));

        $done['no_answer'] = self::each($in(SafeDeal::ASKED)->where('answer_by', '<=', now()), fn (SafeDeal $r) => $r->state === SafeDeal::ASKED && self::off($r, 'no_answer', 'system', null));
        $done['not_paid'] = self::each($in(SafeDeal::AGREED)->where('pay_by', '<=', now()), fn (SafeDeal $r) => $r->state === SafeDeal::AGREED && self::unpaid($r), self::askCompany(...));
        $done['reminded'] = self::each($in(SafeDeal::PAID)->whereNull('reminded_at')->whereBetween('hand_by', [now(), $soon]), fn (SafeDeal $r) => $r->state === SafeDeal::PAID && self::remind($r, SafeDeal::SELLER, 'hand_soon'))
            + self::each($in(SafeDeal::LOOKING)->whereNull('reminded_at')->where('look_until', '<=', $soon), fn (SafeDeal $r) => $r->state === SafeDeal::LOOKING && self::remind($r, SafeDeal::BUYER, 'look_soon', $soon));
        $done['not_handed'] = self::each($in(SafeDeal::PAID)->where('hand_by', '<=', now()), fn (SafeDeal $r) => $r->state === SafeDeal::PAID && self::off($r, 'not_handed', 'system', null));
        // Silence counts as "it is all right", but only after the word before.
        $done['done'] = self::each($in(SafeDeal::LOOKING)->whereNotNull('reminded_at')->where('look_until', '<=', now()), fn (SafeDeal $r) => $r->state === SafeDeal::LOOKING && $r->look_until->isPast() && self::finish($r, 0, false, 'system', null, 'silent'));
        $done['final'] = SafeDealTroubles::run();
        $done['still'] = self::each(self::standing()->whereNull('stuck_at'), function (SafeDeal $r) {
            $r->forceFill(['stuck_at' => now()])->save();
            SafeDealNotices::admins($r, 'admin.safe_deal.view', 'still', (string) $r->steps()->count());
            $r->state === SafeDeal::SENT && SafeDealNotices::tell($r, SafeDeal::BUYER, 'got_it');

            return true;
        });

        return $done;
    }

    /** Deals that stand still: an admin should look. @return Builder<SafeDeal> */
    public static function standing(): Builder
    {
        $days = now()->subDays((int) SafeDealSettings::get('stand_days'));

        return SafeDeal::query()->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('safe_deals.state', SafeDeal::SENT)->where('sent_at', '<=', now()->subDays((int) SafeDealSettings::get('arrive_days'))))
            ->orWhere(fn ($w) => $w->where('safe_deals.state', SafeDeal::RETURNING)->where('return_by', '<=', now()))
            ->orWhere(fn ($w) => $w->where('safe_deals.state', SafeDeal::TROUBLE)->whereHas('troubles', fn ($t) => $t->where(fn ($o) => $o->where('state', SafeDealTrouble::OPEN)->where('created_at', '<=', $days))->orWhere(fn ($o) => $o->where('state', SafeDealTrouble::APPEALED)->where('appealed_at', '<=', $days))))
            ->orWhere(fn ($w) => $w->where('safe_deals.state', SafeDeal::DONE)->whereHas('payout', fn ($p) => $p->where('state', '!=', 'sent')->where('created_at', '<=', $days))));
    }

    /** Account is deleted: what stands in the way (lang), or null; a deal without money is called off then. */
    public static function whyKeep(User $user): ?string
    {
        $n = SafeDeal::query()->ofPerson($user)->where(fn ($q) => $q->whereIn('state', SafeDeal::WITH_MONEY)->orWhere(fn ($w) => $w->where('state', SafeDeal::DONE)->where('seller_id', $user->getKey())->whereHas('payout', fn ($p) => $p->where('state', '!=', 'sent')))
            ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('payment_refunds as r')->join('online_payments as p', 'p.id', '=', 'r.online_payment_id')->where('p.purpose', self::PURPOSE)->whereColumn('p.about_id', 'safe_deals.id')->whereColumn('p.user_id', 'safe_deals.buyer_id')->where('p.user_id', $user->getKey())->where('r.state', '!=', 'done')))->count();

        return $n === 0 ? null : (string) __('safe_deals.account_keep', ['count' => Display::number($n)]);
    }

    /** M01.05 The account goes (never with money on the way, whyKeep): open wishes end, and what this person wrote, the pictures and the account number go. The sums stay without the person. */
    public static function forget(string $userId): void
    {
        self::each(SafeDeal::query()->whereIn('state', SafeDeal::NO_MONEY)->where(fn ($q) => $q->where('buyer_id', $userId)->orWhere('seller_id', $userId)), fn (SafeDeal $r) => in_array($r->state, SafeDeal::NO_MONEY, true) && self::off($r, (string) $r->buyer_id === $userId ? 'buyer_off' : 'seller_off', 'system', null));
        $ids = fn (string $side) => SafeDeal::query()->where($side.'_id', $userId)->pluck('id')->all();

        foreach ([SafeDeal::BUYER, SafeDeal::SELLER] as $side) {
            $mine = $ids($side);
            $photos = SafeDealPhoto::query()->whereIn('safe_deal_id', $mine)->where('side', $side);
            $paths = $photos->pluck('path')->all();
            $photos->delete();
            DB::afterCommit(fn () => SafeDealPhotos::remove($paths));
            SafeDealTrouble::query()->whereIn('safe_deal_id', $mine)->where('side', $side)->update(['words' => null]);
            // In one an admin opened the answer can be of either of the two.
            SafeDealTrouble::query()->whereIn('safe_deal_id', $mine)->whereIn('side', [SafeDeal::other($side), 'admin'])->update(['other_words' => null]);
            SafeDealTrouble::query()->whereIn('safe_deal_id', $mine)->where('appeal_side', $side)->update(['appeal_words' => null]);
        }

        SafeDeal::query()->where('buyer_id', $userId)->update(['buyer_words' => null, 'code' => null, 'buyer_id' => null]);
        SafeDeal::query()->where('seller_id', $userId)->update(['way_words' => null, 'courier_name' => null, 'courier_no' => null, 'seller_id' => null]);
        SafeDealAccounts::forget($userId);
    }

    // ------------------------------------------------- steps of the others

    /** The ad first, then the deal, both locked. @internal */
    public static function lock(string $id): SafeDeal
    {
        $adId = SafeDeal::query()->whereKey($id)->value('ad_id');
        $adId === null || Ad::query()->whereKey($adId)->lockForUpdate()->first(['id']);

        return SafeDeal::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /**
     * One step of one of the two.
     *
     * @internal
     *
     * @param  list<string>  $from
     * @param  Closure(SafeDeal): mixed  $do
     *
     * @throws SafeDealException not_yours, moved
     */
    public static function move(SafeDeal $deal, User $user, string $side, array $from, Closure $do): SafeDeal
    {
        return self::tries(function () use ($deal, $user, $side, $from, $do) {
            AdContacts::lockPerson((string) $user->getKey());
            $row = self::lock((string) $deal->getKey());
            $row->personOf($side) === (string) $user->getKey() || throw new SafeDealException('not_yours');
            in_array($row->state, $from, true) || throw new SafeDealException('moved');
            $do($row);

            return $row->refresh();
        });
    }

    /** The end without a sale, under the lock: money that came goes back whole, the ad is free again. @internal */
    public static function off(SafeDeal $row, string $why, string $side, ?User $user, string $refund = 'called_off'): bool
    {
        $had = in_array($row->state, SafeDeal::TAKING, true);
        SafeDealMoney::allBack($row, $refund);
        $row->forceFill(['state' => SafeDeal::OFF, 'end_reason' => $why, 'ended_at' => now(), 'code' => null, 'stuck_at' => null])->save();
        $had && SafeDealAds::free($row->ad_id);
        self::step($row, 'off_'.$why, $side, $user);
        self::say($row, in_array($side, [SafeDeal::BUYER, SafeDeal::SELLER], true) ? $side : SafeDeal::SELLER, 'deal_off');
        self::audit($row, 'off', ['why' => $why]);

        foreach ([SafeDeal::BUYER, SafeDeal::SELLER] as $one) {
            $one === $side || SafeDealNotices::tell($row, $one, 'off.'.$why);
        }

        return true;
    }

    /** The end with a sale, under the lock: so much goes back to the buyer, the rest may go to the seller. @internal */
    public static function finish(SafeDeal $row, int $back, bool $goodsBack, string $side, ?User $user, string $how, string $refund = 'dispute'): bool
    {
        if ($back >= $row->price_paisa) {
            return self::off($row, 'all_back', $side, $user, $refund);
        }

        SafeDealMoney::settle($row, $back, $refund);
        $row->forceFill(['state' => SafeDeal::DONE, 'ended_at' => now(), 'code' => null, 'stuck_at' => null])->save();
        $goodsBack ? SafeDealAds::free($row->ad_id) : SafeDealAds::sold($row, $row->price_paisa - $back);
        self::step($row, 'done_'.$how, $side, $user);
        self::say($row, in_array($side, [SafeDeal::BUYER, SafeDeal::SELLER], true) ? $side : SafeDeal::BUYER, 'deal_done');
        self::audit($row, 'done', ['how' => $how]);

        foreach ([SafeDeal::BUYER, SafeDeal::SELLER] as $one) {
            $one === $side || SafeDealNotices::tell($row, $one, $one === SafeDeal::SELLER ? 'done_seller' : 'done_buyer');
        }

        return true;
    }

    /** @internal */
    public static function step(SafeDeal $deal, string $what, string $side, ?User $user, ?int $paisa = null): void
    {
        (new SafeDealStep)->forceFill(['safe_deal_id' => $deal->getKey(), 'no' => 1 + (int) SafeDealStep::query()->where('safe_deal_id', $deal->getKey())->max('no'), 'what' => $what, 'side' => $side, 'user_id' => $user?->getKey(), 'paisa' => $paisa, 'created_at' => now()])->save();
    }

    /** A line in the talk about the ad, while it is there. @internal */
    public static function say(SafeDeal $deal, string $side, string $what): void
    {
        $chat = $deal->ad_chat_id === null ? null : AdChat::query()->find($deal->ad_chat_id);
        $user = $deal->personOf($side) === null ? null : User::query()->find($deal->personOf($side));

        if ($chat !== null && $user !== null && $chat->delete_after === null) {
            AdChats::step(AdChats::lock($chat), $side === SafeDeal::SELLER ? AdChat::POSTER : AdChat::BUYER, $user, $what, $deal->price_paisa);
        }
    }

    /** Never a sum or a word of the two. @param array<string, mixed> $meta @internal */
    public static function audit(SafeDeal $deal, string $what, array $meta = []): void
    {
        Audit::record('market.safe_deal.'.$what, $deal, summary: __('safe_deals_admin.audit.deal', ['number' => $deal->number, 'what' => __('safe_deals_admin.did.'.$what, [], 'bn')], 'bn'), meta: $meta, business: false);
    }

    /** A few more tries when two steps met: the locks are always taken in one order, but the tables of others are touched too. @internal */
    public static function tries(Closure $do): mixed
    {
        return DB::transaction($do, DB::transactionLevel() === 0 ? 3 : 1);
    }

    /**
     * Each one in its own transaction; one that fails never stops the others.
     *
     * @internal
     *
     * @param  Builder<SafeDeal>  $which
     * @param  Closure(SafeDeal): bool  $do  with the row locked
     * @param  Closure(SafeDeal): void|null  $before  outside the transaction
     */
    public static function each(Builder $which, Closure $do, ?Closure $before = null): int
    {
        $n = 0;

        foreach ($which->orderBy('safe_deals.id')->limit((int) SafeDealSettings::get('batch'))->pluck('safe_deals.id') as $id) {
            try {
                $before === null || $before(SafeDeal::query()->findOrFail($id));
                $n += self::tries(fn () => $do(self::lock((string) $id)) ? 1 : 0);
            } catch (Throwable $e) {
                Log::warning('safe_deals.job failed', ['deal' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $n;
    }

    // -------------------------------------------------------------- inside

    private static function looking(SafeDeal $row, string $side, User $user, string $what): void
    {
        $row->forceFill(['state' => SafeDeal::LOOKING, 'got_at' => now(), 'look_until' => now()->addHours((int) SafeDealSettings::get('look_hours')), 'reminded_at' => null, 'stuck_at' => null, 'code' => null, 'code_tries' => 0])->save();
        self::step($row, $what, $side, $user);
        $what === 'handed' && self::say($row, SafeDeal::SELLER, 'deal_handed');
        self::audit($row, $what);
        SafeDealNotices::tell($row, SafeDeal::other($side), $what);
    }

    /** Nobody paid in time; a sum an admin has to look at keeps it open, and so does a company that does not answer, for an hour. */
    private static function unpaid(SafeDeal $row): bool
    {
        if (OwnPayments::inReview(self::PURPOSE, (string) $row->getKey()) || ($row->pay_by->gt(now()->subHour()) && self::payments($row)->contains(fn (OnlinePayment $p) => $p->state === OnlinePayment::WAITING && $p->created_at->gt(now()->subMinutes(20))))) {
            return false;
        }

        return self::off($row, 'not_paid', 'system', null);
    }

    private static function remind(SafeDeal $row, string $side, string $key, ?Carbon $least = null): bool
    {
        // When the job stood still, the hours after the word are given all the same.
        $row->forceFill(['reminded_at' => now()] + ($least !== null && $row->look_until->lt(now()->addHour()) ? ['look_until' => $least] : []))->save();
        SafeDealNotices::tell($row, $side, $key);

        return true;
    }

    /** Tries that are still open are asked about; never inside a transaction. */
    private static function askCompany(SafeDeal $deal): void
    {
        foreach (self::payments($deal)->where('state', OnlinePayment::WAITING) as $open) {
            try {
                OnlinePayments::settle($open);
            } catch (Throwable $e) {
                Log::info('safe_deals.ask without an answer', ['payment' => $open->number, 'error' => $e::class]);
            }
        }
    }

    private static function nextNumber(): string
    {
        $stem = SafeDealSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('safe_deals.number'))");
        $last = DB::table('safe_deals')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) SafeDealSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
