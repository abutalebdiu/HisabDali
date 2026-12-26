<?php

namespace App\Modules\CompanyDues\Tests;

use App\Modules\CompanyDues\Models\CompanyTarget;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\CompanyDues\Support\Bonuses;
use App\Modules\CompanyDues\Support\Targets;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Tests\ShopSetup;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M60.03 Targets of a company: reached so far out of the vouchers, in money, kilos and bags. Added by hand (batch 36). */
class CompanyTargetsTest extends TestCase
{
    use RefreshDatabase;
    use ShopSetup;

    private CompanyTerm $of;

    private ?FeedGood $feed = null;

    /** @param array<string, mixed> $data */
    private function target(array $data = []): CompanyTarget
    {
        $this->of ??= $this->company();

        return Targets::add($this->business, $this->of, $data + ['form_key' => (string) Str::uuid(), 'from_on' => '2026-12-01', 'to_on' => '2026-12-31', 'measure' => 'bags', 'target' => '20'], (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    private function send(array $data): TestResponse
    {
        return $this->from(route('panel.company_dues.targets.create', $this->of->party_id))->post(route('panel.company_dues.targets.store', $this->of->party_id), $data + ['form_key' => (string) Str::uuid(), 'span' => 'month', 'measure' => 'bags', 'target' => '১০০']);
    }

    public function test_reached_in_money_kilos_and_bags_less_what_went_back(): void
    {
        $this->of = $this->company();
        $party = (string) $this->of->party_id;
        $feed = $this->goods();
        $drug = $this->goods('কৃমির ওষুধ', ['kind' => 'medicine'], ['base_unit_id' => $this->unit('piece'), 'pack_unit_id' => null, 'pack_factor' => null]);
        $money = $this->target(['measure' => 'money', 'target' => '100000', 'reward_percent' => '2.5']);
        $kg = $this->target(['measure' => 'kg', 'target' => '2000', 'reward_rate' => '0.50']);
        $bags = $this->target(['measure' => 'bags', 'target' => '20']);
        $see = function () use ($money, $kg, $bags): array {
            $f = Targets::figures($this->business, collect([$money, $kg, $bags]));

            return [$f[$money->id]['reached'], $f[$kg->id]['reached'], $f[$bags->id]['reached']];
        };
        $this->assertSame([0, 0, 0], $see());

        $before = $this->buy($party, $feed, '2026-11-30', '50', '3000'); // the day before: not of it
        $this->buy($party, $feed, '2026-12-01', '5', '3000', [], ['discount' => '500']); // 14,500
        $loose = $this->buy($party, $feed, '2026-12-05', '125', '60', ['unit_id' => $this->unit('kg')]); // 7,500, two bags and a half
        $this->buy($party, $drug, '2026-12-06', '10', '35', ['unit_id' => $this->unit('piece')]); // 350, no kilos
        $this->assertSame([2235000, 375000, 7500], $see());

        // Given back in these days, also of a purchase of before.
        $back = $this->giveBack($before, '2026-12-10', '2');
        $this->assertSame([1635000, 275000, 5500], $see());
        $this->assertSame([1, 1], [count(Targets::reached($this->business, $kg)['uncounted']), count(Targets::reached($this->business, $bags)['uncounted'])]);
        Vouchers::reverse($back, 'ফেরত দেওয়া হয়নি আসলে', (string) $this->user->id);
        PurchaseBook::reverse($loose, 'এটা অন্য কোম্পানির ছিল', (string) $this->user->id);
        $this->assertSame([1485000, 250000, 5000], $see());

        // Ten days are left with today: 85,150 more is 8,515 a day; 15 bags are one and a half a day.
        $m = Targets::reached($this->business, $money);
        $b = Targets::reached($this->business, $bags);
        $this->assertSame([14, 10, 8515000, 851500, 'running', 37125], [$m['percent'], $m['days'], $m['left'], $m['a_day'], $m['state'], $m['maybe']]);
        $this->assertSame([25, 15000, 1500, null], [$b['percent'], $b['left'], $b['a_day'], $b['maybe']]);
        $this->assertSame(12500, Targets::reached($this->business, $kg)['maybe'], '250 kilos at 50 paisa.');

        $this->clean($this->get(route('panel.company_dues.show', $party)))->assertSee('দিনে গড়ে ১.৫ বস্তা')->assertSee('কৃমির ওষুধ')->assertSee('হতে পারে');
        $this->clean($this->get(route('panel.company_dues.index')))->assertSee('৫ বস্তা')->assertSee('১৪%');
        $this->clockAt('2027-01-02 09:00');
        $m = Targets::reached($this->business, $money);
        $this->assertSame(['over', 0, 0], [$m['state'], $m['days'], $m['a_day']]);
    }

    public function test_more_back_than_bought_and_a_target_that_is_full(): void
    {
        $target = $this->target(['target' => '4']);
        $party = (string) $this->of->party_id;
        $before = $this->buy($party, $this->goods(), '2026-11-30', '10', '3000');
        $this->giveBack($before, '2026-12-02', '3');
        $f = Targets::reached($this->business, $target);
        $this->assertSame([-3000, 0, 7000, null], [$f['reached'], $f['percent'], $f['left'], $f['maybe']]);
        $this->clean($this->get(route('panel.company_dues.show', $party)))->assertSee('−৩ বস্তা');
        $this->buy($party, FeedGood::query()->with('item')->first(), '2026-12-22', '9', '3000');
        $f = Targets::reached($this->business, $target);
        $this->assertSame([6000, 150, 0, 0], [$f['reached'], $f['percent'], $f['left'], $f['a_day']]);
        $this->get(route('panel.company_dues.show', $party))->assertSee('টার্গেট পূরণ হয়েছে');
    }

    public function test_the_form_one_tap_own_days_and_refusals(): void
    {
        $this->of = $this->company();
        $party = (string) $this->of->party_id;
        $this->clean($this->get(route('panel.company_dues.targets.create', $party)))->assertSee('এই মাস');
        $key = (string) Str::uuid();
        $this->send(['form_key' => $key, 'reward_percent' => '২'])->assertSessionHasNoErrors()->assertRedirect(route('panel.company_dues.show', $party));
        $this->send(['form_key' => $key])->assertSessionHasNoErrors();
        $t = CompanyTarget::query()->sole();
        $this->assertSame(['2026-12-01', '2026-12-31', 100000, '2.00'], [$t->from_on->toDateString(), $t->to_on->toDateString(), $t->target_amount, $t->reward_percent]);
        $this->assertSame([['2026-10-01', '2026-12-31'], ['2026-01-01', '2026-12-31'], ['2027-01-01', '2027-01-31']], array_values(array_map(fn ($k) => Targets::spans()[$k], ['quarter', 'year', 'next_month'])));

        $this->send(['span' => 'own'])->assertSessionHasErrors(['from_on', 'to_on']);
        $this->send(['span' => 'own', 'from_on' => '২০২৬-১২-১০', 'to_on' => '2026-12-01'])->assertSessionHasErrors('to_on');
        $this->send(['span' => 'own', 'from_on' => '2026-01-01', 'to_on' => '2028-01-01'])->assertSessionHasErrors('to_on');
        $this->send(['target' => '0'])->assertSessionHasErrors('target');
        $this->send(['measure' => 'money', 'target' => '5000', 'reward_rate' => '2'])->assertSessionHasErrors('reward_rate');
        $this->send(['reward_rate' => '2', 'reward_percent' => '2'])->assertSessionHasErrors('reward_rate');
        $this->send(['span' => ['x'], 'target' => ['1'], 'from_on' => ['y']])->assertSessionHasErrors(['span', 'target']);
        $this->get(route('panel.company_dues.targets.create', $party))->assertOk();

        $this->clean($this->get(route('panel.company_dues.targets.edit', [$party, $t])))->assertSee('১০০');
        $this->put(route('panel.company_dues.targets.update', [$party, $t]), ['span' => 'own', 'from_on' => '2026-12-05', 'to_on' => '2026-12-20', 'measure' => 'kg', 'target' => '12.5', 'reward_rate' => '1.25'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-05', 'kg', 12500, null, 125], [($t = $t->fresh())->from_on->toDateString(), $t->measure, $t->target_amount, $t->reward_percent, $t->reward_rate_paisa]);
        $this->withSession(['locale' => 'en'])->english(route('panel.company_dues.targets.edit', [$this->company('Green Vet')->party_id, $this->otherTarget()]));
    }

    private function otherTarget(): string
    {
        $company = CompanyTerm::query()->with('party')->get()->first(fn (CompanyTerm $c) => $c->party->name === 'Green Vet');

        return (string) Targets::add($this->business, $company, ['form_key' => (string) Str::uuid(), 'from_on' => '2026-12-01', 'to_on' => '2026-12-31', 'measure' => 'money', 'target' => '5000'], (string) $this->user->id)->id;
    }

    public function test_vat_inside_the_price_is_not_counted_as_goods(): void
    {
        $target = $this->target(['measure' => 'money', 'target' => '20000', 'reward_percent' => '10']);
        $rate = VatRate::create(['name' => 'সাধারণ ১৫%', 'kind' => 'standard', 'percent' => 15, 'active' => true]);

        // 11,500 with 1,500 of VAT inside; then 10,000 with VAT on top; a tenth of the first goes back.
        foreach ([[true, '1150', 1000000], [false, '1000', 2000000]] as [$inside, $price, $sum]) {
            $this->business->forceFill(['settings' => array_replace((array) $this->business->settings, ['vat' => ['enabled' => true, 'registration' => 'registered', 'prices_include_vat' => $inside, 'purchase_vat' => true, 'default_rate_id' => (string) $rate->id]])])->save();
            $bought[] = $this->buy((string) $this->of->party_id, $this->feed ??= $this->goods(), '2026-12-02', '10', $price);
            $this->assertSame([$sum, intdiv($sum, 10)], [($f = Targets::reached($this->business, $target))['reached'], $f['maybe']]);
        }

        $this->giveBack($bought[0], '2026-12-05', '1');
        $this->assertSame(1900000, Targets::reached($this->business, $target)['reached']);
    }

    public function test_commission_is_tied_to_a_target_and_holds_it(): void
    {
        $target = $this->target();
        $party = (string) $this->of->party_id;
        $this->buy($party, $this->goods(), '2026-12-02', '20', '3000');
        $this->post(route('panel.company_dues.bonuses.store', $party), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'against' => '1200', 'company_target_id' => $target->id])->assertSessionHasNoErrors();
        $this->assertSame([(string) $target->id => 120000], Bonuses::ofTargets($this->business, [(string) $target->id]));
        $this->assertSame(20000, Targets::reached($this->business, $target)['reached'], 'A commission is no purchase.');
        $this->clean($this->get(route('panel.company_dues.show', $party)))->assertSee('এই টার্গেটে কমিশন পেয়েছেন ৳১,২০০')->assertDontSee('হতে পারে');
        $this->delete(route('panel.company_dues.targets.destroy', [$party, $target]))->assertSessionHas('error');
        $this->assertSame(1, CompanyTarget::query()->count());
        Vouchers::reverse(Bonuses::of($this->business, $party)[0]['voucher'], 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame([], Bonuses::ofTargets($this->business, [(string) $target->id]));
        $this->delete(route('panel.company_dues.targets.destroy', [$party, $target]))->assertSessionHasNoErrors()->assertRedirect(route('panel.company_dues.show', $party));
        $this->assertSame(0, CompanyTarget::query()->count());

        // The target of another company is not taken.
        $other = $this->company('সবুজ ভেট');
        $theirs = Targets::add($this->business, $other, ['form_key' => (string) Str::uuid(), 'from_on' => '2026-12-01', 'to_on' => '2026-12-31', 'measure' => 'money', 'target' => '5000'], (string) $this->user->id);
        $this->post(route('panel.company_dues.bonuses.store', $party), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'against' => '5', 'company_target_id' => $theirs->id])->assertSessionHasErrors('company_target_id');
        $this->get(route('panel.company_dues.targets.edit', [$party, $theirs]))->assertNotFound();
    }
}
