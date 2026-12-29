<?php

namespace App\Modules\SchoolGifts\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Ledger\Support\Money;
use App\Modules\SchoolGifts\Models\SchoolGift;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;

/** M73.05 The list of what was given, and the words on a receipt. Added by hand (batch 43). */
final class GiftList
{
    public const PER_PAGE = 50;

    public const PAPERS = ['a5', 'thermal80'];

    /** Newest first, by kind, and by name or number of the receipt; Bangla digits too. */
    public static function query(Business $business, string $kind = '', string $words = ''): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';
        $latin = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($words)), '%_\\').'%';

        return Gifts::rows($business)->select('school_gifts.*')->join('vouchers as v', 'v.id', '=', 'school_gifts.voucher_id')->leftJoin('parties as p', 'p.id', '=', 'v.party_id')
            ->when($kind !== '', fn (Builder $q) => $q->where('school_gifts.kind', $kind))
            ->when($words !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereRaw('lower(p.name) like ?', [$like])->orWhereRaw('lower(p.village) like ?', [$like])->orWhereRaw('lower(v.number) like ?', [$latin])))
            ->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->orderByDesc('school_gifts.id')->with(['voucher.party', 'voucher.lines']);
    }

    /** Who gave, as he wants it on the paper: the name, or "একজন দাতা". */
    public static function giver(SchoolGift $gift, ?string $lang = null): string
    {
        return $gift->hide_name || $gift->voucher->party === null ? (string) __('school_gifts.a_donor', [], $lang) : (string) $gift->voucher->party->name;
    }

    /** A thank-you to copy into a message; the software sends nothing. */
    public static function thanks(Business $business, SchoolGift $gift): ?string
    {
        if (! $gift->counts()) {
            return null;
        }

        $v = $gift->voucher;

        return (string) __($gift->hide_name ? 'school_gifts.thanks_nameless' : 'school_gifts.thanks', ['school' => (string) $business->name, 'name' => self::giver($gift), 'day' => Fmt::date($v->voucher_date->toDateString()), 'kind' => $gift->kindLabel(), 'sum' => Money::show((int) $v->total_paisa), 'number' => Display::digits((string) $v->number)]);
    }

    public static function today(): string
    {
        return CommunitySettings::today();
    }
}
