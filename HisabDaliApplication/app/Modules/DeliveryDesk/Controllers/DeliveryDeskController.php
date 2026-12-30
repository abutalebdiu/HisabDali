<?php

namespace App\Modules\DeliveryDesk\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agents\Support\AgentFigures;
use App\Modules\Couriers\Models\Courier;
use App\Modules\Couriers\Support\CourierSettings;
use App\Modules\DeliveryDesk\Support\DeskFigures;
use App\Support\Access\Access;
use App\Support\Site\Locations;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M24.09 All deliveries for the admin (/admin/delivery_desk): every way, courier companies, agents. It only reads; mobiles are masked. Added by hand (batch 17). */
class DeliveryDeskController extends Controller
{
    /** Longest time shown, days. */
    private const MOST = 366;

    public function index(Request $request): View
    {
        [$from, $to] = $this->days($request);
        $district = $this->district($request);

        return view('delivery_desk::index', [
            'from' => $from, 'to' => $to, 'district' => $district, 'ways' => DeskFigures::ways($from, $to, $district), 'districts' => $district === null ? DeskFigures::districts($from, $to) : collect(),
        ]);
    }

    public function couriers(Request $request): View
    {
        [$from, $to] = $this->days($request);
        $district = $this->district($request);
        $courier = Courier::query()->where('key', is_string($request->query('courier')) ? $request->query('courier') : '')->first();
        $search = $this->search($request);

        return view('delivery_desk::couriers', [
            'from' => $from, 'to' => $to, 'district' => $district, 'rows' => DeskFigures::couriers($from, $to, $district), 'elsewhere' => DeskFigures::heldElsewhere(),
            'courier' => $courier, 'search' => $search, 'stuck' => DeskFigures::stuck($courier?->id, $district, $search, (int) CourierSettings::get('per_page')),
        ]);
    }

    public function agents(Request $request): View
    {
        abort_unless(Access::allows('admin.agent.view'), 403);
        $filters = ['q' => $this->search($request), 'district' => $this->district($request), 'late' => $request->boolean('late')];

        return view('delivery_desk::agents', ['filters' => $filters, 'agents' => AgentFigures::overview($filters)]);
    }

    public function csv(Request $request): StreamedResponse
    {
        [$from, $to] = $this->days($request);
        $rows = DeskFigures::couriers($from, $to, $this->district($request));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, array_map(fn ($k) => __('delivery_desk.columns.'.$k), ['courier', 'sent', 'delivered', 'back', 'back_percent', 'hours', 'away', 'silent', 'held']));

            foreach ($rows as $r) {
                // A name that starts like a formula stays a name.
                \App\Support\Csv::put($out, [preg_replace('/^([=+\-@\t\r])/', "'$1", $r->courier->label()), $r->sent, $r->delivered, $r->back, DeskFigures::backPercent($r), $r->hours, $r->away, $r->silent, number_format($r->held_paisa / 100, 2, '.', '')]);
            }

            fclose($out);
        }, "couriers-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function district(Request $request): ?string
    {
        $key = $request->query('district');

        return is_string($key) && Locations::district($key) !== null ? $key : null;
    }

    private function search(Request $request): string
    {
        return mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
    }

    /** The last 30 days, unless asked otherwise. @return array{0: string, 1: string} */
    private function days(Request $request): array
    {
        $day = function (string $key) use ($request): ?Carbon {
            $value = $request->query($key);

            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? Carbon::parse($value, 'Asia/Dhaka') : null;
        };
        $today = Carbon::now('Asia/Dhaka')->startOfDay();
        $to = $day('to') ?? $today->copy();
        $from = $day('from') ?? $to->copy()->subDays((int) CourierSettings::get('desk_days') - 1);
        [$from, $to] = $from->gt($to) ? [$to, $from] : [$from, $to];
        $to = $to->min($today);
        $from = $from->min($to)->max($to->copy()->subDays(self::MOST - 1));

        return [$from->toDateString(), $to->toDateString()];
    }
}
