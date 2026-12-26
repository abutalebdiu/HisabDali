<?php

namespace App\Modules\FatCosts\Tests;

use App\Models\Role;
use App\Modules\FatCattle\Models\FatLot;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M59 A fattening farm for the tests of cost and profit: M59 on; its day is 2026-12-22. Added by hand (batch 36). */
trait FatFarmSetup
{
    use TradeSetup;

    protected function farmType(): string
    {
        return 'cattle';
    }

    protected function lot(string $name = 'প্রথম ব্যাচ'): string
    {
        $lot = new FatLot(['name' => $name, 'starts_on' => '2026-11-01']);
        $lot->forceFill(['business_id' => $this->business->id])->save();

        return (string) $lot->getKey();
    }

    /** A bull that was there already, with its weight when it came. @param array<string, mixed> $data */
    protected function bull(string $name, ?string $lot = null, ?float $kg = null, array $data = []): LivestockUnit
    {
        return FatCattle::add($this->business, $data + ['form_key' => (string) Str::uuid(), 'kind' => 'cow', 'sort' => 'bull', 'name' => $name, 'got' => 'had', 'got_on' => '2026-12-01', 'lot_id' => $lot, 'kg' => $kg, 'how' => $kg === null ? null : 'scale'], (string) $this->user->id);
    }

    /** A helper of this farm with just these rights signs in. @param list<string> $keys */
    protected function only(array $keys): void
    {
        $this->signInStaff($this->business, 'data_entry');
        $role = Role::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('key', 'data_entry')->firstOrFail();
        DB::table('role_permissions')->where('role_id', $role->id)->delete();

        foreach ($keys as $key) {
            DB::table('role_permissions')->insert(['id' => (string) Str::uuid(), 'role_id' => $role->id, 'permission' => $key]);
        }

        $this->freshAccess();
    }

    protected function language(string $locale): void
    {
        $this->user->forceFill(['locale' => $locale])->save();
        $this->withSession(['locale' => $locale]);
        app()->setLocale($locale);
    }

    /** Income less expenses of the whole business, out of the ledger. */
    protected function ledger(string $side): int
    {
        $n = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.account_type', $side)->selectRaw('coalesce(sum(l.debit) - sum(l.credit), 0) as n')->value('n');

        return $side === 'income' ? -$n : $n;
    }
}
