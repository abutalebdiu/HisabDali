<?php

namespace App\Modules\BrickGoods\Tests;

use App\Models\BusinessModule;
use App\Models\Membership;
use App\Modules\BrickCosts\Support\Costs;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickGoods\Models\BrickSorting;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickSeasons\Models\BrickLot;
use App\Modules\BrickSeasons\Models\BrickOut;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\KilnWork;
use App\Modules\BrickSeasons\Tests\KilnSetup;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M72.04 A kiln with a season, ready bricks, costs and the usual classes: 8,000 good and 1,000 broken ones that cost 40,000 taka, so 5,000 for a thousand good ones. Added by hand (batch 43). */
trait BrickYard
{
    use KilnSetup;

    protected BrickSeason $now;

    protected BrickLot $lot;

    /** @var array<string, BrickGood> by grade */
    protected array $class = [];

    protected function yard(int $taka = 40000): void
    {
        $this->actingAs($this->user);
        CurrentBusiness::set($this->business, Membership::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('user_id', $this->user->id)->first());
        $this->cashIn();
        $this->now = $this->season();
        $this->raw($this->now, 30000);
        $this->lot = $this->load($this->now, 20000);
        $this->takeOut(8000, 1000);
        $taka > 0 && $this->cost($taka);
        Classes::usual($this->business, (string) $this->user->id);
        $this->classes();
    }

    /** An old kiln: the part "বিক্রি" is off. */
    protected function salesOff(): void
    {
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('module', 'M12')->update(['enabled' => false]);
        ModuleCatalog::flush();
        ModuleSwitch::flush();
    }

    protected function classes(): void
    {
        $this->class = Classes::all($this->business)->keyBy('grade')->all();
    }

    /** @param array<string, mixed> $more */
    protected function takeOut(int $good, int $broken, array $more = []): BrickOut
    {
        return KilnWork::out($this->lot, $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-13', 'good' => $good, 'broken' => $broken], (string) $this->user->id);
    }

    protected function cost(int $taka): void
    {
        Costs::write($this->business, $this->now, ['kind' => 'coal', 'paisa' => $taka * 100, 'day' => '2027-01-12', 'pay' => 'now', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], (string) $this->user->id);
    }

    /** @param array<string, int> $grades grade => bricks @param array<string, mixed> $more */
    protected function sorted(array $grades, array $more = []): BrickSorting
    {
        return Sortings::write($this->business, $this->now, $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'classes' => $this->ids($grades)], (string) $this->user->id);
    }

    /** @param array<string, int> $grades @return array<string, int> */
    protected function ids(array $grades): array
    {
        return collect($grades)->mapWithKeys(fn ($n, string $grade) => [(string) $this->class[$grade]->id => $n])->all();
    }

    protected function stock(string $grade): int
    {
        return (int) $this->class[$grade]->item->fresh()->stockQty();
    }

    /** What the bricks of a class in the store cost, in taka. */
    protected function worth(string $grade): float
    {
        return $this->class[$grade]->item->fresh()->stockCost->value_paisa / 100;
    }

    /** Opens, and no word of these pages is missing. */
    protected function cleanYard(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(brick_goods|brick_sales|brick_seasons|brick_costs|reports|panel)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $page;
    }
}
