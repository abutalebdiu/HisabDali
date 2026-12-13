<?php

namespace App\Modules\AccountHeads\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Modules\AccountHeads\Models\ActivityType;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\OwnAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M04.04 Income and expense headings of a business (panel).
 * AC-M04.04-01 (own heading gets the next code), AC-M04.04-02 (required
 * heading cannot be hidden), MSG-M04.04-03 and -04.
 * Written by hand in batch 2; not run yet (no vendor/ in the build box).
 */
class HeadsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->business = $this->signInOwner('farm')['business'];
        BusinessBooks::setUp($this->business);
    }

    public function test_list_shows_standard_headings_and_searches(): void
    {
        $this->get(route('panel.heads.index'))->assertOk()->assertSee('সার')->assertSee('মজুরি');
        $this->get(route('panel.heads.index', ['type' => 'income']))->assertOk()->assertSee('ফসল বিক্রি');
        $this->get(route('panel.heads.index', ['q' => '৫১১০']))->assertOk()->assertSee('সার');
    }

    public function test_an_own_heading_gets_the_next_code(): void
    {
        $this->post(route('panel.heads.store'), ['account_type' => 'expense', 'name_bn' => 'পাহারাদার খরচ'])
            ->assertRedirect(route('panel.heads.index', ['type' => 'expense']));
        $this->post(route('panel.heads.store'), ['account_type' => 'expense', 'name_bn' => 'ড্রোন স্প্রে'])->assertRedirect();
        $this->post(route('panel.heads.store'), ['account_type' => 'income', 'name_bn' => 'খড় বিক্রি'])->assertRedirect();

        $this->assertSame('5300', Account::query()->where('name_bn', 'পাহারাদার খরচ')->value('code'));
        $this->assertSame('5301', Account::query()->where('name_bn', 'ড্রোন স্প্রে')->value('code'));
        $this->assertSame('4100', Account::query()->where('name_bn', 'খড় বিক্রি')->value('code'));
    }

    public function test_a_duplicate_name_is_refused(): void
    {
        $this->from(route('panel.heads.create'))
            ->post(route('panel.heads.store'), ['account_type' => 'expense', 'name_bn' => 'সার'])
            ->assertSessionHasErrors(['name_bn' => __('heads.name_exists')]);
    }

    public function test_a_full_range_is_refused(): void
    {
        config(['hisabdali.ledger.custom_ranges.expense' => [5300, 5300]]);

        $this->post(route('panel.heads.store'), ['account_type' => 'expense', 'name_bn' => 'প্রথম']);
        $this->from(route('panel.heads.create'))
            ->post(route('panel.heads.store'), ['account_type' => 'expense', 'name_bn' => 'দ্বিতীয়'])
            ->assertSessionHasErrors(['account_type' => __('heads.range_full')]);
    }

    public function test_standard_headings_hide_and_required_ones_are_locked(): void
    {
        $seed = Account::query()->where('code', '5100')->firstOrFail();
        $wages = Account::query()->where('code', '5140')->firstOrFail();

        $this->post(route('panel.heads.hide', $seed))->assertSessionHas('success');
        $this->assertTrue($seed->fresh()->is_hidden);
        $this->assertArrayNotHasKey($seed->id, Account::options('expense'));

        $this->post(route('panel.heads.show_again', $seed));
        $this->assertFalse($seed->fresh()->is_hidden);

        $this->post(route('panel.heads.hide', $wages))->assertSessionHas('error', __('heads.locked'));
        $this->assertFalse($wages->fresh()->is_hidden);

        $this->put(route('panel.heads.update', $seed), ['name_bn' => 'বীজ'])->assertSessionHas('error', __('heads.standard_locked'));
    }

    public function test_own_headings_rename_archive_and_restore(): void
    {
        $own = OwnAccounts::create($this->business, 'expense', 'পাহারাদার খরচ');

        $this->put(route('panel.heads.update', $own), ['name_bn' => 'নৈশপ্রহরী'])->assertSessionHas('success');
        $this->assertSame('নৈশপ্রহরী', $own->fresh()->name_bn);

        $this->post(route('panel.heads.archive', $own))->assertSessionHas('success');
        $this->assertSame(Account::ARCHIVED, $own->fresh()->status);

        $this->post(route('panel.heads.restore', $own))->assertSessionHas('success');
        $this->assertSame(Account::ACTIVE, $own->fresh()->status);
    }

    public function test_activity_types_follow_enabled_modules(): void
    {
        ActivityType::create(['key' => 'irrigation', 'name_bn' => 'সেচ', 'name_en' => 'Irrigation', 'module' => 'M06', 'plannable' => true, 'sort' => 10]);
        ActivityType::create(['key' => 'zz_other_module', 'name_bn' => 'অন্য মডিউলের কাজ', 'name_en' => 'Other', 'module' => 'M99', 'sort' => 20]);

        $modules = $this->business->enabledModules();
        $page = $this->get(route('panel.heads.index'))->assertOk();

        if (in_array('M06', $modules, true)) {
            $page->assertSee('সেচ');
        }
        $page->assertDontSee('অন্য মডিউলের কাজ');
    }

    public function test_data_entry_may_add_but_not_change_headings(): void
    {
        $own = OwnAccounts::create($this->business, 'expense', 'পাহারাদার খরচ');
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.heads.index'))->assertOk();
        $this->post(route('panel.heads.store'), ['account_type' => 'expense', 'name_bn' => 'চা খরচ'])->assertRedirect();
        $this->post(route('panel.heads.archive', $own))->assertForbidden();
    }
}
