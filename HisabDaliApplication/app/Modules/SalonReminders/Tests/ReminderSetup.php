<?php

namespace App\Modules\SalonReminders\Tests;

use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonCustomers\Support\Customers;
use App\Modules\SalonCustomers\Tests\CustomerSetup;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\SalonReminders\Models\SalonReminderRule as Rule;
use App\Modules\SalonReminders\Support\DueItem;
use App\Modules\SalonReminders\Support\DueList;
use App\Modules\SalonReminders\Support\ReminderRules;
use App\Modules\SalonReminders\Support\Reminders;
use App\Modules\SalonReminders\Support\ReminderSettings;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M42.06 Rules, packages, cards and SMS for the tests of the reminders. Added by hand (batch 26). */
trait ReminderSetup
{
    use CustomerSetup;

    /** @param array<string, mixed> $more */
    protected function rule(string $kind, ?int $n = null, array $more = []): Rule
    {
        $rule = in_array($kind, Rule::SINGLE, true) ? ReminderRules::find($this->salon, $kind) : ReminderRules::fresh($this->salon, $kind);

        return ReminderRules::save($this->salon, $rule, $more + ['is_on' => true, 'by_sms' => true, 'n' => $n ?? $rule->n, 'text_bn' => $rule->text_bn, 'text_en' => $rule->text_en, 'service_id' => null], (string) $this->salonOwner->getKey());
    }

    /** @return list<array{0: string, 1: string}> kind and name, as the page has them */
    protected function due(): array
    {
        return DueList::of($this->salon->fresh())->map(fn (DueItem $i) => [$i->kind, $i->name])->all();
    }

    /** The first of the list was called. */
    protected function tell(): void
    {
        Reminders::mark($this->salon, DueList::of($this->salon)->first()->key, SalonReminder::TOLD, $this->salonOwner);
    }

    protected function smsOn(int $balance = 100, int $day = 30, int $month = 500): void
    {
        ReminderSettings::save($this->salon, ['sms' => 1, 'sms_day' => $day, 'sms_month' => $month]);

        if ($balance > 0) {
            SmsWallet::credit($this->salon, $balance, 'purchase');
        }
    }

    protected function agrees(Party $party): void
    {
        Customers::agree($this->salon, $party, 'spoken', (string) $this->salonOwner->getKey());
    }

    protected function package(Party $party, string $ends, int $uses, int $used): void
    {
        $id = (string) Str::uuid7();
        DB::table('salon_packages')->insert(['id' => $id, 'business_id' => $this->salon->getKey(), 'party_id' => $party->getKey(), 'voucher_id' => $this->paper($party), 'name' => 'ফেসিয়াল প্যাকেজ', 'price_paisa' => 800000, 'sold_on' => '2026-07-01', 'ends_on' => $ends, 'state' => 'running', 'form_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('salon_package_lines')->insert(['id' => (string) Str::uuid7(), 'package_id' => $id, 'service_id' => $this->facial->getKey(), 'uses' => $uses, 'paisa' => 800000, 'used' => $used, 'used_paisa' => intdiv(800000, $uses) * $used]);
    }

    /** A card whose times end on these days. */
    protected function card(Party $party, string ...$ends): void
    {
        $id = (string) Str::uuid7();
        DB::table('salon_cards')->insert(['id' => $id, 'business_id' => $this->salon->getKey(), 'party_id' => $party->getKey(), 'number' => (string) random_int(100000, 999999), 'created_at' => now(), 'updated_at' => now()]);

        foreach ($ends as $end) {
            DB::table('salon_card_terms')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->salon->getKey(), 'card_id' => $id, 'voucher_id' => $this->paper($party), 'name' => 'কার্ড', 'price_paisa' => 50000, 'starts_on' => '2026-01-01', 'ends_on' => $end, 'form_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function paper(Party $party): string
    {
        $voucher = new Voucher;
        $voucher->forceFill(['business_id' => $this->salon->getKey(), 'voucher_type' => 'sale', 'number' => 'XX-T-'.Str::random(6), 'voucher_date' => '2026-07-01', 'status' => 'posted', 'subtotal_paisa' => 1, 'total_paisa' => 1, 'party_id' => $party->getKey(), 'created_by' => $this->salonOwner->getKey()])->save();

        return (string) $voucher->getKey();
    }
}
