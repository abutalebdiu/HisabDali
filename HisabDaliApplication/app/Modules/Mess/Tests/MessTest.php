<?php

namespace App\Modules\Mess\Tests;

use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessRoles;
use App\Modules\Mess\Support\MessSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M54 What every part of a mess asks. Added by hand (batch 33). */
class MessTest extends TestCase
{
    use MessSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
    }

    public function test_who_was_here_and_on_which_seat(): void
    {
        $late = $this->messMember('হাসান', '2026-12-20');
        $gone = $this->messMember('জামাল', '2026-11-01', null, null, '2026-12-05');
        $this->assertCount(6, Mess::here($this->mess, '2026-12-01', '2026-12-31'));
        $this->assertCount(5, Mess::here($this->mess, '2026-12-24'));
        $this->assertSame([31, 12, 5], [Mess::daysHere($this->mate['karim'], '2026-12-01', '2026-12-31'), Mess::daysHere($late, '2026-12-01', '2026-12-31'), Mess::daysHere($gone, '2026-12-01', '2026-12-31')]);
        $seats = Mess::seats($this->mess, '2026-12-01', '2026-12-31');
        $this->assertSame(['rent_paisa' => 3000_00, 'days' => 31], array_intersect_key($seats[$this->mate['rafiq']->getKey()][0], ['rent_paisa' => 1, 'days' => 1]));
        $this->assertArrayNotHasKey($late->getKey(), $seats);
        $this->asRafiq();
        $this->assertTrue($this->mate['rafiq']->is(Mess::mine()));
    }

    public function test_a_sum_is_divided_to_the_last_paisa(): void
    {
        $this->assertSame(['a' => 3334, 'b' => 3333, 'c' => 3333], Mess::divide(10000, ['a' => 1, 'b' => 1, 'c' => 1]));
        $this->assertSame(-10000, array_sum(Mess::divide(-10000, ['a' => 3, 'b' => 7, 'c' => 11])));
        $this->assertSame([], Mess::divide(10000, ['a' => 0]));
        $this->assertSame(['b' => 500], Mess::divide(500, ['a' => 0, 'b' => 4]));
        // Large sums with large weights stay exact.
        $this->assertSame(99999999999, array_sum(Mess::divide(99999999999, ['a' => 987654321, 'b' => 123456789, 'c' => 55555])));
    }

    public function test_settings_keep_only_known_keys_and_roles_are_made_once(): void
    {
        MessSettings::save($this->mess, ['own_until' => 22, 'nonsense' => 1]);
        $this->assertSame(22, MessSettings::of($this->mess->refresh())['own_until']);
        $this->assertArrayNotHasKey('nonsense', $this->mess->settings['mess']);
        $this->assertTrue(MessRoles::role($this->mess, MessRoles::MEMBER)->is(MessRoles::role($this->mess, MessRoles::MEMBER)));
        $keys = MessRoles::keys(MessRoles::MANAGER);
        $this->assertContains('home.mess.account.manage', $keys);
        $this->assertSame([], array_values(array_filter($keys, fn ($k) => str_starts_with($k, 'core.business.') || str_ends_with($k, 'privacy.manage'))));
    }

    /** The plan promises hidden words and no AI for this part too. */
    public function test_words_of_a_mess_are_hidden_and_ai_is_off(): void
    {
        $voucher = \App\Modules\IncomeExpense\Support\CategoryVouchers::record($this->mess, 'expense', ['voucher_date' => '2026-12-24', 'notes' => 'করিমের ওষুধ', 'lines' => [['account_id' => $this->messAccount('5130'), 'amount_paisa' => 500_00]],
            'payments' => [['account_id' => $this->messAccount('1010'), 'amount_paisa' => 500_00]]], $this->messUserId);
        $this->assertStringStartsWith('hw1:', (string) \Illuminate\Support\Facades\DB::table('vouchers')->where('id', $voucher->getKey())->value('notes'));
        $this->assertSame('করিমের ওষুধ', $voucher->refresh()->notes);
        $this->assertFalse(\App\Modules\Home\Support\HomeAi::allowed($this->mess));
        $this->get(route('panel.home_privacy.edit'))->assertOk();
        $this->put(route('panel.home_privacy.update'), ['on' => '1'])->assertSessionHas('success');
        $this->assertTrue(\App\Modules\Home\Support\HomeAi::allowed($this->mess->refresh()));
        $this->asRafiq();
        $this->get(route('panel.home_privacy.edit'))->assertForbidden();
    }
}
