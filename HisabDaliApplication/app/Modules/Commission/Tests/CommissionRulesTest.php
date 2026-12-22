<?php

namespace App\Modules\Commission\Tests;

use App\Models\ProductCategory;
use App\Modules\Commission\Models\CommissionRule;
use App\Modules\Commission\Support\CommissionRules;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M18.02 Which percent counts, the order keeping it, and the admin's pages. Added by hand (batch 14). */
class CommissionRulesTest extends TestCase
{
    use CommissionTestSetup;
    use RefreshDatabase;

    /** @return array{0: ProductCategory, 1: ProductCategory} a category and one inside it */
    private function family(): array
    {
        $child = ProductCategory::query()->whereNotNull('parent_id')->with('parent')->first();

        if ($child === null) {
            $child = ProductCategory::query()->where('key', 'other')->firstOrFail()->replicate();
            $child->forceFill(['key' => 'other-inside', 'parent_id' => ProductCategory::query()->where('key', 'other')->value('id')])->save();
        }

        return [$child->parent, $child];
    }

    public function test_the_most_exact_rule_wins_and_only_on_its_days(): void
    {
        [$parent, $child] = $this->family();
        $of = fn (?ProductCategory $c) => CommissionRules::percentFor($this->business, $c === null ? null : (string) $c->id);
        $this->assertSame(0, $of($child));

        $this->rule('2');
        $this->assertSame([200, 200], [$of(null), $of($child)]);
        $this->rule('3.25', ['scope' => 'category', 'category_id' => (string) $parent->id]);
        $this->assertSame([200, 325, 325], [$of(null), $of($parent), $of($child)]);
        $this->rule('4', ['scope' => 'category', 'category_id' => (string) $child->id]);
        $this->assertSame([325, 400], [$of($parent), $of($child)]);
        $own = $this->rule('0', ['scope' => 'seller', 'business_id' => (string) $this->business->id]);
        $this->assertSame([0, 0], [$of(null), $of($child)]);

        // Over yesterday: the others count again; one that starts tomorrow does not count yet.
        $own->forceFill(['ends_on' => now('Asia/Dhaka')->subDay()->toDateString()])->save();
        $this->rule('9', ['scope' => 'seller', 'business_id' => (string) $this->business->id, 'starts_on' => now('Asia/Dhaka')->addDay()->toDateString()]);
        $this->assertSame([200, 400], [$of(null), $of($child)]);

        // Off: nothing at all.
        CommissionSettings::fake(['enabled' => false]);
        $this->assertSame(0, $of($child));
    }

    public function test_an_order_keeps_the_percent_of_the_day_it_was_placed(): void
    {
        $rule = $this->rule('2');
        $order = $this->order();
        $this->assertSame(200, (int) $order->lines->sole()->commission_bp);
        CommissionRules::save($rule, ['percent' => '5'] + $rule->only(['scope', 'category_id', 'business_id', 'note']) + ['starts_on' => $rule->starts_on->toDateString(), 'ends_on' => null], null);
        $this->assertSame(500, (int) $this->order()->lines->sole()->commission_bp);
        $this->assertSame(200, (int) $order->lines()->sole()->commission_bp);

        CommissionSettings::fake(['enabled' => false]);
        $this->assertSame(0, (int) $this->order()->lines->sole()->commission_bp);
        SellerOrders::accept($this->business, $order, $this->ownerId);
        $this->assertSame(0, $this->balance());
    }

    public function test_the_admin_adds_changes_and_deletes_a_rule(): void
    {
        $this->asAdmin();
        $today = now('Asia/Dhaka')->toDateString();
        $form = ['scope' => 'all', 'percent' => '২.৫', 'starts_on' => $today, 'note' => 'শুরুর হার'];
        $this->get(route('admin.commission_rules.create'))->assertOk();
        $this->post(route('admin.commission_rules.store'), $form)->assertSessionHasNoErrors();
        $rule = CommissionRule::query()->sole();
        $this->assertSame(['all', '2.50', null, null], [$rule->scope, $rule->percent, $rule->category_id, $rule->business_id]);

        // The same place on the same days, a missing category, an unknown seller, a percent over 100.
        $this->post(route('admin.commission_rules.store'), $form)->assertSessionHasErrors('starts_on');
        $this->post(route('admin.commission_rules.store'), ['scope' => 'category'] + $form)->assertSessionHasErrors('category_id');
        $this->post(route('admin.commission_rules.store'), ['scope' => 'seller', 'seller_number' => 'SL-26-99999'] + $form)->assertSessionHasErrors('seller_number');
        $this->post(route('admin.commission_rules.store'), ['percent' => '১০১'] + $form)->assertSessionHasErrors('percent');

        // The seller by number, in Bangla digits and small letters; a category given by mistake is not kept.
        $bangla = strtr(strtolower($this->number()), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
        $category = (string) ProductCategory::query()->value('id');
        $this->post(route('admin.commission_rules.store'), ['scope' => 'seller', 'seller_number' => $bangla, 'category_id' => $category, 'percent' => '1'] + $form)->assertSessionHasNoErrors();
        $own = CommissionRule::query()->where('scope', 'seller')->sole();
        $this->assertSame([(string) $this->business->id, null], [(string) $own->business_id, $own->category_id]);

        $this->get(route('admin.commission_rules.index', ['try' => $category]))->assertOk()->assertSee($this->business->name)->assertSee('২.৫%');
        $this->get(route('admin.commission_rules.show', $own))->assertOk()->assertSee($this->number());
        $this->get(route('admin.commission_rules.edit', $own))->assertOk()->assertSee($this->number());
        $this->put(route('admin.commission_rules.update', $rule), ['percent' => '3', 'ends_on' => $today] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['3.00', $today], [$rule->refresh()->percent, $rule->ends_on->toDateString()]);
        $this->delete(route('admin.commission_rules.destroy', $own))->assertRedirect(route('admin.commission_rules.index'));
        $this->assertSame(1, CommissionRule::query()->count());
    }

    public function test_the_settings_start_off_and_are_changed_with_a_reason(): void
    {
        CommissionSettings::fake(null);
        $this->assertSame([false, '0', '0', 2000, 80, 7], array_map(CommissionSettings::get(...), ['enabled', 'vat_percent', 'tax_percent', 'due_limit', 'warn_percent', 'pay_days']));
        $this->asAdmin(['finance']);
        $form = ['enabled' => '1', 'vat_percent' => '০', 'tax_percent' => '১', 'due_limit' => '৩,০০০', 'warn_percent' => '৭৫', 'limit_days' => '০', 'pay_days' => '১০', 'change_reason' => 'চালু করছি'];
        $this->get(route('admin.commission_settings.edit'))->assertOk()->assertSee(__('commission_settings.save'));
        $this->put(route('admin.commission_settings.update'), ['change_reason' => ''] + $form)->assertSessionHasErrors('change_reason');
        // VAT needs HisabDali's BIN first.
        $this->put(route('admin.commission_settings.update'), ['vat_percent' => '15'] + $form)->assertSessionHasErrors('vat_percent');
        $this->put(route('admin.commission_settings.update'), $form)->assertSessionHasNoErrors();
        CommissionSettings::fake(null);
        $this->assertSame([true, 300000, 100, 75, 0, 10], [CommissionSettings::enabled(), CommissionSettings::limitPaisa(), CommissionSettings::bp('tax_percent'), CommissionSettings::get('warn_percent'), CommissionSettings::get('limit_days'), CommissionSettings::get('pay_days')]);
        // On, but no rule yet: the page says so.
        $this->get(route('admin.commission_settings.edit'))->assertOk()->assertSee(__('commission_settings.no_rule'));
    }

    public function test_who_may_see_and_change(): void
    {
        $rule = $this->rule('2');
        $this->asAdmin(['operations']);
        $this->get(route('admin.commission_rules.index'))->assertOk()->assertDontSee(route('admin.commission_rules.create'));
        $this->get(route('admin.commission_rules.edit', $rule))->assertForbidden();
        $this->get(route('admin.commission_settings.edit'))->assertOk()->assertDontSee(__('commission_settings.save').'</button>', false);
        $this->put(route('admin.commission_settings.update'), [])->assertForbidden();
        $this->asAdmin(['verification']);
        $this->get(route('admin.commission_rules.index'))->assertForbidden();
    }
}
