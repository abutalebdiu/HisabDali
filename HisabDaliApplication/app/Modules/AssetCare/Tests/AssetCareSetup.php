<?php

namespace App\Modules\AssetCare\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\AssetCare\Support\AssetServices;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** A business with a CNG, books and people for the tests of M33.03 and M33.04. Added by hand (batch 21). */
trait AssetCareSetup
{
    protected User $owner;

    protected Business $business;

    protected Asset $cng;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->at('2026-12-22 12:00');
        $this->seed(UnitSeeder::class);
        ['user' => $this->owner, 'business' => $this->business] = $this->signInOwner('retail');
        $this->partsOn($this->business, 'M33');
        BusinessBooks::setUp($this->business);
        $this->cng = $this->asset('vehicle', 'সবুজ CNG');
    }

    protected function at(string $dhaka): void
    {
        $this->travelTo(CarbonImmutable::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    protected function asset(string $type, string $name, ?Business $business = null): Asset
    {
        return AssetRegister::create($type, ['name' => $name, 'ownership' => 'own'], [], $business ?? $this->business);
    }

    protected function party(string $name, ?Business $business = null): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => ($business ?? $this->business)->id])->save();

        return $party;
    }

    /** @param array<string, mixed> $data */
    protected function service(array $data = [], ?Asset $asset = null): AssetService
    {
        return AssetServices::create($asset ?? $this->cng, $data + ['name' => 'ইঞ্জিন অয়েল বদল', 'every_n' => 30, 'every_unit' => 'day', 'every_run' => null, 'run_kind' => null, 'start_on' => '2026-12-01', 'start_value' => null, 'remind_days' => 3,
            'remind_run' => null, 'expected_paisa' => null, 'party_id' => null, 'note' => null], (string) $this->owner->id);
    }

    protected function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    protected function asOwner(): void
    {
        $this->actingAs($this->owner)->withSession([CurrentBusiness::SESSION_KEY => $this->business->id]);
        $this->freshAccess();
        $this->openBusinessAs($this->owner, $this->business);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    protected function doneForm(array $data = []): array
    {
        return $data + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'pay' => 'now', 'account_id' => $this->account('5160'), 'payment_account_id' => $this->account('1010')];
    }

    /** No lang key may stand on the page as it is. */
    protected function noMissingWords(\Illuminate\Testing\TestResponse $page): void
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/asset_care\.[a-z_]+/', preg_replace('/(name|href|action|id|for)="[^"]*"/', '', (string) $page->getContent()));
    }
}
