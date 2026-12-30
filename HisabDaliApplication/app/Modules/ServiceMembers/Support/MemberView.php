<?php

namespace App\Modules\ServiceMembers\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Support\BillFigures;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\ProviderCard;

/** M81.16 What pages of services say about members: the one line on a provider's card, the line about HisabDali's fee, and the way to the page of membership. Asked once a page, however many cards it has. Added by hand (batch 48). */
final class MemberView
{
    /** The page is about work for this office (null: for the person): its membership counts then. */
    public static function forOffice(?string $officeId): void
    {
        request()->attributes->set('service_members.office', $officeId);
        request()->attributes->remove('service_members.viewer');
    }

    /** The membership that counts for whoever looks, or null. */
    public static function viewer(): ?ServiceMembership
    {
        $keep = request()->attributes;
        $keep->has('service_members.viewer') || $keep->set('service_members.viewer', Members::of(request()->user(), $keep->get('service_members.office')));

        return $keep->get('service_members.viewer');
    }

    public static function selling(): bool
    {
        $keep = request()->attributes;
        $keep->has('service_members.selling') || $keep->set('service_members.selling', MemberSettings::selling());

        return (bool) $keep->get('service_members.selling');
    }

    /** Members::mark() for the forms where a buyer picks a provider. */
    public static function mark(Provider $provider): string
    {
        return Members::mark(Members::percent(self::viewer(), $provider));
    }

    /** "সদস্যদের জন্য মজুরিতে ৫% ছাড়", for a member with the sum where the price is known; null when there is nothing to say. */
    public static function onCard(ProviderCard $card): ?string
    {
        $bp = (int) $card->provider->member_bp;

        if ($bp < 1) {
            return null;
        }

        if (Members::percent(self::viewer(), $card->provider) > 0) {
            $known = ! $card->offer->item->isQuoted() && ! $card->from && $card->estimate !== null;

            return (string) __('service_members.card.'.($known ? 'yours_sum' : 'yours'), ['percent' => BillFigures::percent($bp), 'amount' => Money::show(Members::off((int) $card->estimate, $bp))]);
        }

        return self::selling() && MemberSettings::get('provider_off') ? (string) __('service_members.card.members', ['percent' => BillFigures::percent($bp)]) : null;
    }

    /** The line about HisabDali's fee on the booking form: a member with that benefit has none. */
    public static function fee(?string $line): ?string
    {
        return $line !== null && self::viewer()?->no_fee ? (string) __('service_members.fee_off', ['fee' => Money::show(MemberSettings::feePaisa())]) : $line;
    }

    /** Is there a reason to show the way to /account/service_membership: it is sold, or this person has or had one. */
    public static function link(): bool
    {
        $user = request()->user();

        return self::selling() || ($user !== null && ServiceMembership::query()->where('user_id', $user->getKey())->exists());
    }
}
