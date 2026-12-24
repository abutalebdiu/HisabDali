<?php

namespace App\Modules\CoopMembers\Tests;

use App\Models\Voucher;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CoopMembers\Models\CoopMember;
use App\Modules\CoopMembers\Models\CoopShareMove;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49.01 Admission fee and shares in the books. Added by hand (batch 30). */
class SharesTest extends TestCase
{
    use CoopSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
    }

    /** @param array<string, mixed> $more */
    private function take(int $member, array $more = []): Voucher
    {
        return Shares::take($this->coop, $this->members[$member], $more + ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'key' => (string) Str::uuid()], $this->coopUserId);
    }

    private function rules(array $more = []): void
    {
        CoopSettings::save($this->coop, $more + ['kind' => 'unregistered', 'fee_paisa' => 50_00, 'share_prices' => [['from' => '2026-01-01', 'paisa' => 100_00]]]);
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (CoopException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('coop_members.', $e->userMessage());

            return;
        }
        $this->fail('Not refused: '.$reason);
    }

    public function test_fee_and_shares_are_one_voucher_and_a_form_sent_twice_counts_once(): void
    {
        $this->rules();
        $key = (string) Str::uuid();
        $one = $this->take(1, ['fee' => 50_00, 'count' => 5, 'key' => $key]);
        $two = $this->take(1, ['fee' => 50_00, 'count' => 5, 'key' => $key]);
        $this->assertTrue($one->is($two));
        $this->assertStringStartsWith('GJ', (string) $one->number);
        $this->assertSame([10550_00, -50_00, -500_00, -500_00], [$this->coopBooks('1010'), $this->coopBooks('4977', $this->members[1]), $this->coopBooks('3060', $this->members[1]), $this->coopBooks('3060')]);
        $this->assertSame(['count' => 5, 'paisa' => 500_00, 'value' => 500_00, 'due' => 0], Shares::figures($this->members[1]));
        $this->assertSame([0, 50_00], [Shares::feeLeft($this->coop, $this->members[1]), Shares::feeLeft($this->coop, $this->members[2])]);
        $this->refused('fee_paid', fn () => $this->take(1, ['fee' => 1_00]));
        $this->refused('fee_more', fn () => $this->take(2, ['fee' => 51_00]));
        $this->refused('no_money', fn () => $this->take(2));
    }

    public function test_the_price_counts_from_its_day_and_limits_hold(): void
    {
        $this->rules(['share_prices' => [['from' => '2026-12-01', 'paisa' => 100_00], ['from' => '2026-12-20', 'paisa' => 120_00]], 'shares_least' => 2, 'shares_most' => 4]);
        $this->assertSame([null, 100_00, 120_00], [CoopSettings::sharePrice($this->coop, '2026-11-30'), CoopSettings::sharePrice($this->coop, '2026-12-19'), CoopSettings::sharePrice($this->coop, '2026-12-23')]);
        $this->refused('no_price', fn () => $this->take(1, ['count' => 2, 'day' => '2026-11-30']));
        $this->refused('least', fn () => $this->take(1, ['count' => 1]));
        $this->refused('most', fn () => $this->take(1, ['count' => 5]));
        $this->refused('paid_less', fn () => $this->take(1, ['count' => 2, 'paid' => 100_00]));
        $this->refused('paid_more', fn () => $this->take(1, ['count' => 2, 'paid' => 250_00]));
        $this->take(1, ['count' => 2, 'day' => '2026-12-10']);
        $this->take(1, ['count' => 1]);
        $this->assertSame(['count' => 3, 'paisa' => 320_00, 'value' => 320_00, 'due' => 0], Shares::figures($this->members[1]));
    }

    public function test_shares_paid_in_parts(): void
    {
        $this->rules(['share_parts' => true]);
        $this->take(1, ['count' => 3, 'paid' => 100_00]);
        $this->assertSame(200_00, Shares::figures($this->members[1])['due']);
        $this->refused('paid_more', fn () => $this->take(1, ['paid' => 201_00]));
        $this->refused('due_first', fn () => $this->hand(1, 2, 1));
        $this->take(1, ['paid' => 200_00]);
        $this->assertSame(['count' => 3, 'paisa' => 300_00, 'value' => 300_00, 'due' => 0], Shares::figures($this->members[1]));
        $this->refused('no_shares', fn () => $this->take(2, ['paid' => 10_00]));
    }

    private function hand(int $from, int $to, int $count, string $words = 'কমিটির সভা'): Voucher
    {
        return Shares::handOver($this->coop, $this->members[$from], $this->members[$to], ['day' => '2026-12-23', 'key' => (string) Str::uuid(), 'count' => $count, 'approved_on' => '2026-12-20', 'approved_words' => $words], $this->coopUserId);
    }

    public function test_shares_handed_over_move_with_their_money_and_no_cash(): void
    {
        $this->rules(['share_prices' => [['from' => '2026-01-01', 'paisa' => 33_33]]]);
        $buy = $this->take(1, ['count' => 3]);
        $cash = $this->coopBooks('1010');
        $this->refused('same_member', fn () => $this->hand(1, 1, 1));
        $this->refused('approval', fn () => $this->hand(1, 2, 1, ''));
        $this->refused('more_than_has', fn () => $this->hand(1, 2, 4));
        $hand = $this->hand(1, 2, 1);
        $this->hand(1, 2, 2);
        $this->assertSame([$cash, 0, -99_99, -99_99], [$this->coopBooks('1010'), $this->coopBooks('3060', $this->members[1]), $this->coopBooks('3060', $this->members[2]), $this->coopBooks('3060')]);
        $this->assertSame([0, 3, 3], [Shares::figures($this->members[1])['count'], Shares::figures($this->members[2])['count'], Shares::total($this->coop)]);

        // What was bought first cannot be taken back while the shares are with somebody else.
        try {
            Vouchers::reverse($buy, 'ভুল করে লেখা হয়েছিল', $this->coopUserId);
            $this->fail('A purchase behind a handover was taken back.');
        } catch (VoucherException $e) {
            $this->assertStringContainsString('আব্দুল করিম', $e->getMessage());
        }
        Vouchers::reverse($hand, 'ভুল করে লেখা হয়েছিল', $this->coopUserId);
        $this->assertSame([1, 2, 33_33, 66_66], [Shares::figures($this->members[1])['count'], Shares::figures($this->members[2])['count'], Shares::figures($this->members[1])['paisa'], Shares::figures($this->members[2])['paisa']]);
    }

    public function test_a_registered_cooperative_gives_nothing_back_others_do_with_a_yes(): void
    {
        $this->rules(['kind' => null]);
        $this->take(1, ['count' => 3]);
        $back = fn (array $more = []) => Shares::giveBack($this->coop, $this->members[1], $more + ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'key' => (string) Str::uuid(), 'count' => 2], $this->coopUserId);
        $this->refused('kind_first', fn () => $back(['yes' => true]));
        CoopSettings::save($this->coop, ['kind' => 'registered']);
        $this->refused('no_back', fn () => $back(['yes' => true]));
        CoopSettings::save($this->coop, ['kind' => 'unregistered']);
        $this->refused('back_yes', fn () => $back());
        $voucher = $back(['yes' => true]);
        $this->assertStringStartsWith('GB', (string) $voucher->number);
        $this->assertSame([10100_00, ['count' => 1, 'paisa' => 100_00, 'value' => 100_00, 'due' => 0]], [$this->coopBooks('1010'), Shares::figures($this->members[1])]);
        Vouchers::reverse($voucher, 'ভুল করে লেখা হয়েছিল', $this->coopUserId);
        $this->assertSame(3, Shares::figures($this->members[1])['count']);
    }

    public function test_shares_do_not_leave_on_a_day_before_they_came(): void
    {
        $this->rules();
        $this->take(1, ['count' => 3]);
        $form = fn (string $day) => ['day' => $day, 'account_id' => $this->coopCash, 'key' => (string) Str::uuid(), 'count' => 1, 'approved_on' => '2026-12-20', 'approved_words' => 'কমিটির সভা', 'yes' => true];
        $this->refused('not_yet', fn () => Shares::handOver($this->coop, $this->members[1], $this->members[2], $form('2026-12-22'), $this->coopUserId));
        $this->refused('not_yet', fn () => Shares::giveBack($this->coop, $this->members[1], $form('2026-12-22'), $this->coopUserId));
        $this->hand(1, 2, 1);
        $this->assertSame([2, 1], [Shares::figures($this->members[1])['count'], Shares::figures($this->members[2])['count']]);
    }

    public function test_shares_of_the_old_book_bring_no_cash(): void
    {
        $this->rules();
        $voucher = Shares::old($this->coop, $this->members[4], ['day' => '2026-12-01', 'key' => (string) Str::uuid(), 'count' => 10, 'paid' => 800_00], $this->coopUserId);
        $this->assertSame([10000_00, 800_00, -800_00], [$this->coopBooks('1010'), $this->coopBooks('3030'), $this->coopBooks('3060', $this->members[4])]);
        $this->assertSame(['count' => 10, 'paisa' => 800_00, 'value' => 800_00, 'due' => 0], Shares::figures($this->members[4]));
        $this->assertSame(CoopShareMove::OLD, CoopShareMove::query()->sole()->kind);
        $this->assertTrue($voucher->isPosted());
    }

    public function test_more_than_a_fifth_is_told_for_a_registered_one(): void
    {
        $this->rules(['kind' => 'registered']);
        foreach ([1 => 3, 2 => 2, 3 => 2, 4 => 2, 5 => 1] as $n => $count) {
            $this->take($n, ['count' => $count]);
        }
        $this->assertSame([true, false], [Shares::overFifth($this->coop, $this->members[1]), Shares::overFifth($this->coop, $this->members[2])]);
        CoopSettings::save($this->coop, ['kind' => 'unregistered']);
        $this->assertFalse(Shares::overFifth($this->coop, $this->members[1]));
    }

    public function test_the_own_data_in_the_export_and_gone_with_the_account(): void
    {
        $this->rules();
        $this->take(1, ['count' => 2]);
        Members::update($this->coop, $this->members[1], ['occupation' => 'কৃষক', 'nominee_name' => 'হাসনা বেগম'], $this->coopUserId);
        $sets = array_column(ExportSets::business($this->coop->fresh())['sets'], 'key');
        $this->assertSame([], array_values(array_diff(['coop_members', 'coop_groups', 'coop_share_moves', 'coop_statements', 'coop_people'], $sets)));
        DB::table('businesses')->where('id', $this->coop->getKey())->update(['status' => 'closed']);
        Members::forget($this->coopUserId);
        People::forget($this->coopUserId);
        $this->assertSame([0, 0, 1], [CoopMember::query()->withoutGlobalScopes()->count(), DB::table('community_people')->count(), CoopShareMove::query()->withoutGlobalScopes()->count()]);
    }
}
