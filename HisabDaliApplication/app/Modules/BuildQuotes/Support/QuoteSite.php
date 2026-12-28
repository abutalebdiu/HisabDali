<?php

namespace App\Modules\BuildQuotes\Support;

use App\Modules\BuildQuotes\Models\BuildQuote;
use App\Modules\Challans\Models\Challan;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLink;
use App\Support\Access\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M64.05 The site of a quotation goes on its bills (meta site_id, SiteCredits\Support\SiteWatcher), so that dues by site and deliveries know it. Added by hand (batch 39). */
final class QuoteSite
{
    /**
     * For QuotationInvoicer. $over: a word, when the limit of the site is
     * passed knowingly; only whoever keeps the sites may say so.
     *
     * @return array<string, string>
     */
    public static function meta(Quotation $q, mixed $over = null): array
    {
        $site = BuildQuote::query()->withoutGlobalScope('business')->where('quotation_id', $q->getKey())->with('site')->first()?->site;

        // Somebody put another customer on the quotation since: the site is not theirs.
        if ($site === null || (string) $site->party_id !== (string) $q->party_id) {
            return [];
        }

        return ['site_id' => (string) $site->getKey()] + (is_string($over) && trim($over) !== '' && Access::allows('commerce.hardware.site.manage') ? ['site_over' => mb_substr(trim($over), 0, 200)] : []);
    }

    /** May the goods of this order go on challans of its bills? Only a big order, and only while the order itself has no challan, so that nothing goes twice. */
    public static function byBills(Quotation $q, bool $lock): bool
    {
        if (! BuildQuote::query()->withoutGlobalScope('business')->where('quotation_id', $q->getKey())->exists()) {
            return false;
        }

        $lock && Quotation::query()->withoutGlobalScope('business')->whereKey($q->getKey())->lockForUpdate()->first();

        return ! DB::table('challans')->where('quotation_id', $q->getKey())->where('status', '!=', Challan::CANCELLED)->exists();
    }

    /** Does a bill of this order have a challan already? */
    public static function hasBillChallans(Quotation $q): bool
    {
        return DB::table('challans')->where('status', '!=', Challan::CANCELLED)->whereIn('sale_voucher_id', QuotationLink::query()->withoutGlobalScope('business')->where('quotation_id', $q->getKey())->where('kind', QuotationLink::INVOICE)->select('voucher_id'))->exists();
    }

    public static function lockOrder(string $saleId): void
    {
        $id = Str::isUuid($saleId) ? QuotationLink::query()->withoutGlobalScope('business')->where('voucher_id', $saleId)->where('kind', QuotationLink::INVOICE)->value('quotation_id') : null;
        $id === null || Quotation::query()->withoutGlobalScope('business')->whereKey($id)->lockForUpdate()->first();
    }
}
