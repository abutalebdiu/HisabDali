<?php

namespace App\Modules\PressRates\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\PressRates\Models\PressFinish;
use App\Modules\PressRates\Models\PressMachine;
use App\Modules\PressRates\Models\PressPaper;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressRates\Support\Rates;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use App\Support\Access\CurrentBusiness;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * M46 A printing press for the tests of its parts: call $this->setUpPress()
 * in setUp(). It is Wednesday 23 December 2026, 11:00 in Dhaka; the owner is
 * signed in, there are books and no VAT. Names, mobiles and rates are
 * invented and easy to reckon by hand. Added by hand (batch 28).
 */
trait PressSetup
{
    protected Business $press;

    protected User $pressOwner;

    protected string $pressUserId;

    protected string $pressCash;

    /** 23 x 36, 80 gsm, ৳2,000 a ream (৳4 a sheet). */
    protected PressPaper $offset;

    /** 22 x 28, 300 gsm, ৳20 a sheet. */
    protected PressPaper $card;

    /** Up to 18 x 23, 2 colours in a pass; plate ৳200, 1,000 impressions ৳300, ink ৳50, 50 sheets to set up, 4% waste. */
    protected PressMachine $two;

    /** Up to 23 x 36, one colour in a pass; plate ৳300, 1,000 impressions ৳500, ink ৳40, 100 sheets to set up, 3% waste. */
    protected PressMachine $big;

    /** ৳10 for 1,000 square inches. */
    protected PressFinish $lamination;

    /** ৳5 a piece. */
    protected PressFinish $binding;

    /** ৳60 for 1,000. */
    protected PressFinish $numbering;

    /** ৳150 for the whole job. */
    protected PressFinish $cutting;

    /** শাপলা স্কুল, +8801711000461. */
    protected Party $school;

    protected function setUpPress(bool $rates = true): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->pressClock('2026-12-23 11:00');
        $this->seed([PlatformModuleSeeder::class, EntityTypeSeeder::class, UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        ModuleCatalog::flush();
        ['user' => $this->pressOwner, 'business' => $this->press] = $this->signInOwner('printing');
        BusinessBooks::setUp($this->press);
        $this->pressUserId = (string) $this->pressOwner->getKey();
        $this->pressCash = (string) SalesBook::cashAccountId($this->press);
        $this->school = $this->pressCustomer('শাপলা স্কুল', '+8801711000461');

        if ($rates) {
            $this->offset = Rates::save($this->press, 'papers', null, ['name' => 'অফসেট', 'gsm' => 80, 'width' => '23', 'height' => '36', 'price_per' => 'ream', 'price_paisa' => 200000]);
            $this->card = Rates::save($this->press, 'papers', null, ['name' => 'আর্ট কার্ড', 'gsm' => 300, 'width' => '22', 'height' => '28', 'price_per' => 'sheet', 'price_paisa' => 2000]);
            $this->two = Rates::save($this->press, 'machines', null, ['name' => 'দুই কালার', 'max_width' => '18', 'max_height' => '23', 'colours' => 2, 'plate_paisa' => 20000, 'run_paisa' => 30000, 'ink_paisa' => 5000, 'setup_sheets' => 50, 'waste_bp' => 400]);
            $this->big = Rates::save($this->press, 'machines', null, ['name' => 'বড় এক কালার', 'max_width' => '23', 'max_height' => '36', 'colours' => 1, 'plate_paisa' => 30000, 'run_paisa' => 50000, 'ink_paisa' => 4000, 'setup_sheets' => 100, 'waste_bp' => 300]);
            $this->lamination = Rates::save($this->press, 'finishes', null, ['name' => 'লেমিনেশন', 'basis' => 'sqin', 'price_paisa' => 1000]);
            $this->binding = Rates::save($this->press, 'finishes', null, ['name' => 'বাঁধাই', 'basis' => 'piece', 'price_paisa' => 500]);
            $this->numbering = Rates::save($this->press, 'finishes', null, ['name' => 'নম্বর বসানো', 'basis' => 'thousand', 'price_paisa' => 6000]);
            $this->cutting = Rates::save($this->press, 'finishes', null, ['name' => 'কাটিং', 'basis' => 'job', 'price_paisa' => 15000]);
            PressSettings::save($this->press, ['profit_bp' => 2500, 'labour_job_paisa' => 30000, 'labour_hour_paisa' => 10000]);
        }
    }

    protected function pressClock(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    protected function pressCustomer(string $name, ?string $mobile = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $this->press->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    /** Somebody else signs in to the press, with a template role: manager, data_entry or viewer. */
    protected function asPressStaff(string $role = 'data_entry'): User
    {
        $user = $this->signInStaff($this->press, $role);
        $this->openBusinessAs($user, $this->press);

        return $user;
    }

    protected function asPressOwner(): void
    {
        $this->actingAs($this->pressOwner)->withSession([CurrentBusiness::SESSION_KEY => $this->press->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->pressOwner, $this->press);
    }

    protected function key(): string
    {
        return (string) Str::uuid();
    }
}
