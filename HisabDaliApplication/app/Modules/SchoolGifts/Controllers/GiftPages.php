<?php

namespace App\Modules\SchoolGifts\Controllers;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\MosqueDonations\Support\DonationException;
use App\Modules\SchoolGifts\Support\GiftList;
use App\Modules\SchoolGifts\Support\Gifts;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M73.05 What the pages of gifts to a school share: the business, the list of givers, and a refusal in words at its box or as a yes to tick. Added by hand (batch 43). */
trait GiftPages
{
    /** A question that only needs a yes: reason => the box to tick. */
    private const ASK = ['mobile_other' => 'same', 'same_name' => 'again', 'zakat_fund' => 'zakat_yes'];

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    private static function mobiles(): bool
    {
        return Access::allows('core.party.party.view');
    }

    /** The search word of a list. */
    private static function words(Request $request): string
    {
        return mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
    }

    /** The paper that was asked for. */
    private static function paper(Request $request): string
    {
        return in_array($request->query('paper'), GiftList::PAPERS, true) ? (string) $request->query('paper') : GiftList::PAPERS[0];
    }

    /** What the part "who gives" of a form needs (partial mosque_donations::partials.who). @return array<string, mixed> */
    private static function givers(Request $request): array
    {
        $asked = $request->query('party');
        $party = (string) old('party_id', is_string($asked) ? $asked : '');
        $words = self::words($request);
        $givers = Gifts::givers(self::business(), $words, self::mobiles(), $party === '' ? null : $party);

        // One hit is the one that was looked for.
        return ['givers' => $givers, 'party' => $party === '' && $words !== '' && count($givers) === 1 ? (string) array_key_first($givers) : $party, 'words' => $words];
    }

    /** @param Closure(): RedirectResponse $do @param array<string, string> $boxes a refusal's box => the box of this form */
    private function trying(Closure $do, array $boxes = []): RedirectResponse
    {
        try {
            return $do();
        } catch (CommunityException|DonationException|VoucherException|PostingException $e) {
            [$at, $words] = match (true) {
                $e instanceof VoucherException => [$e->field() ?? 'form', (string) Vouchers::message($e)],
                $e instanceof PostingException => ['form', (string) Vouchers::message($e)],
                // Whose number it is, only for whoever may see people in M10.
                $e instanceof CommunityException && $e->reason === 'mobile_other' && ! self::mobiles() => [$e->field, (string) __('community_people.errors.mobile_hidden')],
                default => [$e->field, $e->userMessage()],
            };

            return back()->withInput()->withErrors([$boxes[$at] ?? $at => $words])->with('ask', self::ASK[$e->reason ?? ''] ?? null)->with('error', $words);
        }
    }
}
