<?php

namespace App\Modules\CommerceReports\Controllers;

use App\Modules\CommerceReports\Support\SettlementFigures;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M23.05 Money paid online and where each taka of it is, by order, payout, day or month. Added by hand (batch 16); reads only. */
class SettlementReportController extends SellerReportController
{
    private const BY = ['order', 'payout', 'day', 'month'];

    protected function key(): string
    {
        return 'commerce.seller.settlement';
    }

    public function index(Request $request): Response|View
    {
        $open = [$business, , , $period] = $this->open($request);
        $id = (string) $business->getKey();
        $by = $this->one($request, 'group_by', self::BY);
        // Money is in a payout only once it is sent.
        $basis = $by === 'payout' ? 'sent' : $this->one($request, 'basis', ['paid', 'sent']);
        $payout = $request->query('payout');
        $payout = is_string($payout) && Str::isUuid($payout) ? DB::table('seller_payouts')->where('business_id', $id)->where('id', $payout)->first(['id', 'number']) : null;

        [$rows, $total, $wrong, $now] = ProfitService::snapshot(function () use ($business, $id, $period, $by, $basis, $payout) {
            $holds = SettlementFigures::holds($id, $period->from, $period->to, $basis, $payout?->id);

            return [SettlementFigures::grouped($holds, $by, $basis), SettlementFigures::total($holds), SettlementFigures::wrongPayouts($holds), Holds::summary($business)];
        });

        $orders = Access::allows('commerce.seller.order.view');
        $bookings = Access::allows('commerce.service.booking.view');
        $rows = collect($rows)->sortBy([['day', 'desc'], ['number', 'desc']])->values();
        $shown = $rows->map(fn (array $r) => match ($by) {
            'order' => ['name' => (string) $r['number'], 'day' => Fmt::date($r['day']), 'state' => (string) __('commerce_reports.hold_states.'.$r['state']), 'payout' => $r['payout'] ?? $r['reference']]
                + match (true) {
                    $r['order_id'] !== null => $orders ? ['url' => route('panel.seller_orders.show', $r['order_id'])] : [],
                    default => $r['booking'] !== null && $bookings ? ['url' => route('panel.service_bookings.show', $r['booking'])] : [],
                },
            'payout' => $r['payout_id'] === null ? ['name' => __('commerce_reports.sent_alone'), 'day' => Fmt::date($r['day']), 'reference' => $r['reference']]
                : ['name' => (string) $r['payout'], 'day' => Fmt::date($r['day']), 'reference' => $r['reference'], 'url' => $this->link($request, ['group_by' => 'order', 'basis' => 'sent', 'payout' => $r['payout_id']])],
            default => ['name' => $by === 'day' ? Fmt::date($r['key']) : Fmt::month($r['key']), 'url' => $this->link($request, ['group_by' => 'order', 'basis' => $basis] + $this->days($r['key'], $period))],
        } + $this->figures($r, ['orders'], SettlementFigures::MONEY))->all();
        $columns = [['name', 'text', $by], ...match ($by) {
            'order' => [['day', 'text', $basis === 'sent' ? 'sent_on' : 'paid_on'], ['state', 'text', 'money_state'], ['payout', 'text', 'payout_ref']],
            'payout' => [['day', 'text', 'sent_on'], ['reference', 'text'], ['orders', 'count']],
            default => [['orders', 'count']],
        }, ...array_map(fn (string $k) => [$k, 'money'], SettlementFigures::MONEY)];
        $parts = $total['back'] + $total['kept'] + $total['fee'] + $total['offset'] + $total['sent'] + $total['held'];

        return $this->page($request, $open, $columns, $shown, ['name' => $this->rowsWord(count($shown))] + $this->figures($total, ['orders'], SettlementFigures::MONEY), array_filter([
            (string) __('commerce_reports.filters.group_by') => (string) __('commerce_reports.group_by.'.$by),
            (string) __('commerce_reports.filters.basis') => (string) __('commerce_reports.basis.'.$basis),
            (string) __('commerce_reports.columns.payout') => $payout?->number,
        ]), [
            'selects' => [$this->select('group_by', $this->groups(self::BY), $by), $this->select('basis', (array) __('commerce_reports.basis'), $basis)],
            'keep' => $payout === null ? [] : ['payout'],
            'boxes' => ['paid' => Fmt::money($total['paid']), 'back' => Fmt::money($total['back']), 'sent' => Fmt::money($total['sent']), 'held_now' => Fmt::money($now['held']['paisa'] + $now['due']['paisa'])],
            'notes' => [
                ['tone' => 'info', 'text' => $payout === null ? '' : __('commerce_reports.notes.one_payout', ['number' => Display::digits($payout->number)])],
                ['tone' => 'info', 'text' => __('commerce_reports.notes.settlement_'.$basis)],
                $parts === $total['paid'] && $wrong === [] ? ['tone' => 'ok', 'text' => $total['orders'] > 0 ? __('commerce_reports.notes.settlement_ok') : '']
                    : ['tone' => 'warn', 'text' => __('commerce_reports.notes.settlement_wrong', ['numbers' => implode(', ', $wrong)])],
            ],
        ]);
    }
}
