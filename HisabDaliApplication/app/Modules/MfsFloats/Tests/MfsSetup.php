<?php

namespace App\Modules\MfsFloats\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsEntries\Support\Entries;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\FloatBook;
use App\Modules\MfsFloats\Support\Floats;
use App\Support\Access\CurrentBusiness;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** A mobile banking agent on 29 Dec 2026, eleven in the morning, with bKash ৳20,000, Nagad ৳10,000, a Grameenphone balance of ৳3,000 and ৳15,000 in the drawer. Added by hand (batch 39). */
trait MfsSetup
{
    protected User $owner;

    protected Business $agent;

    protected MfsFloat $bkash;

    protected MfsFloat $nagad;

    protected MfsFloat $gp;

    protected string $by;

    protected function openAgent(bool $start = true): void
    {
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-29 11:00', 'Asia/Dhaka'));
        ['user' => $this->owner, 'business' => $this->agent] = $this->signInOwner('mfs_agent');
        $this->by = (string) $this->owner->getKey();
        foreach (['M65', 'M41'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->agent->getKey(), 'module' => $module], ['enabled' => true]);
        }
        $this->agent = $this->agent->fresh();
        $this->openBusinessAs($this->owner, $this->agent);

        if ($start) {
            Floats::start($this->agent, [
                ['kind' => 'agent', 'provider' => 'bkash', 'name' => 'bKash এজেন্ট', 'now' => 2000000, 'low' => 500000],
                ['kind' => 'agent', 'provider' => 'nagad', 'name' => 'Nagad এজেন্ট', 'now' => 1000000],
                ['kind' => 'recharge', 'provider' => 'gp', 'name' => 'গ্রামীণফোন রিচার্জ', 'now' => 300000],
            ], 1500000, $this->by);
            [$this->bkash, $this->nagad, $this->gp] = MfsFloat::query()->inUse()->get()->all();
        }
    }

    protected function write(MfsFloat $float, string $kind, int $taka, int $n = 1, array $more = []): MfsEntry
    {
        return Entries::write($this->agent, $float, $kind, $taka * 100, $n, $more + ['key' => (string) Str::uuid()], $this->by);
    }

    /** Taka in every float and the drawer, by its id. @return array<string, int|float> */
    protected function balances(?string $asOf = null): array
    {
        return array_map(fn ($r) => $r['balance'] / 100, array_column(FloatBook::rows($this->agent, $asOf), null, 'id'));
    }

    /** Taka on an account by its code, in its own direction. */
    protected function ledger(string $code): int|float
    {
        return (Account::withoutGlobalScope('business')->where('business_id', $this->agent->getKey())->where('code', $code)->first()?->balance() ?? 0) / 100;
    }

    protected function backAs(User $user): void
    {
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $this->agent->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->agent);
    }
}
