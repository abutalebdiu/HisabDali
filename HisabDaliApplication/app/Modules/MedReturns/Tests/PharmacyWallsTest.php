<?php

namespace App\Modules\MedReturns\Tests;

use App\Models\Business;
use App\Modules\MedGoods\Support\Medicines;
use App\Modules\MedReturns\Models\MedReturn;
use App\Modules\MedReturns\Support\Returns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M83 The wall between two pharmacies: an id of the other one, in the address or in any field of a form, opens nothing, writes nothing and is kept nowhere. Added by hand (batch 46). */
class PharmacyWallsTest extends TestCase
{
    use PharmacySetup;
    use RefreshDatabase;

    public function test_no_id_of_another_pharmacy_goes_through(): void
    {
        $me = (string) $this->user->id;
        $company = (string) $this->company('Sample Pharma')->party_id;
        $tab = $this->medicine('Sampletab 500', ['company_party_id' => $company]);
        $this->buy($company, $tab, '2026-06-01', '7', '33.33', 'B1', '2026-12-10');
        $store = $this->store();
        $cash = $this->account('1010');
        $lot = (string) $this->lot('B1')->id;
        $row = ['on' => '1', 'lot_id' => $lot, 'store_id' => $store, 'qty' => '5', 'unit_id' => $this->unit('piece'), 'why' => 'over'];
        $paper = Returns::give($this->business, ['form_key' => (string) Str::uuid(), 'party_id' => $company, 'given_on' => '2026-12-20', 'rows' => [$row]], $me);
        $answer = Returns::answer($this->business, $paper, ['form_key' => (string) Str::uuid(), 'answered_on' => '2026-12-22', 'rows' => [(string) $paper->lines()->value('id') => ['how' => 'back', 'qty' => '2', 'unit_id' => $this->unit('piece')]]], $me);
        $line = (string) $paper->lines()->value('id');
        $item = (string) $tab->id;
        $there = $this->business;
        $before = $this->rowsOf($there);

        // The other pharmacy with goods and a paper of its own.
        [$other, $b] = $this->owner('pharmacy');
        $this->business = $b;
        $this->user = $other;
        $this->pharmacyOn($b);
        $mine = (string) $this->company('My Pharma')->party_id;
        $myTab = $this->medicine('Mytab 500');
        $this->buy($mine, $myTab, '2026-06-01', '7', '10', 'M1', '2026-12-10');
        $myRow = ['on' => '1', 'lot_id' => (string) $this->lot('M1')->id, 'store_id' => $this->store(), 'qty' => '5', 'unit_id' => $this->unit('piece'), 'why' => 'over'];
        $myPaper = Returns::give($b, ['form_key' => (string) Str::uuid(), 'party_id' => $mine, 'given_on' => '2026-12-20', 'rows' => [$myRow]], (string) $other->id);
        $myLine = (string) $myPaper->lines()->value('id');
        $moved = (string) DB::table('stock_movements')->where('business_id', $b->id)->count();
        $key = fn () => ['form_key' => (string) Str::uuid()];
        $med = ['brand' => 'Mytab', 'kind' => 'medicine', 'keep_cool' => '0', 'pack_ok' => '1', 'sale_unit' => 'piece', 'buy_per' => 'piece', 'opening_unit' => 'piece'];

        foreach (['med_goods.show' => $item, 'med_goods.edit' => $item, 'med_returns.show' => $paper->id, 'med_returns.paper' => $paper->id, 'med_returns.answer' => $paper->id, 'expiry_watch.away' => $lot, 'company_dues.show' => $company, 'company_dues.edit' => $company, 'company_dues.targets.create' => $company, 'company_dues.bonuses.create' => $company] as $route => $id) {
            $this->assertSame(404, $this->get(route('panel.'.$route, $id))->status(), $route);
        }
        foreach ([['put', 'med_goods.update', $item, $med], ['delete', 'med_goods.destroy', $item, []], ['post', 'med_returns.answer.store', $paper->id, $key() + ['answered_on' => '2026-12-22', 'all' => 'money']],
            ['post', 'med_returns.answer.undo', [$paper->id, $answer->id], ['reason' => 'Not mine at all']], ['post', 'med_returns.answer.undo', [$myPaper->id, $answer->id], ['reason' => 'Not mine at all']], ['post', 'med_returns.undo', $paper->id, ['reason' => 'Not mine at all']],
            ['put', 'company_dues.update', $company, ['pays_in_days' => '1']], ['delete', 'company_dues.destroy', $company, []]] as [$verb, $route, $id, $data]) {
            $this->assertSame(404, $this->{$verb}(route('panel.'.$route, $id), $data)->status(), $route);
        }

        $give = fn (array $r, string $party) => $key() + ['party_id' => $party, 'given_on' => '2026-12-20', 'rows' => [$r]];
        foreach ([['expiry_watch.away.store', $lot, $key() + ['store_id' => $store, 'qty' => '1', 'unit_id' => $this->unit('piece'), 'reason' => 'Out of date']], ['med_goods.adopt.store', [], ['item_id' => $item] + $med], ['med_goods.store', [], ['brand' => 'New', 'company_party_id' => $company] + $med],
            ['med_returns.store', [], $give($row, $mine)], ['med_returns.store', [], $give($myRow, $company)], ['med_returns.store', [], $give(['store_id' => $store] + $myRow, $mine)], ['med_returns.store', [], $give(['unit_id' => (string) Str::uuid()] + $myRow, $mine)],
            ['med_returns.answer.store', $myPaper->id, $key() + ['answered_on' => '2026-12-22', 'rows' => [$line => ['how' => 'back', 'qty' => '1', 'unit_id' => $this->unit('piece')]]]],
            ['med_returns.answer.store', $myPaper->id, $key() + ['answered_on' => '2026-12-22', 'cash' => '10', 'account_id' => $cash, 'rows' => [$myLine => ['how' => 'money', 'qty' => '5', 'unit_id' => $this->unit('piece')]]]],
            ['company_dues.store', [], ['party_id' => $company, 'pays_in_days' => '5']], ['company_dues.bonuses.store', $mine, $key() + ['done_on' => '2026-12-22', 'cash' => '10', 'account_id' => $cash]]] as [$route, $id, $data]) {
            $this->assertLessThan(500, $this->post(route('panel.'.$route, $id), $data)->status(), $route);
        }
        foreach (['med_goods.create' => ['like' => $item], 'med_goods.index' => ['company' => $company], 'med_goods.search' => ['q' => 'Sampletab'], 'med_goods.adopt' => ['item' => $item], 'med_returns.create' => ['lot' => $lot, 'party' => $company], 'med_returns.index' => ['party' => $company], 'med_report.index' => ['party' => $company]] as $route => $query) {
            $page = $this->get(route('panel.'.$route, $query));
            $this->assertLessThan(500, $page->status(), $route);
            $this->assertDoesNotMatchRegularExpression('/>[^<]*(Sampletab 500|Sample Pharma)/', (string) $page->getContent(), $route);
        }

        $this->assertSame($before, $this->rowsOf($there), 'something of the other pharmacy has changed');
        $here = json_encode($this->rowsOf($b), JSON_UNESCAPED_UNICODE);

        foreach (compact('item', 'company', 'store', 'cash', 'lot', 'line') + ['paper' => $paper->id, 'answer' => $answer->id] as $what => $id) {
            $at = strpos($here, (string) $id);
            $this->assertFalse($at, $what.' of the other pharmacy is kept here: '.($at === false ? '' : mb_strcut($here, max(0, $at - 200), 300)));
        }
        $this->assertSame(1, MedReturn::query()->count());
        $this->assertSame($moved, (string) DB::table('stock_movements')->where('business_id', $b->id)->count());
    }

    public function test_names_with_code_in_them_and_prices_paid_on_the_pages(): void
    {
        $me = (string) $this->user->id;
        $bad = fn (string $n) => '<script>'.$n.'</script>"\'`';
        $company = (string) $this->company($bad('firm'))->party_id;
        $med = Medicines::create($this->business, ['brand' => $bad('brand'), 'generic' => $bad('generic'), 'strength' => $bad('mg'), 'form' => 'tablet', 'kind' => 'medicine', 'shelf' => $bad('shelf'), 'note' => $bad('note'), 'company_party_id' => $company, 'strip_pieces' => '10', 'sell_piece' => '2'], null, $me);
        Medicines::create($this->business, ['brand' => $bad('second'), 'generic' => $bad('generic'), 'form' => 'tablet', 'kind' => 'medicine', 'strip_pieces' => '10', 'sell_piece' => '3'], null, $me);
        $this->buy($company, $med->item, '2026-06-01', '7', '7.77', 'B1', '2026-12-10');
        $lot = $this->lot('B1');
        $paper = Returns::give($this->business, ['form_key' => (string) Str::uuid(), 'party_id' => $company, 'given_on' => '2026-12-20', 'given_to' => $bad('man'), 'note' => $bad('words'), 'rows' => [['lot_id' => (string) $lot->id, 'store_id' => $this->store(), 'qty' => '10', 'unit_id' => $this->unit('piece'), 'why' => 'over']]], $me);
        $pages = ['med_goods.index' => [], 'med_goods.show' => $med->item_id, 'med_goods.edit' => $med->item_id, 'med_goods.create' => ['like' => $med->item_id], 'med_goods.search' => ['q' => 'generic'], 'med_goods.many' => [], 'med_goods.adopt' => [], 'med_returns.index' => [], 'med_returns.create' => ['lot' => $lot->id], 'med_returns.show' => $paper->id, 'med_returns.paper' => $paper->id, 'med_returns.answer' => $paper->id,
            'med_report.index' => [], 'company_dues.index' => [], 'company_dues.show' => $company, 'expiry_watch.index' => ['tab' => 'over'], 'pos.index' => [], 'home' => []];
        $seen = '';

        foreach ($pages as $name => $with) {
            $html = (string) $this->followingRedirects()->get(route('panel.'.$name, $with))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/<script>(firm|brand|generic|mg|shelf|note|second|lot|man|words)/', $html, $name);
            $this->assertDoesNotMatchRegularExpression('/\b(?:x-[a-z]+|@[a-z.]+|:[a-z]+)="[^"]*&lt;script/', $html, $name);
            $seen .= $html;
        }
        foreach (['firm', 'brand', 'generic', 'mg', 'shelf', 'second', 'man'] as $n) {
            $this->assertMatchesRegularExpression('/(&lt;|\\\\u003C)script(&gt;|\\\\u003E)'.$n.'/', $seen, $n.' is on none of the pages');
        }

        // Who may only see the goods or the papers reads no price paid (7.77 a strip) and no profit.
        $this->only(['core.inventory.item.view', 'core.inventory.lot.view', 'commerce.pharmacy.return.view']);

        foreach ($pages as $name => $with) {
            $page = $this->get(route('panel.'.$name, $with));
            $open = in_array($name, ['med_goods.index', 'med_goods.show', 'med_goods.search', 'med_returns.index', 'med_returns.show', 'med_returns.paper', 'expiry_watch.index', 'home'], true);
            $this->assertSame($open, $page->status() === 200, $name.' '.$page->status());
            $this->assertDoesNotMatchRegularExpression('/(৭\.৭৭|7\.77|৫৪\.৩৯|৪৬\.৬২)/u', strip_tags((string) $page->getContent()), $name);
        }
    }

    /** All that is written of a shop, table by table. @return array<string, list<string>> */
    private function rowsOf(Business $b): array
    {
        $out = [];

        foreach (DB::select("select table_name from information_schema.columns where column_name = 'business_id' and table_schema = 'public' order by table_name") as $t) {
            $out[$t->table_name] = DB::table($t->table_name.' as t')->where('business_id', $b->id)->selectRaw('t::text as words')->pluck('words')->sort()->values()->all();
        }

        return array_filter($out);
    }
}
