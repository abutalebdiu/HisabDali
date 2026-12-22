<?php

namespace App\Modules\Classifieds\Tests;

use App\Models\Setting;
use App\Modules\AdBoosts\Models\AdPrice;
use App\Modules\Classifieds\Support\AdSettingGroups;
use App\Modules\Classifieds\Support\AdSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.14 The page of all settings of ads: every value in one group, saved group by group, back to the start on a second press, nothing sold without a price, and only by a super admin. Added by hand (batch 20). */
class AdSettingsPageTest extends TestCase
{
    use AdTestSetup, RefreshDatabase;

    /** The form of one group as it stands. @param array<string, mixed> $over @return array<string, mixed> */
    private function group(string $group, array $over = []): array
    {
        $now = array_intersect_key(AdSettings::all(), array_flip(AdSettingGroups::keys($group)));

        return $over + ['group' => $group] + array_filter($now, fn ($v, $k) => ! in_array($k, AdSettings::SWITCHES, true) || $v, ARRAY_FILTER_USE_BOTH);
    }

    public function test_every_value_stands_once_on_the_page_and_has_words(): void
    {
        $keys = AdSettingGroups::keys(null);
        $this->assertSame(count($keys), count(array_unique($keys)));
        $this->assertEqualsCanonicalizing(array_keys(array_diff_key(AdSettings::defaults(), ['rules_version' => 1, 'rules_on' => 1])), $keys);
        $this->signInAdmin(['super']);

        foreach (['bn', 'en'] as $locale) {
            $page = $this->withSession(['locale' => $locale])->get('/admin/settings/ads')->assertOk();
            foreach ($keys as $key) {
                $this->assertTrue(trans()->has('classifieds.settings.fields.'.$key, $locale, false), $locale.' '.$key);
                $page->assertSee('name="'.$key.'"', false);
            }
            foreach (array_keys(AdSettingGroups::ALL) as $group) {
                $page->assertSee(__('classifieds.settings.groups.'.$group.'.title', [], $locale))->assertSee('id="'.$group.'"', false);
            }
        }
        $this->get('/admin/ads/settings')->assertRedirect('/admin/settings/ads');
    }

    public function test_one_group_is_saved_and_the_others_stay(): void
    {
        AdSettings::fake(null);
        $this->signInAdmin(['super']);
        $this->put(route('admin.ads.settings.save'), $this->group('contact', ['numbers_per_day' => '১৫']))->assertSessionHasNoErrors()->assertRedirect(route('admin.ads.settings').'#contact');
        $start = AdSettings::defaults();
        $this->assertSame([15, (int) $start['life_days'], (int) $start['open'], (int) $start['renew_on']], array_map(intval(...), [AdSettings::get('numbers_per_day'), AdSettings::get('life_days'), AdSettings::get('open'), AdSettings::get('renew_on')]));
        // A switch without its tick is off, in its own group only.
        $form = $this->group('contact');
        unset($form['chat_on']);
        $this->put(route('admin.ads.settings.save'), $form)->assertSessionHasNoErrors();
        $this->assertFalse((bool) AdSettings::get('chat_on'));
        $this->assertTrue((bool) AdSettings::get('open'));
        $this->put(route('admin.ads.settings.save'), $this->group('days', ['renew_days' => '0']))->assertSessionHasErrors('renew_days');
        $this->put(route('admin.ads.settings.save'), $this->group('days', ['group' => 'nothing']))->assertSessionHasErrors('group');

        // Back to the start: asked once more, then only this group.
        $this->put(route('admin.ads.settings.save'), $this->group('photos', ['max_photos' => '6']))->assertSessionHasNoErrors();
        $this->get(route('admin.ads.settings', ['reset' => 'contact']))->assertOk()->assertSee(__('classifieds.settings.reset_yes'));
        $this->assertSame(15, (int) AdSettings::get('numbers_per_day'));
        $this->delete(route('admin.ads.settings.reset', 'contact'))->assertSessionHasNoErrors();
        $this->assertSame([(int) $start['numbers_per_day'], 6], [(int) AdSettings::get('numbers_per_day'), (int) AdSettings::get('max_photos')]);
        $this->delete('/admin/settings/ads/nothing')->assertNotFound();
        $this->assertGreaterThanOrEqual(3, DB::table('audit_logs')->where('event', 'platform.ad.settings.updated')->count());
    }

    public function test_nothing_is_sold_without_a_price(): void
    {
        AdSettings::fake(null);
        $this->signInAdmin(['super']);
        foreach (AdSettings::SELLING as $feature) {
            $this->assertFalse((bool) AdSettings::defaults()[$feature.'_on']);
        }
        $this->put(route('admin.ads.settings.save'), $this->group('sell', ['top_on' => '1']))->assertSessionHasErrors('top_on');
        $price = AdPrice::create(['feature' => 'top', 'days' => 7, 'price_paisa' => 15000, 'district' => 'dhaka', 'is_active' => true]);
        $this->put(route('admin.ads.settings.save'), $this->group('sell', ['top_on' => '1']))->assertSessionHasErrors('top_on');
        $price->update(['district' => null, 'is_active' => false]);
        $this->put(route('admin.ads.settings.save'), $this->group('sell', ['top_on' => '1']))->assertSessionHasErrors('top_on');
        $price->update(['is_active' => true]);
        $this->put(route('admin.ads.settings.save'), $this->group('sell', ['top_on' => '1']))->assertSessionHasNoErrors();
        $this->assertTrue((bool) AdSettings::get('top_on'));
        $this->get(route('admin.ads.settings'))->assertOk()->assertSee('১৫০');
    }

    public function test_only_a_super_admin_changes_them(): void
    {
        AdSettings::fake(null);
        foreach (['support', 'content', 'operations'] as $role) {
            $this->signInAdmin([$role]);
            $this->get(route('admin.ads.settings'))->assertOk()->assertDontSee(route('admin.ads.settings', ['reset' => 'days']));
            $this->put(route('admin.ads.settings.save'), $this->group('days'))->assertForbidden();
            $this->delete(route('admin.ads.settings.reset', 'days'))->assertForbidden();
        }
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ads.settings'))->assertForbidden();
        $this->assertSame(0, Setting::query()->whereKey(AdSettings::KEY)->count());
        $this->signedOut();
        auth('admin')->logout();
        $this->get(route('admin.ads.settings'))->assertRedirect();
    }
}
