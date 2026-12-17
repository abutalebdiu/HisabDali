<?php

namespace App\Modules\Vat\Controllers;

use App\Modules\CoreReports\Controllers\CoreReportController;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatRegisters;
use App\Modules\Vat\Support\VatSettings;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M13.18 The VAT registers and the monthly summary as registry reports
 * (Vat/reports.php), on CoreReports' report pattern: the period picker,
 * CSV/XLSX files and the print page (export=pdf) come from ReportExport.
 * For the owner's own VAT return; nothing is sent to NBR. Added by hand.
 */
class VatReportController extends CoreReportController
{
    private string $key = 'core.ledger.vat_summary';

    protected function key(): string
    {
        return $this->key;
    }

    public function salesRegister(Request $request): Response|View
    {
        return $this->register($request, 'sales', 'core.ledger.vat_sales_register');
    }

    public function purchaseRegister(Request $request): Response|View
    {
        return $this->register($request, 'purchase', 'core.ledger.vat_purchase_register');
    }

    public function summary(Request $request): Response|View
    {
        $this->key = 'core.ledger.vat_summary';
        [$business, $user, $entry, $period, $money] = $this->open($request, 'this_month');
        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
        $s = ProfitService::snapshot(fn () => VatRegisters::summary($business, $from, $to));

        return $this->respond($request, $business, $user, $entry, $period,
            [
                ['key' => 'line', 'label' => __('vat.summary.col.line')],
                ['key' => 'amount', 'label' => __('vat.summary.col.amount'), 'money' => true, 'align' => 'right'],
            ],
            VatRegisters::summaryRows($s),
            null,
            $money,
            [__('vat.form') => VatSettings::formLabel('return')],
            'vat::reports.summary',
            ['summary' => $s, 'empty' => false, 'enabled' => VatBook::enabled($business)]);
    }

    private function register(Request $request, string $side, string $key): Response|View
    {
        $this->key = $key;
        [$business, $user, $entry, $period, $money] = $this->open($request, 'this_month');
        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
        $r = ProfitService::snapshot(fn () => VatRegisters::register($business, $side, $from, $to));

        return $this->respond($request, $business, $user, $entry, $period,
            VatRegisters::columns($side),
            VatRegisters::present($r['rows']),
            VatRegisters::presentTotals($r['totals']),
            $money,
            [__('vat.form') => VatSettings::formLabel($side === 'sales' ? 'sales_register' : 'purchase_register')],
            'vat::reports.register',
            ['side' => $side, 'empty' => $r['rows'] === [], 'enabled' => VatBook::enabled($business)]);
    }
}
