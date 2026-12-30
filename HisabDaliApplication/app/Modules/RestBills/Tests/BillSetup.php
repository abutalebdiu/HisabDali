<?php

namespace App\Modules\RestBills\Tests;

use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestBills\Support\BillException;
use App\Modules\RestBills\Support\Bills;
use App\Modules\RestMenu\Tests\MenuSetup;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestSettings\Support\RestSettings;
use App\Modules\RestTables\Models\RestTable;
use App\Modules\RestTables\Support\Tables;
use App\Modules\RestWaiters\Models\RestWaiter;
use App\Modules\RestWaiters\Support\Waiters;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * M82.05 The rice hotel of MenuSetup (kacchi 200 and half 110, dal 30, cola
 * 25) with tables 1 to 4, a waiter, 100 bottles of cola for 1500 and rice for
 * the kacchi. Added by hand (batch 46).
 */
trait BillSetup
{
    use MenuSetup {
        setUp as protected menuUp;
    }
    use RefreshDatabase;

    /** @var array<int, RestTable> */
    protected array $tables = [];

    protected RestWaiter $waiter;

    protected function setUp(): void
    {
        $this->menuUp();
        $me = (string) $this->user->id;

        foreach (Tables::many($this->business, ['from' => '1', 'to' => '4', 'seats' => 4], $me) as $i => $table) {
            $this->tables[$i + 1] = $table;
        }

        $this->waiter = Waiters::add($this->business, ['name' => 'Karim'], $me);
        $this->stock('cola', 100, 1500);
        $this->stock('rice', 100, 8000);
        $this->recipe('kacchi', '10', ['rice' => ['2', 'kg']]); // 200 g a plate = ৳16
    }

    /** @param array<string, int> $food @param array<string, mixed> $more */
    protected function order(array $food, array $more = []): RestOrder
    {
        return Orders::open($this->business, $more + ['kind' => 'table', 'table_id' => (string) $this->tables[1]->id, 'waiter_id' => (string) $this->waiter->id, 'guests' => 4, 'rows' => $this->plates($food)], (string) $this->user->id);
    }

    /** @param array<string, int> $food @return list<array{item_id: string, qty: int}> */
    protected function plates(array $food): array
    {
        return array_map(fn (string $k, int $n) => ['item_id' => $this->goods[$k], 'qty' => $n], array_keys($food), $food);
    }

    /** Some plates of an order, for a split bill. @param array<string, int> $food @return array<string, int> */
    protected function some(RestOrder $order, array $food): array
    {
        return collect($food)->mapWithKeys(fn (int $n, string $k) => [(string) $order->lines()->where('item_id', $this->goods[$k])->value('id') => $n])->all();
    }

    /** Paid in full in cash unless $data says otherwise. @param array<string, mixed> $data */
    protected function bill(RestOrder $order, array $data = []): RestBill
    {
        return Bills::make($this->business->fresh(), $order, $data + ['form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $this->cash(), 'amount' => null]], 'auto_pay' => true], (string) $this->user->id)->refresh();
    }

    protected function cash(string $code = '1010'): string
    {
        return $code === '1010' ? (string) SalesBook::cashAccountId($this->business) : (string) DB::table('accounts')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    /** @param array<string, mixed> $more of RestSettings::save */
    protected function charge(string $kind, string $figure, array $more = []): void
    {
        RestSettings::save($this->business, $more + ['vat' => false, 'service_kind' => $kind, 'service_fixed' => $figure, 'service_percent' => $figure, 'service_on' => ['table'], 'service_vat' => null], (string) $this->user->id);
    }

    /** @param array<string, mixed> $more */
    protected function vat(string $percent, bool $inside, array $more = ['service_kind' => 'none', 'service_vat' => null]): void
    {
        RestSettings::save($this->business, $more + ['vat' => true, 'percent' => $percent, 'inside' => $inside, 'bin' => '123456789', 'service_on' => ['table']], (string) $this->user->id);
    }

    /** food, less, service, vat, total of a bill, in paisa. @return list<int> */
    protected function sums(RestBill $bill): array
    {
        return [$bill->food_paisa, $bill->less_paisa, $bill->service_paisa, $bill->vat_paisa, (int) $bill->voucher->total_paisa];
    }

    protected function refusal(\Closure $do): ?string
    {
        try {
            DB::transaction($do);
        } catch (BillException|SalesException $e) {
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    /** Everything every account of the business holds; empty when nothing happened. @return array<string, int> */
    protected function books(): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->groupBy('a.code')->orderBy('a.code')->selectRaw('a.code, sum(l.debit) - sum(l.credit) as net')->pluck('net', 'code')->map(fn ($n) => (int) $n)->filter()->all();
    }

    /** Opens, and no word of these pages is missing. */
    protected function whole(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertSame(0, preg_match('/(?<![\w.\/])(rest_[a-z]+|vat|pos|sales|reports|ui|panel)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/su', '', (string) $page->getContent())), $m), $m[0] ?? '');

        return $page;
    }

    /** The English page has no Bangla word left in what it says. */
    protected function inEnglish(string $url): void
    {
        $html = strstr((string) $this->whole($this->withSession(['locale' => 'en'])->get($url))->getContent(), '<h1') ?: '';
        $html = str_replace([$this->business->name, '(হাফ)', 'মূল দোকান'], '', (string) preg_replace('/<(script|style|header|aside|footer|option)\b.*?<\/\1>/su', '', $html));
        $this->assertSame(0, preg_match('/.{0,60}[ক-হ]+.{0,40}/u', $html, $m), $url.': '.($m[0] ?? ''));
        $this->withSession(['locale' => 'bn']);
    }
}
