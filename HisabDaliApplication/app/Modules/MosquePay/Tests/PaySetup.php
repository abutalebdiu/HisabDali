<?php

namespace App\Modules\MosquePay\Tests;

use App\Models\Account;
use App\Modules\CommunityPeople\Tests\MosqueSetup;
use App\Modules\Ledger\Support\Posting;
use App\Modules\MosquePay\Models\MosquePayRun;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Support\PayException;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M48.03 The mosque of CommunityPeople\Tests\MosqueSetup with ৳50,000 in cash, an imam (৳12,000) and a khadem (৳6,000); names invented. Added by hand (batch 30). */
trait PaySetup
{
    use MosqueSetup;

    protected MosqueStaff $imam;

    protected MosqueStaff $khadem;

    protected string $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMosque();
        $this->cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->mosque->getKey())->where('code', '1010')->value('id');
        Posting::post($this->mosque, '2026-10-01', ['1010' => 50000_00, '3010' => -50000_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'start');
        $this->imam = $this->somebody('মাওলানা আব্দুল হক', 'imam', 12000);
        $this->khadem = $this->somebody('জয়নাল আবেদীন', 'khadem', 6000);
    }

    /** @param array<string, mixed> $more */
    protected function somebody(string $name, string $post, int $taka, array $more = []): MosqueStaff
    {
        return Staff::add($this->mosque, $more + ['name' => $name, 'post' => $post, 'from' => '2025-01-01', 'monthly' => $taka * 100, 'rate_from' => '2025-01-01'], $this->mosqueUserId);
    }

    /** Writes a month for these, with the pay the page would show. @param array<string, array<string, mixed>> $more staff id => add, less, words @return Collection<int, \App\Modules\MosquePay\Models\MosqueWage> */
    protected function wrote(string $month, array $staff, array $more = [], array $form = []): Collection
    {
        $rows = [];

        foreach ($staff as $s) {
            $id = (string) $s->getKey();
            $rows[$id] = ($more[$id] ?? []) + ['seen' => (int) Wages::reckon($s->load('rates'), $month)['pay']];
        }

        return Wages::write($this->mosque, $month, $rows, $form + ['day' => $month === '2026-12' ? '2026-12-23' : $month.'-28', 'key' => (string) Str::uuid()], $this->mosqueUserId);
    }

    /** @param array<string, int> $taka staff id => taka @param array<string, mixed> $form */
    protected function gave(array $taka, array $form = []): MosquePayRun
    {
        return Pays::pay($this->mosque, array_map(fn (int $t) => $t * 100, $taka), $form + ['account_id' => $this->cash, 'day' => '2026-12-22', 'key' => (string) Str::uuid()], $this->mosqueUserId);
    }

    protected function hr(bool $on): void
    {
        \App\Models\BusinessModule::query()->updateOrCreate(['business_id' => $this->mosque->getKey(), 'module' => 'M79'], ['enabled' => $on]);
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $this->freshAccess();
    }

    /** debit - credit of an account code in paisa. */
    protected function books(string $code, ?string $partyId = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->mosque->getKey())->where('a.code', $code)->when($partyId !== null, fn ($q) => $q->where('l.party_id', $partyId))->sum(DB::raw('l.debit - l.credit'));
    }

    /** @param Closure(): mixed $do */
    protected function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (PayException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return;
        } catch (VoucherException $e) {
            $this->assertSame($reason, $e->codeKey);

            return;
        }

        $this->fail('not refused: '.$reason);
    }
}
