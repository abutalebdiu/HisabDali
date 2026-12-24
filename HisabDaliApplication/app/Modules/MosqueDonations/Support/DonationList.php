<?php

namespace App\Modules\MosqueDonations\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** M48.02 The list of gifts, and the words on a receipt. Added by hand (batch 30). */
final class DonationList
{
    /** Newest first, by kind and by name, number of the receipt or name of the box; Bangla digits too. */
    public static function query(Business $business, string $kind = '', string $words = ''): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';
        $latin = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($words)), '%_\\').'%';

        return Donations::rows($business)->select('mosque_donations.*')->join('vouchers as v', 'v.id', '=', 'mosque_donations.voucher_id')->leftJoin('parties as p', 'p.id', '=', 'v.party_id')
            ->when($kind !== '', fn (Builder $q) => $q->where('mosque_donations.kind', $kind))
            ->when($words !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereRaw('lower(p.name) like ?', [$like])->orWhereRaw('lower(p.village) like ?', [$like])->orWhereRaw('lower(mosque_donations.box) like ?', [$like])->orWhereRaw('lower(v.number) like ?', [$latin])))
            ->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->orderByDesc('mosque_donations.id')->with(['voucher.party', 'voucher.lines']);
    }

    /** Who gave, as he wants it on the paper: the name, or "একজন দাতা". */
    public static function giver(MosqueDonation $donation, ?string $lang = null): string
    {
        return $donation->hide_name || $donation->voucher->party === null ? (string) __('mosque_donations.a_donor', [], $lang) : (string) $donation->voucher->party->name;
    }

    /** A thank-you to copy into a message; the software sends nothing. */
    public static function thanks(Business $business, MosqueDonation $donation): ?string
    {
        if ($donation->kind === MosqueDonation::BOX || ! $donation->counts()) {
            return null;
        }

        $v = $donation->voucher;

        return (string) __($donation->hide_name ? 'mosque_donations.thanks_nameless' : 'mosque_donations.thanks', ['mosque' => (string) $business->name, 'name' => self::giver($donation), 'day' => Fmt::date($v->voucher_date->toDateString()), 'kind' => $donation->kindLabel(), 'sum' => Money::show((int) $v->total_paisa), 'number' => (string) $v->number]);
    }

    public static function projectName(?string $id): ?string
    {
        return $id === null ? null : (DB::table('mosque_projects')->where('id', $id)->value('name') ?? null);
    }

    /** Where the money came into. */
    public static function account(Voucher $voucher): string
    {
        return (string) $voucher->lines->first()?->account?->label();
    }
}
