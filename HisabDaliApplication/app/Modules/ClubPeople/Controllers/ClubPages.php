<?php

namespace App\Modules\ClubPeople\Controllers;

use App\Models\Business;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\RegularDues\Support\DuesException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M51 What the pages of a club share: the business, the search words, and a refusal in words at its box or as a yes to tick. Added by hand (batch 31). */
trait ClubPages
{
    /** A question that only needs a yes: reason => the box to tick. */
    private const ASK = ['mobile_other' => 'same', 'same_name' => 'again'];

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

    /** A value of the address, only when it is one of these. @param list<string> $of */
    private static function oneOf(Request $request, string $key, array $of, string $else = ''): string
    {
        return in_array($request->query($key), $of, true) ? (string) $request->query($key) : $else;
    }

    /** @param Closure(): RedirectResponse $do @param array<string, string> $boxes a refusal's box => the box of this form */
    private function trying(Closure $do, array $boxes = []): RedirectResponse
    {
        try {
            return $do();
        } catch (ClubException|CommunityException|DuesException|VoucherException|PostingException $e) {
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
