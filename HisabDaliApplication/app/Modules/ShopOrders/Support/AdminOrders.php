<?php

namespace App\Modules\ShopOrders\Support;

use App\Modules\Commission\Models\SellerAccount;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M24.07 The orders of every shop as the admin asks for them: which tab,
 * what is searched for, and the sums over exactly those orders. Added by
 * hand (batch 15).
 */
final class AdminOrders
{
    public const TABS = ['overdue', 'late', 'returns', 'all'];

    /** Every state an admin can filter by; the seller never sees the first. */
    public const STATES = [SellerOrder::UNPAID, ...SellerOrder::STATES];

    private function __construct(
        public readonly string $tab,
        public readonly string $search,
        public readonly ?string $state,
        public readonly ?string $seller,
        public readonly ?string $district,
        public readonly ?string $payment,
        public readonly ?string $money,
        public readonly ?string $from,
        public readonly ?string $to,
    ) {}

    /** What the address asks for; anything that is not one of the choices counts as not given. */
    public static function read(Request $request): self
    {
        $text = fn (string $key) => trim((string) (is_string($request->query($key)) ? $request->query($key) : ''));
        $one = fn (string $key, array $of) => in_array($text($key), $of, true) ? $text($key) : null;
        $day = function (string $key) use ($text) {
            $value = (string) BanglaInput::digits($text($key));

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : null;
        };
        $filters = [
            mb_substr($text('q'), 0, 100), $one('state', self::STATES), Str::isUuid($text('seller')) ? $text('seller') : null, $one('district', array_keys(Locations::districts())),
            $one('payment', array_keys((array) __('site.checkout.payments'))), $one('money', [SellerOrder::DUE, SellerOrder::PAID]), $day('from'), $day('to'),
        ];

        // Opens on what is late; a search or a filter looks everywhere.
        return new self($one('status', self::TABS) ?? (array_filter($filters, filled(...)) === [] ? 'overdue' : 'all'), ...$filters);
    }

    /** The filters without the tab, for links and hidden fields. @return array<string, string> */
    public function keep(): array
    {
        return array_filter(['q' => $this->search, 'state' => $this->state, 'seller' => $this->seller, 'district' => $this->district, 'payment' => $this->payment, 'money' => $this->money, 'from' => $this->from, 'to' => $this->to], filled(...));
    }

    public function query(?string $tab = null): Builder
    {
        $like = fn (string $text) => '%'.addcslashes(mb_strtolower($text), '%_\\').'%';
        $digits = ltrim((string) preg_replace('/\D/', '', (string) BanglaInput::digits($this->search)), '0');
        $number = $like((string) BanglaInput::digits($this->search));

        return self::of($tab ?? $this->tab)
            ->when($this->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw('lower(seller_orders.number) like ?', [$number])
                ->orWhereHas('shopOrder', fn (Builder $o) => $o->whereRaw('lower(number) like ?', [$number]))
                ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', [$like($this->search)]))
                ->when(strlen($digits) >= 4, fn (Builder $m) => $m->orWhere('buyer_mobile', 'like', '%'.$digits.'%'))))
            ->when($this->state !== null, fn (Builder $q) => $q->where('state', $this->state))
            ->when($this->seller !== null, fn (Builder $q) => $q->where('seller_orders.business_id', $this->seller))
            ->when($this->district !== null, fn (Builder $q) => $q->where('buyer_district', $this->district))
            ->when($this->payment !== null, fn (Builder $q) => $q->where('payment_method', $this->payment))
            ->when($this->money !== null, fn (Builder $q) => $q->where('payment_state', $this->money))
            ->when($this->from !== null, fn (Builder $q) => $q->where('placed_at', '>=', Carbon::parse($this->from, 'Asia/Dhaka')->startOfDay()->utc()))
            ->when($this->to !== null, fn (Builder $q) => $q->where('placed_at', '<', Carbon::parse($this->to, 'Asia/Dhaka')->addDay()->startOfDay()->utc()));
    }

    /**
     * Sums over the orders found. Goods, delivery and the total leave out
     * what ended without a sale; commission is what the sellers' accounts
     * say (with VAT and tax, less what was given back); dues are what the
     * sellers of these orders owe HisabDali altogether, not for these only.
     *
     * @return array{orders: int, lost: int, goods: int, delivery: int, total: int, commission: int, dues: int}
     */
    public function totals(): array
    {
        $lost = "state in ('".implode("','", SellerOrder::LOST)."')";
        $row = $this->query()->toBase()->selectRaw("count(*) as orders, count(*) filter (where {$lost}) as lost, coalesce(sum(items_paisa) filter (where not {$lost}), 0) as goods, "
            ."coalesce(sum(delivery_paisa) filter (where not {$lost}), 0) as delivery, coalesce(sum(total_paisa) filter (where not {$lost}), 0) as total")->first();

        return array_map(intval(...), (array) $row) + [
            'commission' => (int) DB::table('seller_ledger_entries')->whereIn('seller_order_id', $this->query()->select('seller_orders.id'))->sum('amount_paisa'),
            'dues' => (int) SellerAccount::query()->where('balance_paisa', '>', 0)->whereIn('business_id', $this->query()->select('seller_orders.business_id'))->sum('balance_paisa'),
        ];
    }

    /** What the commission, VAT and tax of these orders came to. @param list<string> $ids @return array<string, int> order id => paisa */
    public static function commissionOf(array $ids): array
    {
        return DB::table('seller_ledger_entries')->whereIn('seller_order_id', $ids)->groupBy('seller_order_id')->selectRaw('seller_order_id, sum(amount_paisa) as paisa')
            ->pluck('paisa', 'seller_order_id')->map(fn ($v) => (int) $v)->all();
    }

    private static function of(string $tab): Builder
    {
        $orders = SellerOrder::query()->withoutGlobalScope('business');
        $wait = now()->subHours((int) ShopRules::get('answer_hours'));

        return match ($tab) {
            'overdue' => $orders->where('state', SellerOrder::HANDED_OVER)->where('deliver_by', '<=', now()),
            'late' => $orders->where(fn (Builder $q) => $q
                ->where(fn (Builder $n) => $n->where('state', SellerOrder::NEW)->where('placed_at', '<=', $wait))
                ->orWhere(fn (Builder $n) => $n->where('state', SellerOrder::ACCEPTED)->where('ready_by', '<=', now()))
                ->orWhere(fn (Builder $n) => $n->where('state', SellerOrder::PACKED)->where('deliver_by', '<=', now()))),
            'returns' => $orders->whereIn('seller_orders.id', OrderReturn::query()->withoutGlobalScope('business')->select('seller_order_id')->where('state', OrderReturn::ASKED)->where('asked_at', '<=', $wait)),
            default => $orders,
        };
    }
}
