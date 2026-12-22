<?php

namespace App\Modules\CommerceReports\Controllers;

use App\Modules\CommerceReports\Support\CommissionFigures;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M23.05 What HisabDali took from a seller: commission, VAT on it and tax, by month, order or line, laid beside the invoices. Added by hand (batch 16); reads only. */
class CommissionReportController extends SellerReportController
{
    private const BY = ['month', 'order', 'entry'];

    protected function key(): string
    {
        return 'commerce.seller.commission';
    }

    public function index(Request $request): Response|View
    {
        $open = [$business, , , $period] = $this->open($request);
        $by = $this->one($request, 'group_by', self::BY);

        [$rows, $total, $check] = ProfitService::snapshot(function () use ($business, $period, $by) {
            $entries = CommissionFigures::entries($period->from, $period->to, ['seller' => (string) $business->getKey()]);

            return [$by === 'entry' ? CommissionFigures::each($entries) : CommissionFigures::grouped($entries, $by), CommissionFigures::total($entries), CommissionFigures::check($entries)];
        });

        $money = CommissionFigures::MONEY;
        $orders = Access::allows('commerce.seller.order.view');

        if ($by === 'entry') {
            $columns = [['day', 'text'], ['kind', 'text'], ['about', 'text'], ['base', 'money'], ['rate', 'text'], ['amount', 'money'], ['invoice', 'text']];
            $shown = array_map(fn (object $e) => [
                'day' => Fmt::date($e->entry_on), 'kind' => (string) __('seller_dues.kinds.'.$e->kind),
                'about' => Display::digits(implode(' · ', array_filter([$e->number, $e->return_number, $e->note]))),
                'base' => $e->base_paisa === null ? '' : Fmt::money((int) $e->base_paisa), 'rate' => $e->rate_bp === null ? '' : Display::digits(rtrim(rtrim(number_format($e->rate_bp / 100, 2, '.', ''), '0'), '.')).'%',
                'amount' => Fmt::money((int) $e->amount_paisa), 'invoice' => (string) $e->invoice,
            ] + ($e->seller_order_id !== null && $orders ? ['url' => route('panel.seller_orders.show', $e->seller_order_id)] : []), $rows);
            $totals = ['day' => $this->rowsWord(count($shown)), 'amount' => Fmt::money($total['total'])];
        } else {
            $rows = collect($rows)->sortByDesc($by === 'month' ? 'key' : 'first')->values();
            $columns = [['name', 'text', $by], ...($by === 'order' ? [['day', 'text']] : []), ...array_map(fn (string $k) => [$k, 'money'], $money), ['invoices', 'text']];
            $shown = $rows->map(fn (array $r) => ['name' => $by === 'month' ? Fmt::month($r['key']) : ($r['number'] ?? (string) __('commerce_reports.no_order')), 'day' => Fmt::date($r['day']), 'invoices' => $r['invoices']]
                + $this->figures($r, [], $money) + match (true) {
                    $by === 'month' => ['url' => $this->link($request, ['group_by' => 'entry'] + $this->days($r['key'], $period))],
                    $r['key'] !== '' && $orders => ['url' => route('panel.seller_orders.show', $r['key'])],
                    default => [],
                })->all();
            $totals = ['name' => $this->rowsWord(count($shown))] + $this->figures($total, [], $money);
        }

        return $this->page($request, $open, $columns, $shown, $totals, [(string) __('commerce_reports.filters.group_by') => (string) __('commerce_reports.group_by.'.$by)], [
            'selects' => [$this->select('group_by', $this->groups(self::BY), $by)],
            'boxes' => ['commission' => Fmt::money($total['commission']), 'vat' => Fmt::money($total['vat']), 'tax' => Fmt::money($total['tax']), 'sum' => Fmt::money($total['total'])],
            'notes' => [
                ['tone' => 'info', 'text' => __('commerce_reports.notes.commission')],
                $check['wrong'] !== [] ? ['tone' => 'warn', 'text' => __('commerce_reports.notes.invoice_wrong', ['numbers' => implode(', ', $check['wrong'])])]
                    : ['tone' => 'ok', 'text' => $check['count'] > 0 ? __('commerce_reports.notes.invoice_ok', ['n' => Fmt::count($check['count'])]) : ''],
                ['tone' => 'info', 'text' => $total['not_invoiced'] !== 0 ? __('commerce_reports.notes.not_invoiced', ['amount' => Fmt::money($total['not_invoiced'])]) : ''],
            ],
        ]);
    }
}
