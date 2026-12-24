<?php

namespace App\Modules\ClubGifts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** M51.02 The list of what was given, and the words on a receipt. Added by hand (batch 31). */
final class GiftList
{
    /** Newest first, by kind, project, and by name or number of the receipt; Bangla digits too. */
    public static function query(Business $business, string $kind = '', string $words = '', ?string $project = null): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';
        $latin = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($words)), '%_\\').'%';

        return Gifts::rows($business)->select('club_gifts.*')->join('vouchers as v', 'v.id', '=', 'club_gifts.voucher_id')->leftJoin('parties as p', 'p.id', '=', 'v.party_id')
            ->when($kind !== '', fn (Builder $q) => $q->where('club_gifts.kind', $kind))->when($project !== null, fn (Builder $q) => $q->where('v.operation_id', $project))
            ->when($words !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereRaw('lower(p.name) like ?', [$like])->orWhereRaw('lower(p.village) like ?', [$like])->orWhereRaw('lower(v.number) like ?', [$latin])))
            ->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->orderByDesc('club_gifts.id')->with(['voucher.party', 'voucher.lines']);
    }

    /** Who gave, as he wants it on the paper: the name, or "একজন দাতা". */
    public static function giver(ClubGift $gift, ?string $lang = null): string
    {
        return $gift->hide_name || $gift->voucher->party === null ? (string) __('club_gifts.a_donor', [], $lang) : (string) $gift->voucher->party->name;
    }

    /** A thank-you to copy into a message; the software sends nothing. */
    public static function thanks(Business $business, ClubGift $gift): ?string
    {
        if (! $gift->counts()) {
            return null;
        }

        $v = $gift->voucher;

        return (string) __($gift->hide_name ? 'club_gifts.thanks_nameless' : 'club_gifts.thanks', ['club' => (string) $business->name, 'name' => self::giver($gift), 'day' => Fmt::date($v->voucher_date->toDateString()), 'kind' => $gift->kindLabel(), 'sum' => Money::show((int) $v->total_paisa), 'number' => (string) $v->number]);
    }

    public static function projectName(?string $id): ?string
    {
        return $id === null ? null : DB::table('community_works')->where('id', $id)->value('name');
    }

    /** Where the money came into. */
    public static function account(Voucher $voucher): string
    {
        return (string) $voucher->lines->first()?->account?->label();
    }
}
