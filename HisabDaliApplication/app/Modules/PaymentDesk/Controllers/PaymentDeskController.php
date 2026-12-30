<?php

namespace App\Modules\PaymentDesk\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PaymentDesk\Support\PaymentFigures;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M24.08 All money of online payments for the admin (/admin/payment_desk). Added by hand (batch 16). */
class PaymentDeskController extends Controller
{
    /** Longest time shown, days. */
    private const MOST = 366;

    public function index(Request $request): View
    {
        [$from, $to] = $this->days($request);
        $sandbox = $request->query('money') === 'test';

        return view('payment_desk::index', [
            'from' => $from, 'to' => $to, 'sandbox' => $sandbox, 'todo' => PaymentFigures::todo(), 'compared' => PaymentFigures::compared(),
            'flow' => PaymentFigures::flow($from, $to)->where('sandbox', $sandbox)->values(), 'now' => PaymentFigures::now()->where('sandbox', $sandbox)->values(), 'days' => PaymentFigures::days($from, $to, $sandbox),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        [$from, $to] = $this->days($request);
        $days = PaymentFigures::days($from, $to, $request->query('money') === 'test');

        return response()->streamDownload(function () use ($days) {
            $taka = fn (int $paisa) => number_format($paisa / 100, 2, '.', '');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, array_map(fn ($k) => __('payment_desk.columns.'.$k), ['day', 'n', 'paid', 'back', 'sent', 'kept']));

            foreach ($days as $d) {
                \App\Support\Csv::put($out, [$d->day, $d->n, $taka($d->paid), $taka($d->back), $taka($d->sent), $taka($d->kept)]);
            }

            fclose($out);
        }, "payments-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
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
        $from = $day('from') ?? $to->copy()->subDays(29);
        [$from, $to] = $from->gt($to) ? [$to, $from] : [$from, $to];
        $to = $to->min($today);
        $from = $from->min($to)->max($to->copy()->subDays(self::MOST - 1));

        return [$from->toDateString(), $to->toDateString()];
    }
}
