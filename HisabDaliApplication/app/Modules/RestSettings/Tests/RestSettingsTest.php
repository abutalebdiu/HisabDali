<?php

namespace App\Modules\RestSettings\Tests;

use App\Models\Voucher;
use App\Modules\RestBills\Tests\BillSetup;
use App\Modules\RestSettings\Support\RestSettings;
use App\Modules\Vat\Models\VatItemRate;
use App\Modules\Vat\Models\VatRate;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M82.05 VAT and service charge are the owner's own answers, and VAT is the one of M13.18. Added by hand (batch 46). */
class RestSettingsTest extends TestCase
{
    use BillSetup;

    /** @param array<string, mixed> $form */
    private function send(array $form): TestResponse
    {
        return $this->from(route('panel.rest_settings.edit'))->put(route('panel.rest_settings.update'), $form);
    }

    public function test_nothing_is_proposed_and_nothing_is_charged_at_the_start(): void
    {
        $html = (string) $this->whole($this->get(route('panel.rest_settings.edit')))->getContent();
        $this->assertSame(0, preg_match('/type="radio"[^>]*\schecked/', $html));
        $this->assertSame(0, preg_match('/name="(percent|service_fixed|service_percent|bin)"\s+value="[^"]+"/', $html));
        $this->assertFalse(RestSettings::answered($this->business));
        $this->assertFalse(VatBook::enabled($this->business));
        $this->assertSame([null, false, false], [RestSettings::serviceText('none', 0), RestSettings::open($this->business, 'table'), RestSettings::vat($this->business)['on']]);
    }

    public function test_he_answers_in_bangla_digits_and_the_common_vat_settings_say_the_same(): void
    {
        $this->send(['vat' => 'yes', 'percent' => '৭.৫', 'inside' => 'no', 'registered' => '1', 'bin' => '১২৩৪৫৬৭৮৯-০১০১', 'service_kind' => 'percent', 'service_percent' => '১০', 'service_on' => ['table', 'delivery'], 'service_vat' => 'no'])->assertSessionHasNoErrors()->assertRedirect(route('panel.rest_settings.edit'));
        $b = $this->business->refresh();
        $this->assertSame(['percent', 1000, ['table', 'delivery'], false, true], [($own = RestSettings::of($b))['service_kind'], $own['service_figure'], $own['service_on'], $own['service_vat'], $own['asked']]);
        $this->assertSame([true, 'registered', false, '1234567890101'], [($vat = VatSettings::own($b))['enabled'], $vat['registration'], $vat['prices_include_vat'], VatSettings::bin($b)]);
        $this->assertSame('7.50', VatBook::defaultRate($b)->percent);
        // His rate and the one of 0% for the charge; none of the usual list.
        $this->assertSame(['VAT ৭.৫%', 'সার্ভিস চার্জে VAT নেই'], VatRate::query()->orderByDesc('percent')->pluck('name')->all());
        $this->assertSame([$own['service_item_id']], VatItemRate::query()->pluck('item_id')->all());
        $this->get(route('panel.vat.settings'))->assertOk()->assertSee('1234567890101');
        $html = (string) $this->whole($this->get(route('panel.rest_settings.edit')))->getContent();
        $this->assertSame(4, preg_match_all('/type="radio"[^>]*\schecked/', $html));

        // Saved again as it is: nothing new.
        $count = fn () => [VatRate::query()->count(), DB::table('audit_logs')->count()];
        $was = $count();
        $form = ['vat' => 'yes', 'percent' => '7.5', 'inside' => 'no', 'registered' => '1', 'bin' => '1234567890101', 'service_kind' => 'percent', 'service_percent' => '10', 'service_on' => ['table', 'delivery'], 'service_vat' => 'no'];
        $this->send($form)->assertSessionHasNoErrors();
        $this->assertSame($was, $count());

        // Another percent, and off again: the rate and the BIN stay for later.
        $this->send(['percent' => '5'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('5.00', VatBook::defaultRate($this->business->refresh())->percent);
        $this->send(['vat' => 'no', 'service_kind' => 'none'])->assertSessionHasNoErrors();
        $b = $this->business->refresh();
        $this->assertSame([false, '1234567890101', 'none', true], [VatBook::enabled($b), VatSettings::bin($b), RestSettings::of($b)['service_kind'], RestSettings::answered($b)]);
        $this->assertGreaterThan(0, DB::table('audit_logs')->where('event', 'service.restaurant.settings')->count());
    }

    public function test_what_changes_on_the_page_of_vat_shows_here_and_the_other_vat_choices_stay(): void
    {
        $this->business->refresh()->forceFill(['settings' => ['vat' => ['purchase_vat' => false, 'signer_name' => 'Rahim']] + (array) $this->business->settings])->save();
        $this->vat('5', true);
        $own = VatSettings::own($this->business->refresh());
        $this->assertSame([false, 'Rahim', true, true], [$own['purchase_vat'], $own['signer_name'], $own['prices_include_vat'], $own['enabled']]);
        $this->put(route('panel.vat.settings_update'), ['enabled' => '0', 'registration' => 'registered', 'bin' => '123456789', 'default_rate_id' => $own['default_rate_id']])->assertSessionHasNoErrors();
        $this->assertFalse(RestSettings::vat($this->business->refresh())['on']);
        // The rate list of the common page was not filled either.
        $this->assertSame(1, VatRate::query()->count());
    }

    public function test_what_is_missing_is_asked_for(): void
    {
        $this->send([])->assertSessionHasErrors(['vat', 'service_kind']);
        $this->send(['vat' => 'yes', 'service_kind' => 'fixed'])->assertSessionHasErrors(['percent', 'inside', 'registered', 'bin', 'service_fixed', 'service_on', 'service_vat']);
        $yes = ['vat' => 'yes', 'percent' => '5', 'inside' => 'yes', 'registered' => '1', 'bin' => '123456789', 'service_kind' => 'percent', 'service_percent' => '10', 'service_on' => ['table'], 'service_vat' => 'yes'];
        $this->send(['percent' => '0'] + $yes)->assertSessionHasErrors('percent');
        $this->send(['percent' => '100.01'] + $yes)->assertSessionHasErrors('percent');
        $this->send(['service_percent' => '0'] + $yes)->assertSessionHasErrors('service_percent');
        $this->send(['service_percent' => '101'] + $yes)->assertSessionHasErrors('service_percent');
        $this->send(['service_percent' => ['1'], 'bin' => ['2'], 'service_on' => 'table'] + $yes)->assertSessionHasErrors(['service_percent', 'bin', 'service_on']);
        $this->send(['bin' => '12'] + $yes)->assertSessionHasErrors('bin');
        $this->send(['service_on' => ['roof']] + $yes)->assertSessionHasErrors('service_on.0');
        $this->send(array_diff_key($yes, ['registered' => 1]))->assertSessionHasErrors('registered');
        $this->assertFalse(RestSettings::answered($this->business->refresh()));
        $this->assertSame([0, 0], [VatRate::query()->count(), Voucher::query()->where('voucher_type', 'sale')->count()]);
        $this->whole($this->get(route('panel.rest_settings.edit')));
    }

    public function test_the_first_page_asks_it_as_a_first_step(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertSee('VAT ও সার্ভিস চার্জ লাগে কি না ঠিক করুন')->assertSee(route('panel.rest_settings.edit'), false)->assertSee(route('panel.rest_orders.create', ['kind' => 'parcel']), false);
    }
}
