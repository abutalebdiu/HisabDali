<?php

namespace App\Modules\EduPay\Support;

use App\Models\Business;
use App\Modules\EduPay\Models\EduPayLine;
use App\Modules\EduPay\Models\EduPayPayment;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Support\Collection;

/** M74.04 The rows of a slip put together by batch and rate, and words to copy into a message; nothing is sent by the software. Added by hand (batch 44). */
final class PayText
{
    /** @return list<array{name: string, kind: string, n: int, rate: int, sum: int, many: string}> */
    public static function lines(EduPaySlip $slip, ?string $locale = null): array
    {
        return $slip->lines->groupBy(fn (EduPayLine $l) => $l->group_id.'|'.$l->kind.'|'.$l->rate_paisa)->map(function (Collection $of) use ($locale) {
            /** @var EduPayLine $l */
            $l = $of->first();
            $n = (int) $of->sum('n');

            return ['name' => (string) $l->group?->label(), 'kind' => $l->kind, 'n' => $n, 'rate' => $l->rate_paisa, 'sum' => (int) $of->sum('sum_paisa'), 'many' => Reckon::many($l->kind, $n, $locale)];
        })->sortBy(fn (array $r) => [mb_strtolower($r['name']), $r['rate']])->values()->all();
    }

    /** "নমুনা SSC গণিত: ৮টি ক্লাস × ৳৫০০.০০ = ৳৪,০০০.০০", one a line. */
    public static function slip(EduPaySlip $slip, Business $b): string
    {
        $rows = array_map(fn (array $l) => $l['name'].': '.$l['many'].' × '.Money::show($l['rate']).' = '.Money::show($l['sum']), self::lines($slip));
        $slip->more_paisa > 0 && $rows[] = Slips::why('more', $slip->more_why).': + '.Money::show($slip->more_paisa);
        $slip->less_paisa > 0 && $rows[] = Slips::why('less', $slip->less_why).': - '.Money::show($slip->less_paisa);

        return implode("\n", [__('edu_pay.slip.text', ['name' => $slip->teacher->name(), 'business' => $b->name, 'month' => Reckon::name($slip->month)]), ...$rows, __('edu_pay.slip.text_total', ['sum' => Money::show($slip->total_paisa)])]);
    }

    public static function payment(EduPayPayment $p, Business $b): string
    {
        return __('edu_pay.receipt.text', ['name' => $p->teacher->name(), 'business' => $b->name, 'sum' => Money::show($p->amount_paisa), 'date' => Display::date($p->paid_on), 'way' => (string) $p->account?->label()])
            .(filled($p->reference) ? ' '.__('edu_pay.receipt.text_ref', ['ref' => $p->reference]) : '').' '.__('edu_pay.receipt.text_number', ['number' => Display::digits((string) $p->voucher->number)]);
    }
}
