<?php

namespace App\Modules\EventCosts\Tests;

use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Tests\EventSetup;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\EventCosts\Support\EventCostException;
use App\Modules\EventCosts\Support\EventSums;
use App\Modules\EventTeams\Models\EventTeam;
use App\Modules\EventTeams\Support\Teams;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\Posting;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M68.04 The community centre of EventSetup with ৳1,00,000 in cash, a wedding on 28 December 2026 (yesterday, 200 guests) and 100 kilos of rice worth ৳8,000. Added by hand (batch 40). */
trait CostSetup
{
    use EventSetup;

    protected EventBooking $wedding;

    protected Item $rice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvents();
        Posting::post($this->centre, '2026-12-01', ['1010' => 100000_00, '3010' => -100000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
        $this->wedding = $this->booking(['title' => 'Wedding', 'event_on' => '2026-12-28', 'hold' => false]);
        $this->rice = $this->stocked('Rice', 100, 8000);
    }

    protected function stocked(string $name, float $qty, int $taka): Item
    {
        return ItemBook::create(['item_type' => 'goods', 'name' => $name, 'category_id' => ProductCategory::query()->where('key', 'other')->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'kg')->value('id'), 'track_stock' => true, 'buy_price' => (string) ($taka / $qty), 'sell_price' => '0', 'opening_qty' => (string) $qty, 'opening_rate' => (string) ($taka / $qty)]);
    }

    protected function hr(bool $on): void
    {
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->centre->getKey(), 'module' => 'M79'], ['enabled' => $on]);
        $this->centre = $this->centre->fresh();
        $this->freshAccess();
        CurrentBusiness::set($this->centre, Membership::query()->withoutGlobalScopes()->where('business_id', $this->centre->getKey())->where('user_id', $this->by)->first());
    }

    /** @param array<string, mixed> $more */
    protected function cost(string $kind, int $taka, array $more = [], ?EventBooking $event = null): Voucher
    {
        return Costs::write($this->centre, $event ?? $this->wedding, $more + ['kind' => $kind, 'words' => 'Something', 'paisa' => $taka * 100, 'day' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash], $this->by);
    }

    protected function team(string $name = 'Halim', string $trade = 'cook'): EventTeam
    {
        return Teams::save($this->centre, null, ['who' => $name, 'trade' => $trade, 'usual_rate' => null, 'note' => null, 'is_active' => true]);
    }

    /** @return array<string, int> kinds with a sum */
    protected function sums(?EventBooking $event = null, ?string $own = null): array
    {
        $id = (string) ($event ?? $this->wedding)->operation_id;

        return array_filter(EventSums::sums((string) $this->centre->getKey(), [$id], $own)[$id]);
    }

    protected function refuses(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (EventCostException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Nothing was refused: '.$reason);
    }

    /** Opens, and no word of these pages is missing. */
    protected function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(event_costs|event_teams|event_bookings|reports|panel|ui)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) preg_replace('/<script\b.*?<\/script>/su', '', (string) $page->getContent()), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page says nothing in Bangla (names of the hall and shift aside). */
    protected function english(string $url): void
    {
        $html = strstr((string) $this->clean($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace([$this->centre->name, 'নিচতলা', 'রাত', 'নগদ', 'বাবুর্চি', // words of the entry are kept in the language of the books
            'হাসান সাহেব', '০১২৩৪৫৬৭৮৯', '০-৯'], '', (string) preg_replace('/<(script|style|header|aside|footer)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
    }
}
