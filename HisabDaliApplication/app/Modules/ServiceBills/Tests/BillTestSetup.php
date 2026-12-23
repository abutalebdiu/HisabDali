<?php

namespace App\Modules\ServiceBills\Tests;

use App\Models\User;
use App\Modules\Commission\Models\SellerLedgerEntry;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Tests\BookingTestSetup;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Models\ServiceQuoteLine;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** BookingTestSetup with short ways to a job that is done, with quotes, and its bill; the steps of the work itself are tested in ServiceJobs. Added by hand (batch 23). */
trait BillTestSetup
{
    use BookingTestSetup {
        tearDown as tearDownBookings;
    }

    protected function tearDown(): void
    {
        CommissionSettings::fake(null);
        $this->tearDownBookings();
    }

    /** A booking of the buyer whose work goes on. @param array<string, mixed> $terms */
    private function started(array $over = [], array $terms = []): ServiceBooking
    {
        $b = $this->booking($over);
        BookingAsk::query()->where('service_booking_id', $b->getKey())->update(['result' => BookingAsk::CONFIRMED]);
        $b->forceFill(['state' => ServiceBooking::STARTED, 'confirmed_at' => now(), 'started_at' => now(), 'terms' => $terms + (array) $b->terms])->save();

        return $b->refresh();
    }

    /** What the finish does, as far as the bill is concerned. */
    private function done(ServiceBooking $b): ServiceBill
    {
        return DB::transaction(function () use ($b) {
            $b->forceFill(['state' => ServiceBooking::DONE, 'done_at' => now(), 'result' => 'work'])->save();
            BookingAsk::query()->where('service_booking_id', $b->getKey())->where('result', BookingAsk::CONFIRMED)->update(['result' => BookingAsk::DONE]);

            return Bills::make($b);
        });
    }

    /** @param list<array{0: string, 1: string, 2: string, 3: int}> $lines [kind, name, quantity, taka for one] */
    private function quote(ServiceBooking $b, array $lines, string $state = ServiceQuote::APPROVED): ServiceQuote
    {
        $paisa = fn (array $l) => (int) round((float) $l[2] * $l[3] * 100);
        $sum = fn (string $kind) => array_sum(array_map(fn (array $l) => $l[0] === $kind ? $paisa($l) : 0, $lines));
        $q = new ServiceQuote;
        $q->forceFill(['service_booking_id' => $b->getKey(), 'no' => $b->quotes()->count() + 1, 'state' => $state, 'labour_paisa' => $sum('labour'), 'parts_paisa' => $sum('part'), 'total_paisa' => $sum('labour') + $sum('part'), 'sent_at' => now(), 'form_key' => (string) Str::uuid()])->save();

        foreach ($lines as $i => $l) {
            (new ServiceQuoteLine)->forceFill(['service_quote_id' => $q->getKey(), 'kind' => $l[0], 'name' => $l[1], 'unit' => 'টি', 'qty' => $l[2], 'unit_paisa' => $l[3] * 100, 'amount_paisa' => $paisa($l), 'position' => $i])->save();
        }

        return $q;
    }

    /** A service quoted after a visit, that কুল কেয়ার offers for a visit charge of so much. @return array{0: ServiceItem, 1: Provider} */
    private function visitService(int $visit = 200): array
    {
        $item = $this->serviceItem('test-ac-repair', ServiceItem::VISIT_QUOTE, [['সব ধরনের', 'Any kind']]);

        return [$item, $this->provider([[$item, $visit]], ['name' => 'দেখে বলি'])];
    }

    /** A booking of that one, begun. @param array<string, mixed> $terms */
    private function visited(int $visit = 200, array $terms = []): ServiceBooking
    {
        $was = $this->item;
        [$this->item, $p] = $this->visitService($visit);
        $b = $this->started(['provider' => $p->slug], $terms);
        $this->item = $was;

        return $b;
    }

    /** @return array<string, int> kind => paisa, of the provider's ledger with HisabDali */
    private function ledger(?Provider $p = null): array
    {
        return SellerLedgerEntry::query()->where('business_id', ($p ?? $this->cool)->business_id)->get()->groupBy('kind')->map(fn ($g) => (int) $g->sum('amount_paisa'))->all();
    }

    private function balance(?Provider $p = null): int
    {
        return SellerLedger::account((string) ($p ?? $this->cool)->business_id)->balance_paisa;
    }

    /** The newest notice of a type somebody got. @return array{0: string, 1: string} title and body */
    private function news(User $user, string $type): array
    {
        $row = DB::table('notifications')->where('user_id', $user->getKey())->where('type', $type)->where('channel', 'in_app')->orderByDesc('created_at')->orderByDesc('id')->first();

        return [(string) $row?->title, (string) $row?->body];
    }
}
