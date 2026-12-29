<?php

namespace App\Modules\BookSeasons\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BookSeasons\Models\BookReturn;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M66.04 Books sent back to a publisher or supplier: written as ordinary
 * purchase returns, one for each purchase they came from, all or none. The
 * only writer of book_returns and book_return_vouchers. Whether a return
 * stands is read from its papers, so one taken back on the common page is
 * right here at once. Added by hand (batch 40).
 */
final class PublisherReturns
{
    /** Money back into an account, or left with him, off what is owed now or later. */
    public const REST = ['keep', 'money'];

    public static function query(Business $b)
    {
        return BookReturn::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    /**
     * @param  array{returned_on: string, form_key: string, note: ?string, qty: array<string, int>, late_ok: bool, over_ok: bool, rest: string, account_id: ?string}  $data  qty: item id => thousandths of the smallest unit
     */
    public static function write(Business $b, Party $party, array $data, string $userId): BookReturn
    {
        return DB::transaction(function () use ($b, $party, $data, $userId) {
            // Every voucher of a business takes this lock, so nothing is returned or sold between the count and the papers.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();

            if (($there = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $there;
            }

            $offer = ReturnOffer::of($b, $party, $data['returned_on']);
            $wanted = array_filter($data['qty'], fn (int $n) => $n > 0);
            $wanted === [] && throw new SeasonException('nothing', [], 'qty');
            $shares = $offer->share($wanted, $data['late_ok']);
            $value = (int) collect($shares)->flatten(1)->sum('value');
            ! $data['over_ok'] && $offer->over($value) && throw new SeasonException('over', [], 'over_ok');

            $row = (new BookReturn)->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'returned_on' => $data['returned_on'], 'form_key' => $data['form_key'], 'note' => $data['note'], 'created_by' => $userId]);
            $row->save();
            $purchases = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_keys($shares))->get()->keyBy(fn (Voucher $v) => (string) $v->getKey());

            foreach ($shares as $id => $parts) {
                $lines = [];

                foreach ($parts as $part) {
                    $lines[(string) $part['line']->getKey()] = ['qty_base' => Num::format($part['qty'], Num::QTY), 'store_id' => $part['store']];
                }

                $paper = PurchaseBook::purchaseReturn($b, $purchases[$id], ['voucher_date' => $data['returned_on'], 'lines' => $lines, 'reason' => (string) ($data['note'] ?: __('publisher_returns.reason', [], 'bn')), 'settle_all' => $data['rest'] === 'keep', 'refund_account_id' => $data['rest'] === 'money' ? $data['account_id'] : null], $userId);
                DB::table('book_return_vouchers')->insert(['id' => (string) Str::uuid(), 'business_id' => $b->getKey(), 'return_id' => $row->getKey(), 'voucher_id' => $paper->getKey(), 'created_at' => now(), 'updated_at' => now()]);
            }

            $row->load(['party', 'vouchers']);
            Audit::record('commerce.book_shop.return.created', $row, summary: (string) __('publisher_returns.audit.created', ['name' => $party->name], 'bn'), meta: ['papers' => $row->vouchers->pluck('number')->implode(', ')], business: $b);

            return $row;
        });
    }

    /** All papers of it that still stand are taken back, with a word. */
    public static function undo(Business $b, BookReturn $return, string $word, string $userId): void
    {
        DB::transaction(function () use ($b, $return, $word, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();
            $row = self::query($b)->with(['party', 'vouchers'])->findOrFail($return->getKey());
            $standing = $row->vouchers->filter(fn (Voucher $v) => $v->isPosted());
            $standing->isEmpty() && throw new SeasonException('undone_already');

            foreach ($standing as $voucher) {
                PurchaseBook::reverse($voucher, $word, $userId);
            }

            Audit::record('commerce.book_shop.return.undone', $row, summary: (string) __('publisher_returns.audit.undone', ['name' => $row->party?->name], 'bn'), meta: ['reason' => $word], business: $b);
        });
    }

    /** The businesses of this person are closed: words that can name somebody go, the books keep their papers. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('book_seasons')->whereIn('business_id', $closed)->update(['note' => null]);
        DB::table('book_season_lines')->whereIn('business_id', $closed)->update(['note' => null]);
        DB::table('publisher_terms')->whereIn('business_id', $closed)->update(['words' => null]);
        DB::table('book_returns')->whereIn('business_id', $closed)->update(['note' => null]);
    }
}
