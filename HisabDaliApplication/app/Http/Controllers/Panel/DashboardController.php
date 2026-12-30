<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Support\Access\CurrentBusiness;
use Illuminate\View\View;

/**
 * Panel dashboard (PG-W03). The money cards and recent entries are samples
 * until sales, purchases and the ledger are built (MS2, MS3); the staff
 * count, trial and first steps are real.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $business = CurrentBusiness::get();
        $guide = BusinessTypeCatalog::guide($business->type);

        $staff = Membership::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('panel.home', [
            'business' => $business,
            'guide' => $guide,
            'staffActive' => (int) ($staff[Membership::ACTIVE] ?? 0),
            'staffInvited' => (int) ($staff[Membership::INVITED] ?? 0),
            'sample' => self::sample(),
        ]);
    }

    /** Sample figures, marked "নমুনা" on the page. */
    private static function sample(): array
    {
        return [
            'cards' => [
                ['key' => 'sales_today', 'amount' => 12450, 'note' => 'sales_note', 'tone' => 'emerald', 'icon' => 'bag'],
                ['key' => 'expense_today', 'amount' => 2100, 'note' => 'expense_note', 'tone' => 'amber', 'icon' => 'doc'],
                ['key' => 'dues', 'amount' => 48700, 'note' => 'dues_note', 'tone' => 'red', 'icon' => 'users'],
                ['key' => 'cash', 'amount' => 85300, 'note' => 'cash_note', 'tone' => 'sky', 'icon' => 'cash'],
            ],
            'week' => [6200, 8400, 7100, 9900, 11200, 8600, 12450],
            'recent' => [
                ['time' => '10:45', 'kind' => 'sale', 'party' => 'করিম স্টোর', 'amount' => 3250],
                ['time' => '10:12', 'kind' => 'collection', 'party' => 'সালাম মিয়া', 'amount' => 1500],
                ['time' => '09:30', 'kind' => 'expense', 'party' => 'দোকান ভাড়া', 'amount' => 2100],
                ['time' => '09:05', 'kind' => 'purchase', 'party' => 'আল-আমিন এন্টারপ্রাইজ', 'amount' => 8400],
            ],
            'top_dues' => [
                ['name' => 'রফিক ট্রেডার্স', 'amount' => 12500, 'days' => 21],
                ['name' => 'হাসান স্টোর', 'amount' => 8300, 'days' => 9],
                ['name' => 'জসিম উদ্দিন', 'amount' => 5600, 'days' => 34],
            ],
        ];
    }
}
