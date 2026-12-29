<?php

namespace App\Modules\ChamberFees\Tests;

use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Modules\ChamberFees\Models\ChamberFee;
use App\Modules\ChamberFees\Models\ChamberFeeRate;
use App\Modules\ChamberFees\Support\FeeRates;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M76.02, M76.03 A doctor's chamber for the tests of fees, income and pay:
 * $this->setUpChamber() in setUp(). It is Tuesday 12 January 2027, 18:00 in
 * Dhaka, the gate of names is shut. Sums are invented. Added by hand (batch 44).
 */
trait ChamberSetup
{
    protected Business $chamber;

    protected User $doctor;

    protected function setUpChamber(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-12 18:00', 'Asia/Dhaka')->utc());
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->doctor, 'business' => $this->chamber] = $this->signInOwner('doctor');
    }

    protected function by(): string
    {
        return (string) $this->doctor->getKey();
    }

    protected function rate(string $kind = 'new', int $taka = 800, string $from = '2027-01-01', ?int $within = null): ChamberFeeRate
    {
        return FeeRates::save($this->chamber, null, ['kind' => $kind, 'amount_paisa' => $taka * 100, 'starts_on' => $from, 'within_days' => $within], $this->by());
    }

    protected function serial(string $kind = 'new', string $state = 'done', string $day = '2027-01-12'): ChamberSerial
    {
        $serial = Serials::give($this->chamber, ['day' => $day, 'kind' => $kind, 'sure' => true, 'form_key' => (string) Str::uuid()], $this->by());

        return $serial->state === $state ? $serial : Serials::step($serial, $state, $this->by());
    }

    protected function till(string $code = '1010'): string
    {
        return (string) SystemAccounts::ensure($this->chamber, $code)->getKey();
    }

    /** @param array<string, mixed> $more */
    protected function took(ChamberSerial $serial, int $taka = 800, array $more = [], bool $mayLess = true): ChamberFee
    {
        return VisitFees::take($this->chamber, $serial, $more + ['kind' => $serial->kind, 'paisa' => $taka * 100, 'day' => '2027-01-12', 'account_id' => $this->till(), 'form_key' => (string) Str::uuid()], $this->by(), $mayLess);
    }

    /** The form of a fee, as somebody at the desk sends it. @param array<string, mixed> $more */
    protected function press(?ChamberSerial $serial, array $more = []): TestResponse
    {
        return $this->post(route('panel.chamber_fees.take.store'), array_filter($more + ['serial' => $serial?->getKey(), 'kind' => $serial?->kind ?? 'new', 'taken' => '', 'why' => '', 'account_id' => $this->till(), 'day' => '2027-01-12', 'form_key' => (string) Str::uuid()], fn ($v) => $v !== null));
    }

    /** credit - debit of an account in the ledger, in taka */
    protected function ledger(string $code): float
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->chamber->getKey())->where('a.code', $code)->selectRaw('coalesce(sum(l.credit) - sum(l.debit), 0) as n')->value('n') / 100;
    }

    /** @param list<string> $without @param list<string> $with */
    protected function asChamberStaff(string $role = 'data_entry', array $without = [], array $with = []): User
    {
        $user = $this->signInStaff($this->chamber, $role);
        $row = Role::query()->withoutGlobalScope('business')->where('business_id', $this->chamber->getKey())->where('key', $role)->firstOrFail();
        $row->syncPermissions(array_values(array_unique([...array_diff($row->permissionKeys(), $without), ...$with])));
        $this->freshAccess();
        $this->openBusinessAs($user, $this->chamber);

        return $user;
    }

    /** Opens, and no word is missing. */
    protected function whole(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/@-])(chamber_[a-z_]+|mosque_pay|ui|panel)\.[a-z_.]+(?![\w(\/])/', strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $page->getContent())));

        return $page;
    }
}
