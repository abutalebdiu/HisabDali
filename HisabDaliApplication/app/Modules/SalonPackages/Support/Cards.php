<?php

namespace App\Modules\SalonPackages\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonPackages\Models\SalonCard;
use App\Modules\SalonPackages\Models\SalonCardTerm;
use App\Modules\SalonPackages\Models\SalonPlan;
use App\Modules\SalonPackages\Models\SalonPlanEvent;
use App\Modules\SalonPackages\Support\Types\SalonPlanType;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M42.03 Membership cards: the only writer of salon_cards and their terms.
 * A customer has one open card with one number; paid for again it goes on
 * under the same number, from the day after its last day, or from today when
 * that is past. The fee is income at once (4958). A term keeps the percent
 * off of the day it was sold. Added by hand (batch 26).
 */
final class Cards
{
    /**
     * Sell a card, or renew the open one of the customer.
     *
     * @param  array<string, mixed>  $data  payments, auto_pay, notes, override_reason, form_key
     * @return array{card: SalonCard, term: SalonCardTerm, change_paisa: int, renewed: bool}
     *
     * @throws PlanException plan_gone|\App\Modules\Sales\Support\SalesException|\Throwable
     */
    public static function sell(Business $business, SalonPlan $plan, Party $party, array $data, string $userId): array
    {
        return DB::transaction(function () use ($business, $plan, $party, $data, $userId) {
            $id = (string) $business->getKey();
            $key = strtolower((string) $data['form_key']);
            // One at a time: the next number, and one open card for a customer.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['salon.cards:'.$id]);

            if (($have = SalonCardTerm::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $key)->first()) !== null) {
                return ['card' => $have->card, 'term' => $have, 'change_paisa' => 0, 'renewed' => false];
            }

            $plan = SalonPlan::query()->withoutGlobalScope('business')->where('business_id', $id)->lockForUpdate()->findOrFail($plan->getKey());

            if (! $plan->isCard() || ! $plan->isActive()) {
                throw new PlanException('plan_gone', [], 'plan_id');
            }

            [$voucher, $change] = PlanMoney::sold($business, 'salon_card', SalonPlanType::FEES, $plan->price_paisa, (string) $party->getKey(), ['notes' => $plan->name] + $data, $key, $userId);
            $card = self::open($business, (string) $party->getKey());
            $renewed = $card !== null;

            if ($card === null) {
                $card = new SalonCard;
                $card->forceFill(['business_id' => $id, 'party_id' => $party->getKey(), 'number' => self::nextNumber($id), 'state' => SalonCard::OPEN, 'created_by' => $userId])->save();
            }

            $today = PlanMoney::today();
            $last = $card->endsOn()?->toDateString();
            $from = $last !== null && $last >= $today ? Carbon::parse($last)->addDay()->toDateString() : $today;

            $term = new SalonCardTerm;
            $term->forceFill([
                'business_id' => $id, 'card_id' => $card->getKey(), 'plan_id' => $plan->getKey(), 'voucher_id' => $voucher->getKey(), 'name' => $plan->name, 'name_en' => $plan->name_en,
                'price_paisa' => $plan->price_paisa, 'services_bp' => $plan->services_bp, 'goods_bp' => $plan->goods_bp, 'starts_on' => $from, 'ends_on' => Packages::lastDay($from, $plan->months),
                'state' => SalonCardTerm::RUNNING, 'form_key' => $key, 'created_by' => $userId,
            ])->save();

            return ['card' => $card->unsetRelation('terms'), 'term' => $term, 'change_paisa' => $change, 'renewed' => $renewed];
        });
    }

    /** The card of a customer that is not cancelled, or null. */
    public static function open(Business $business, string $partyId): ?SalonCard
    {
        return SalonCard::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->where('state', SalonCard::OPEN)->with('terms')->first();
    }

    /** What takes something off a bill of that day. */
    public static function termFor(Business $business, ?string $partyId, ?string $day = null): ?SalonCardTerm
    {
        return $partyId === null ? null : self::open($business, $partyId)?->termOn($day ?? PlanMoney::today());
    }

    /** What was paid for days that are not over yet: the most that can go back. */
    public static function mostBack(SalonCard $card): int
    {
        return (int) self::ahead($card)->sum('price_paisa');
    }

    /**
     * @param  array<string, mixed>  $data  back (taka), off_due (taka), account_id, reason
     *
     * @throws PlanException card_closed, back_over, back_due|\Throwable
     */
    public static function cancel(SalonCard $card, array $data, string $userId): SalonPlanEvent
    {
        return DB::transaction(function () use ($card, $data, $userId) {
            // Not while the same card is being renewed: the new time would hang on a cancelled card (batch 27).
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['salon.cards:'.$card->business_id]);
            $row = SalonCard::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($card->getKey());
            $business = Business::query()->findOrFail($row->business_id);
            [$back, $off] = [Money::toPaisa(SaleBuilder::taka($data['back'] ?? 0)), Money::toPaisa(SaleBuilder::taka($data['off_due'] ?? 0))];
            $terms = self::ahead($row);

            if ($row->state !== SalonCard::OPEN) {
                throw new PlanException('card_closed');
            }
            if ($back + $off > (int) $terms->sum('price_paisa')) {
                throw new PlanException('back_over', ['sum' => Money::show((int) $terms->sum('price_paisa'))], 'back');
            }
            if ($off > PlanMoney::due($business, (string) $row->party_id)) {
                throw new PlanException('back_due', ['sum' => Money::show(PlanMoney::due($business, (string) $row->party_id))], 'off_due');
            }

            $voucher = $back + $off > 0 ? PlanMoney::out($business, 'salon_card_back', SalonPlanType::FEES, $back + $off, (string) $row->party_id, $back, $data['account_id'] ?? null, 0, trim($row->number.': '.($data['reason'] ?? '')), $userId) : null;
            SalonCardTerm::query()->withoutGlobalScope('business')->whereIn('id', $terms->modelKeys())->update(['state' => SalonCardTerm::CANCELLED, 'updated_at' => now()]);
            $row->forceFill(['state' => SalonCard::CANCELLED])->save();

            $event = new SalonPlanEvent;
            $event->forceFill([
                'business_id' => $row->business_id, 'card_id' => $row->getKey(), 'kind' => SalonPlanEvent::CANCELLED, 'day' => PlanMoney::today(), 'back_paisa' => $back + $off, 'voucher_id' => $voucher?->getKey(),
                'lines' => array_map(fn ($id) => ['id' => (string) $id], $terms->modelKeys()), 'reason' => $data['reason'] ?? null, 'created_by' => $userId,
            ])->save();
            Audit::record('service.salon.card.cancelled', $row, summary: __('salon_packages.audit.card_cancelled', ['number' => $row->number], 'bn'), business: $business);

            return $event;
        });
    }

    /** The cancelling was a mistake: the card goes on as it was. @throws PlanException card_other */
    public static function reopen(SalonPlanEvent $event): void
    {
        DB::transaction(function () use ($event) {
            $row = SalonCard::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($event->card_id);
            $event = SalonPlanEvent::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($event->getKey());

            if ($event->undone_at !== null) {
                return;
            }
            if (SalonCard::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('party_id', $row->party_id)->where('state', SalonCard::OPEN)->exists()) {
                throw new PlanException('card_other');
            }

            SalonCardTerm::query()->withoutGlobalScope('business')->whereIn('id', array_column($event->lines, 'id'))->where('state', SalonCardTerm::CANCELLED)->update(['state' => SalonCardTerm::RUNNING, 'updated_at' => now()]);
            $row->forceFill(['state' => SalonCard::OPEN])->save();
            $event->forceFill(['undone_at' => now()])->save();
            Audit::record('service.salon.card.reopened', $row, summary: __('salon_packages.audit.card_reopened', ['number' => $row->number], 'bn'), business: Business::query()->findOrFail($row->business_id));
        });
    }

    /** The voucher of a term was reversed. */
    public static function termUndone(SalonCardTerm $term): void
    {
        $card = SalonCard::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($term->card_id);
        $term->forceFill(['state' => SalonCardTerm::REVERSED])->save();

        if ($card->state === SalonCard::OPEN && ! SalonCardTerm::query()->withoutGlobalScope('business')->where('card_id', $card->getKey())->where('state', SalonCardTerm::RUNNING)->exists()) {
            $card->forceFill(['state' => SalonCard::CANCELLED])->save();
        }
    }

    /** Has a bill that stands taken something off with it? */
    public static function wasUsed(SalonCardTerm $term): bool
    {
        return SalonBill::query()->withoutGlobalScope('business')->standing()->where('card_term_id', $term->getKey())->where('card_paisa', '>', 0)->exists();
    }

    /** What cards took off the bills that stand, in a time. */
    public static function takenOff(Business $business, string $from, string $to): int
    {
        return (int) SalonBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->standing()->whereBetween('day', [$from, $to])->sum('card_paisa');
    }

    /** Terms that are not over yet. @return \Illuminate\Database\Eloquent\Collection<int, SalonCardTerm> */
    private static function ahead(SalonCard $card): \Illuminate\Database\Eloquent\Collection
    {
        return $card->terms()->where('state', SalonCardTerm::RUNNING)->where('ends_on', '>=', PlanMoney::today())->get();
    }

    /** "26000001": the year and a number that goes up; eight digits are easy to read out and to scan. */
    private static function nextNumber(string $businessId): string
    {
        $year = Carbon::now('Asia/Dhaka')->format('y');
        $last = SalonCard::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('number', 'like', $year.'%')->max('number');

        return $year.str_pad((string) (($last === null ? 0 : (int) substr((string) $last, 2)) + 1), 6, '0', STR_PAD_LEFT);
    }
}
