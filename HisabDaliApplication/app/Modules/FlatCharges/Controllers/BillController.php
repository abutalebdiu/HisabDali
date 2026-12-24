<?php

namespace App\Modules\FlatCharges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FlatCharges\Support\ChargeList;
use App\Modules\FlatCharges\Support\ChargeReport;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M50.02 The bills of a month, all flats in one go; a paper, never a posting. Written by hand (batch 31). */
class BillController extends Controller
{
    use ChargePages;

    /** Bills on one A4. */
    private const PER = ['4', '2', '1'];

    public function index(): View
    {
        return view('flat_charges::bills', $this->page('bills') + ['months' => ChargeReport::months(FlatSettings::today()), 'month' => substr(FlatSettings::today(), 0, 7), 'per' => self::PER, 'flats' => Flats::options(self::business())]);
    }

    /** ?month=YYYY-MM, ?per=1|2|4, ?owing=1 only flats with something to pay, ?flat= one flat. */
    public function paper(Request $request): View
    {
        $business = self::business();
        $months = ChargeReport::months(FlatSettings::today());
        $month = is_string($request->query('month')) && isset($months[$request->query('month')]) ? $request->query('month') : substr(FlatSettings::today(), 0, 7);
        $bills = ChargeList::bills($business, $month, $request->boolean('owing'));
        is_string($request->query('flat')) && $request->query('flat') !== '' && $bills = $bills->filter(fn (object $b) => (string) $b->flat->getKey() === $request->query('flat'))->values();

        return view('flat_charges::print.bills', ['layout' => ['show_signature' => false, 'show_header' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('flat_charges.bills.paper', ['month' => $months[$month]]), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')),
            'bills' => $bills, 'per' => in_array($request->query('per'), self::PER, true) ? (int) $request->query('per') : 4, 'words' => FlatSettings::of($business)['bill_words'], 'name' => $business->name]);
    }
}
