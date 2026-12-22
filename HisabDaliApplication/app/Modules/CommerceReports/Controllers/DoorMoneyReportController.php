<?php

namespace App\Modules\CommerceReports\Controllers;

use App\Modules\CommerceReports\Support\DoorMoneyFigures;
use App\Modules\CommerceReports\Support\OrderFigures;
use App\Modules\CommerceReports\Support\Words;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\ProfitLoss\Support\ProfitService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M23.05 Money taken at the door: which carrier brought how much and who still has it. Added by hand (batch 16); reads only. */
class DoorMoneyReportController extends SellerReportController
{
    private const BY = ['carrier', 'month', 'order'];

    protected function key(): string
    {
        return 'commerce.seller.door_money';
    }

    public function index(Request $request): Response|View
    {
        $open = [$business, , , $period] = $this->open($request);
        $by = $this->one($request, 'group_by', self::BY);
        $carrier = $request->query('carrier');
        $carrier = is_string($carrier) && $carrier !== '' ? mb_substr($carrier, 0, 160) : null;

        $each = ProfitService::snapshot(fn () => DoorMoneyFigures::each((string) $business->getKey(), $period->from, $period->to, $carrier));
        $money = DoorMoneyFigures::MONEY;
        $total = OrderFigures::add($each, ['orders', 'came_back', ...$money]);
        $name = fn (array $r) => Words::carrier($r['carrier_kind'], $r['name']);

        if ($by === 'order') {
            $columns = [['number', 'text'], ['day', 'text', 'left_on'], ['carrier', 'text'], ['state', 'text', 'money_state'], ...array_map(fn (string $k) => [$k, 'money'], $money)];
            $shown = array_map(fn (array $r) => ['number' => $r['number'], 'day' => Fmt::date($r['day']), 'carrier' => $name($r), 'state' => (string) __('commerce_reports.door_states.'.$r['state']), 'url' => route('panel.seller_orders.show', $r['id'])]
                + $this->figures($r, [], $money), $each);
            $totals = ['number' => $this->rowsWord(count($shown))] + $this->figures($total, [], $money);
        } else {
            $columns = [['name', 'text', $by], ['orders', 'count'], ['came_back', 'count'], ...array_map(fn (string $k) => [$k, 'money'], $money)];
            $rows = collect(DoorMoneyFigures::grouped($each, $by))->sortBy($by === 'month' ? [['key', 'desc']] : [['to_take', 'desc'], ['key', 'asc']])->values();
            $shown = $rows->map(fn (array $r) => ['name' => $by === 'month' ? Fmt::month($r['key']) : $name($r)] + $this->figures($r, ['orders', 'came_back'], $money)
                + ['url' => $this->link($request, ['group_by' => 'order'] + ($by === 'month' ? $this->days($r['key'], $period) : ['carrier' => $r['key']]))])->all();
            $totals = ['name' => $this->rowsWord(count($shown))] + $this->figures($total, ['orders', 'came_back'], $money);
        }

        $chosen = $carrier === null ? null : ($each === [] ? __('commerce_reports.filters.one_carrier') : $name($each[0]));

        return $this->page($request, $open, $columns, $shown, $totals, array_filter([
            (string) __('commerce_reports.filters.group_by') => (string) __('commerce_reports.group_by.'.$by),
            (string) __('commerce_reports.columns.carrier') => $chosen,
        ]), [
            'selects' => [$this->select('group_by', $this->groups(self::BY), $by)],
            'keep' => $carrier === null ? [] : ['carrier'],
            'boxes' => ['to_take' => Fmt::money($total['to_take']), 'received' => Fmt::money($total['received']), 'carried' => Fmt::money($total['carried']), 'owed' => Fmt::money($total['owed'])],
            'notes' => [
                ['tone' => 'info', 'text' => $chosen === null ? '' : __('commerce_reports.notes.one_carrier', ['name' => $chosen])],
                ['tone' => 'info', 'text' => __('commerce_reports.notes.door_money')],
            ],
        ]);
    }
}
