<?php

namespace App\Modules\AirTickets\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\AirTickets\Models\Airline;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\AirTickets\Support\TicketChanges;
use App\Modules\AirTickets\Support\Tickets;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * M44.04 Local only: a few air tickets of the travel agency TravelDemoSeeder
 * made (paid, owed for, refunded, a family); that seeder calls fill().
 * Everything goes the way the pages go, is invented and marked নমুনা. Running
 * it again adds nothing. Added by hand (batch 27).
 */
class AirTicketDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('local', 'testing')) {
            Business::query()->where('type', 'travel')->get()->each(fn (Business $b) => self::fill($b));
        }
    }

    public static function fill(Business $business): void
    {
        $id = (string) $business->getKey();
        $by = (string) $business->owner_id;

        if (AirTicketSale::query()->withoutGlobalScope('business')->where('business_id', $id)->exists()) {
            return;
        }

        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $id, 'module' => 'M44'], ['enabled' => true]);
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $id)->where('code', '1010')->value('id');
        $party = function (string $name, string $role) use ($id): Party {
            $party = Party::query()->withoutGlobalScope('business')->where('business_id', $id)->where('name', $name)->first();

            if ($party === null) {
                $party = new Party(['name' => $name]);
                $party->forceFill(['business_id' => $id])->save();
                $party->roles()->create(['role_key' => $role]);
            }

            return $party;
        };
        $airline = fn (string $name) => (string) (Airline::query()->withoutGlobalScope('business')->where('business_id', $id)->where('name', $name)->first() ?? tap(new Airline(['name' => $name]), fn (Airline $a) => $a->forceFill(['business_id' => $id])->save()))->getKey();
        $day = fn (int $in) => CarbonImmutable::now('Asia/Dhaka')->addDays($in)->toDateString();
        [$customer, $portal] = [$party('নমুনা গ্রাহক জামাল হোসেন', 'customer'), $party('নমুনা টিকিট পোর্টাল', 'supplier')];
        $row = fn (string $name, int $price, int $cost, int $number) => ['name' => $name, 'price_paisa' => $price * 100, 'cost_paisa' => $cost * 100, 'ticket_number' => 'DEMO'.$number];
        $sell = fn (string $company, string $kind, string $to, int $ago, int $in, array $tickets, int $paid, ?Party $who) => Tickets::sell($business, $who, [
            'form_key' => (string) Str::uuid(), 'supplier_id' => (string) $portal->getKey(), 'airline_id' => $airline($company), 'kind' => $kind, 'from_place' => 'ঢাকা', 'to_place' => $to, 'pnr' => 'DEMO'.$ago, 'issued_on' => $day(-$ago), 'departs_on' => $day($in), 'returns_on' => $kind === 'return' ? $day($in + 14) : null,
            'note' => 'নমুনা তথ্য', 'tickets' => $tickets, 'payments' => $paid > 0 ? [['account_id' => $cash, 'amount' => (string) $paid]] : [],
        ], $by)['sale'];

        $sell('Biman Bangladesh Airlines', 'return', 'জেদ্দা', 12, 4, [$row('NOMUNA JAMAL', 92000, 88500, 1001), $row('NOMUNA RAHELA', 92000, 88500, 1002)], 100000, $customer);
        $sell('US-Bangla Airlines', 'one_way', 'কক্সবাজার', 3, 2, [$row('NOMUNA SELIM', 6500, 6100, 1003)], 6500, null);
        $given = $sell('Emirates', 'return', 'দুবাই', 9, 20, [$row('NOMUNA JAMAL', 68000, 65500, 1004)], 0, $customer);
        TicketChanges::refund($given->tickets()->firstOrFail(), ['airline' => 5200000, 'charge' => 100000, 'own' => 0, 'money' => 0, 'account_id' => null, 'form_key' => (string) Str::uuid(), 'reason' => 'নমুনা: যাত্রা বাতিল'], $by);
    }
}
