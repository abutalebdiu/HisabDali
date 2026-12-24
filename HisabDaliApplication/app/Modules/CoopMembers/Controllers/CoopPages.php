<?php

namespace App\Modules\CoopMembers\Controllers;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What the pages of an association (M49.01, M49.04) share. Added by hand (batch 30). */
trait CoopPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Somebody who is or was a member; anybody else is not found here. */
    private static function member(Party $party): Party
    {
        return Members::find(self::business(), (string) $party->getKey()) ?? abort(404);
    }

    /** May the page show mobiles? */
    private static function mobiles(): bool
    {
        return Access::allows('core.party.party.view');
    }

    /** May something be taken back here, and does the business not keep that for its owner? */
    private static function mayUndo(): bool
    {
        return Access::allows('community.association.share.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }

    /** The word searched for. */
    private static function words(Request $request): string
    {
        return mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
    }

    /** "01711000461" as people write it, only for whoever may see people in M10. */
    private static function mobileOf(Party $party): string
    {
        return self::mobiles() ? PeopleList::mobile($party->mobile) : '';
    }

    /** Back with the words of a refusal at the field; a yes that is needed comes back as a box to tick. @param Closure(): mixed $do */
    private function trying(Closure $do, ?string $back = null): mixed
    {
        try {
            return $do();
        } catch (CoopException|CommunityException $e) {
            $ask = ['mobile_other' => 'same', 'same_name' => 'again', 'back_yes' => 'yes'][$e->reason] ?? null;
            // Whose number it is, only for whoever may see people in M10.
            $text = in_array($e->reason, ['mobile_other', 'mobile_used'], true) && ! self::mobiles() ? (string) __('community_people.errors.mobile_hidden') : $e->userMessage();

            return self::home($back)->withInput()->withErrors([$e->field => $text])->with('ask', $ask)->with('error', in_array($e->field, ['coop', 'community', 'party_id', 'end'], true) ? $text : null);
        } catch (PostingException|VoucherException $e) {
            return self::home($back)->withInput()->with('error', (string) Vouchers::message($e));
        }
    }

    private static function home(?string $back): RedirectResponse
    {
        return $back === null ? back() : redirect()->to($back);
    }
}
